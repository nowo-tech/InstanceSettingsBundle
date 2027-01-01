<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Section;

use LogicException;
use Nowo\InstanceSettingsBundle\Exception\UnknownSettingException;
use Nowo\InstanceSettingsBundle\File\GdSupport;
use Nowo\InstanceSettingsBundle\Runtime\RuntimeSettingAdminGuard;

use function array_key_exists;
use function array_keys;
use function array_map;
use function count;
use function explode;
use function implode;
use function in_array;
use function preg_match;
use function sprintf;

/**
 * Registered settings sections, in tag priority order, with their fields.
 *
 * Definitions are validated on first use (unique section names matching {@see self::NAME_PATTERN}, unique field
 * names, `visible_when` targets: {@see self::assertVisibleWhen()}) and kept for the lifetime of the worker: sections are stateless services and fields are immutable value
 * objects, so the map never holds request data.
 *
 * 1.28 (attached sections): `attached_sections` maps a host section to the sections whose fields render and save inside
 * its page ({@see self::attachedTo()}). The map itself (self-attach, cycles, one host per section) is checked when the
 * container compiles; the registry checks, with the definitions, that every name is a registered section and that an
 * attached section has plain fields only ({@see self::assertAttachable()}).
 */
final class SettingsSectionRegistry
{
    /** Allowed section names: lower snake case, 1–64 characters (also the URL segment). */
    public const NAME_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/D';

    /** @var array<string, array{section: SettingsSectionInterface, fields: array<string, SettingField>}>|null */
    private ?array $map = null;

    /**
     * @param iterable<SettingsSectionInterface> $sections tagged `nowo_instance_settings.section`
     * @param array<string, mixed>|null $gdInfo gd_info() to check image fields against (null = the running PHP; tests)
     * @param bool $filesEnabled `files.enabled`: without it the file table is not mapped and an image field fails closed
     *                           (true when the registry is built by hand, outside the container)
     * @param bool $revealNeedsRateLimiter 1.15: a reveal is possible (the admin UI is on and reveals are not switched
     *                                     off) but `security.reveal_rate_limiter` is not set, so a field declaring
     *                                     `revealable: true` fails closed ({@see self::assertRevealIsRateLimited()}).
     *                                     False when the registry is built by hand, outside the container
     * @param bool $expiryEnabled 1.17 `expiring_secrets.enabled`: without it the expiry table is not mapped and a field
     *                            declaring `expires: true` fails closed (true when the registry is built by hand)
     * @param array<string, list<string>> $attachments 1.28 `attached_sections`: host section => attached sections (checked
     *                                                 by the configuration: no self-attach, no cycle, one host each)
     * @param RuntimeSettingAdminGuard|null $runtimeSettings 1.28 (audit ZRU-L3): the registered runtime settings
     *                                                       (`runtime_setting.enabled`): an env-lock on a field that is
     *                                                       also a runtime setting read from the database fails here
     */
    public function __construct(
        private readonly iterable $sections = [],
        private readonly ?array $gdInfo = null,
        private readonly bool $filesEnabled = true,
        private readonly bool $revealNeedsRateLimiter = false,
        private readonly bool $expiryEnabled = true,
        private readonly array $attachments = [],
        private readonly ?RuntimeSettingAdminGuard $runtimeSettings = null,
    ) {
    }

    /**
     * 1.28: the sections attached to `$host` (their fields render and save inside its page), in declaration order;
     * empty for a section without attachments.
     *
     * @throws UnknownSettingException for an unknown host section
     *
     * @return list<string>
     */
    public function attachedTo(string $host): array
    {
        $this->entry($host);

        return $this->attachments[$host] ?? [];
    }

    /**
     * 1.28: the host section `$section` is attached to, or null.
     */
    public function hostOf(string $section): ?string
    {
        $this->map();
        foreach ($this->attachments as $host => $attached) {
            if (in_array($section, $attached, true)) {
                return $host;
            }
        }

        return null;
    }

    /**
     * Whether any section declares an image field (1.4).
     */
    public function hasImageFields(): bool
    {
        foreach ($this->map() as $entry) {
            foreach ($entry['fields'] as $field) {
                if ($field->type === SettingType::Image) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Every section, in order.
     *
     * @return array<string, SettingsSectionInterface> name => section
     */
    public function all(): array
    {
        $sections = [];
        foreach ($this->map() as $name => $entry) {
            $sections[$name] = $entry['section'];
        }

        return $sections;
    }

    /**
     * Section names, in order.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->map());
    }

    /**
     * Whether a section is registered.
     */
    public function has(string $section): bool
    {
        return array_key_exists($section, $this->map());
    }

    /**
     * A registered section.
     *
     * @throws UnknownSettingException
     */
    public function get(string $section): SettingsSectionInterface
    {
        return $this->entry($section)['section'];
    }

    /**
     * Fields of a section, keyed by name, in order.
     *
     * @throws UnknownSettingException
     *
     * @return array<string, SettingField>
     */
    public function fields(string $section): array
    {
        return $this->entry($section)['fields'];
    }

    /**
     * One field of a section.
     *
     * @throws UnknownSettingException
     */
    public function field(string $section, string $field): SettingField
    {
        $fields = $this->fields($section);
        if (!array_key_exists($field, $fields)) {
            throw UnknownSettingException::field($section, $field);
        }

        return $fields[$field];
    }

    /**
     * Splits a `<section>.<field>` key and returns the section name, the field name and the field.
     *
     * @throws UnknownSettingException
     *
     * @return array{0: string, 1: string, 2: SettingField}
     */
    public function resolve(string $key): array
    {
        $parts = explode('.', $key);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw UnknownSettingException::malformedKey($key);
        }

        return [$parts[0], $parts[1], $this->field($parts[0], $parts[1])];
    }

    /**
     * Fails closed when a field declares `revealable: true` while no reveal rate limiter is configured (1.15, owner
     * decision of 2026-11-13: the feature cannot be deployed without a brake). The message names the field, the option
     * and the two ways out.
     */
    private function assertRevealIsRateLimited(string $section, SettingField $field): void
    {
        if (!$this->revealNeedsRateLimiter) {
            return;
        }

        throw new LogicException(sprintf('Instance settings section "%s" declares the revealable secret field "%s", but nowo_instance_settings.security.reveal_rate_limiter is not set: a revealable secret is never served without a rate limit. Declare a limiter in the host (framework: rate_limiter: instance_settings_reveal: { policy: fixed_window, limit: 10, interval: \'1 hour\' }, which needs symfony/rate-limiter) and set nowo_instance_settings.security.reveal_rate_limiter: limiter.instance_settings_reveal. To do without it, drop revealable: true from the field, or switch every reveal off with nowo_instance_settings.security.reveal_roles: [].', $section, $field->name));
    }

    /**
     * An attached section (1.28) renders as a fieldset of its host's form: plain fields only (no secret, no image, no
     * colour picker), so its rows need no script, no reveal or test endpoint and no file upload of their own.
     *
     * @param array<string, SettingField> $fields
     */
    private static function assertAttachable(string $section, array $fields): void
    {
        foreach ($fields as $field) {
            if ($field->secret || $field->type === SettingType::Image || $field->type === SettingType::Color) {
                throw new LogicException(sprintf('Instance settings section "%s" is attached to another section (nowo_instance_settings.attached_sections), so it can only declare plain fields: "%s" is a %s field.', $section, $field->name, $field->secret ? 'secret' : $field->type->value));
            }
        }
    }

    /**
     * @return array{section: SettingsSectionInterface, fields: array<string, SettingField>}
     */
    private function entry(string $section): array
    {
        $map = $this->map();
        if (!array_key_exists($section, $map)) {
            throw UnknownSettingException::section($section);
        }

        return $map[$section];
    }

    /**
     * A `visible_when` field depends on another field of the same section that is not secret and not itself
     * provider-dependent nor read-only (1.29); with a choice (bool) controller every value must be one of its choices ('1' / '').
     *
     * @param array<string, SettingField> $fields
     */
    private function assertVisibleWhen(string $section, SettingField $field, array $fields): void
    {
        if ($field->visibleWhen === null) {
            return;
        }
        $target = $fields[$field->visibleWhen['field']] ?? null;
        $where  = sprintf('Field "%s" of instance settings section "%s"', $field->name, $section);
        if ($target === null) {
            throw new LogicException(sprintf('%s: visible_when.field "%s" is not a field of the section.', $where, $field->visibleWhen['field']));
        }
        if ($target->secret) {
            throw new LogicException(sprintf('%s: visible_when.field "%s" is a secret (its value is never rendered).', $where, $target->name));
        }
        if ($target->visibleWhen !== null) {
            throw new LogicException(sprintf('%s: visible_when.field "%s" is provider-dependent itself (no chains).', $where, $target->name));
        }
        if ($target->type === SettingType::Image) {
            throw new LogicException(sprintf('%s: visible_when.field "%s" is an image field.', $where, $target->name));
        }
        if ($target->readOnly) {
            throw new LogicException(sprintf('%s: visible_when.field "%s" is read-only (the page has no input to follow).', $where, $target->name));
        }
        $allowed = match ($target->type) {
            SettingType::Choice => array_map(SettingField::visibilityValue(...), $target->choices),
            SettingType::Bool   => ['1', ''],
            default             => null,
        };
        if ($allowed === null) {
            return;
        }
        foreach ($field->visibleWhen['in'] as $value) {
            if (!in_array($value, $allowed, true)) {
                throw new LogicException(sprintf('%s: visible_when.in value "%s" is not a value of "%s" (%s).', $where, $value, $target->name, implode(', ', $allowed)));
            }
        }
    }

    /**
     * A colour field's preset source (1.12, {@see SettingField::withPresetFrom()}) is another field of the same section
     * whose value is rendered in an input: not a secret, not an image, not read-only (1.29).
     *
     * @param array<string, SettingField> $fields
     */
    private function assertPresetFrom(string $section, SettingField $field, array $fields): void
    {
        $from = $field->presetFrom();
        if ($from === null) {
            return;
        }
        $target = $fields[$from['field']] ?? null;
        if ($target?->readOnly === true) {
            throw new LogicException(sprintf('Field "%s" of instance settings section "%s": the preset colour source "%s" is read-only (the page has no input to follow).', $field->name, $section, $target->name));
        }
        if ($target === null || $target->secret || $target->type === SettingType::Image) {
            throw new LogicException(sprintf('Field "%s" of instance settings section "%s": the preset colour source "%s" must be a plain (not secret, not image) field of the section.', $field->name, $section, $from['field']));
        }
    }

    /**
     * @return array<string, array{section: SettingsSectionInterface, fields: array<string, SettingField>}>
     */
    private function map(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }

        $map = [];
        foreach ($this->sections as $section) {
            $name = $section->getName();
            if (preg_match(self::NAME_PATTERN, $name) !== 1) {
                throw new LogicException(sprintf('Invalid instance settings section name "%s" (%s): expected lower snake case matching %s.', $name, $section::class, self::NAME_PATTERN));
            }
            if (array_key_exists($name, $map)) {
                throw new LogicException(sprintf('Duplicate instance settings section "%s" (%s and %s).', $name, $map[$name]['section']::class, $section::class));
            }

            $fields = [];
            foreach ($section->getFields() as $field) {
                if (array_key_exists($field->name, $fields)) {
                    throw new LogicException(sprintf('Duplicate field "%s" in instance settings section "%s".', $field->name, $name));
                }
                if ($field->secret && $field->revealable) {
                    // 1.15 (owner decision of 2026-11-13): a revealable secret is never served without a brake.
                    $this->assertRevealIsRateLimited($name, $field);
                }
                if ($field->expires && !$this->expiryEnabled) {
                    throw new LogicException(sprintf('Instance settings section "%s" declares the expiring secret field "%s": set nowo_instance_settings.expiring_secrets.enabled: true (it maps the instance_setting_secret_expiry table; add the migration).', $name, $field->name));
                }
                if ($field->type === SettingType::Image) {
                    if (!$this->filesEnabled) {
                        throw new LogicException(sprintf('Instance settings section "%s" declares the image field "%s": set nowo_instance_settings.files.enabled: true (it maps the instance_setting_file table; add the migration).', $name, $field->name));
                    }
                    // Fail closed: an image is never stored without GD's sniffing and re-encoding.
                    GdSupport::assertAvailable($this->gdInfo);
                }
                $fields[$field->name] = $field;
            }
            foreach ($fields as $field) {
                $this->assertVisibleWhen($name, $field, $fields);
                $this->assertPresetFrom($name, $field, $fields);
            }
            // 1.14 (audit MP-I2): declared field groups fail here, in every layout, not on the first tabs page.
            SectionGroups::validate($section, $fields);
            // 1.28 (audit ZRU-L4): the env-lock targets, whether their source is set now or not.
            foreach (EnvLocks::validate($section, $fields) as $field => $source) {
                if ($this->runtimeSettings?->readsTheStore($name, $field) === true) {
                    // Audit ZRU-L3: the runtime-setting source reads the stored row, which a lock would not override.
                    throw new LogicException(sprintf('Instance settings section "%s" locks "%s" by %s, but "%s.%s" is also a runtime setting read from the database (source db / db_then_env): its runtime reads would not see the lock. Give the runtime setting "source: env" or drop the env-lock.', $name, $field, $source, $name, $field));
                }
            }

            $map[$name] = ['section' => $section, 'fields' => $fields];
        }
        foreach ($this->attachments as $host => $attached) {
            if (!array_key_exists($host, $map)) {
                throw new LogicException(sprintf('nowo_instance_settings.attached_sections: the host section "%s" is not a registered instance settings section.', $host));
            }
            foreach ($attached as $name) {
                if (!array_key_exists($name, $map)) {
                    throw new LogicException(sprintf('nowo_instance_settings.attached_sections: the section "%s" attached to "%s" is not a registered instance settings section.', $name, $host));
                }
                self::assertAttachable($name, $map[$name]['fields']);
            }
        }

        // @igor-ignore - Immutable section definitions resolved once per worker from stateless tagged services; no request data.
        return $this->map = $map;
    }
}
