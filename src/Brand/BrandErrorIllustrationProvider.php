<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Brand;

use Error;
use LogicException;
use Nowo\InstanceSettingsBundle\File\FilesystemSettingFileStore;
use Nowo\InstanceSettingsBundle\File\SettingFileRecord;
use Nowo\InstanceSettingsBundle\File\SettingFileUrls;
use Nowo\InstanceSettingsBundle\File\StoredSettingFile;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Nowo\UiKitBundle\View\ErrorIllustration;
use Nowo\UiKitBundle\View\ErrorIllustrationProviderInterface;
use Psr\Log\LoggerInterface;
use Throwable;

use function preg_match;
use function str_starts_with;

/**
 * UiKit error illustration bridge (1.13): the illustration of an error page from the uploaded brand extra images.
 * Point `nowo_ui_kit.error_pages.illustration_provider` at {@see self::SERVICE_ID}.
 *
 * For status code N it answers the first that exists:
 *
 * 1. the uploaded brand extra image `error_<N>` (field `extra_error_<N>`), when `brand.error_illustrations.per_code`;
 * 2. the uploaded base extra image (`brand.error_illustrations.base`, e.g. `mascot`);
 * 3. null: UiKit uses its own `error_pages.illustrations` map (code, then `default`), then no illustration.
 *
 * Only **uploaded** (stored) images count: a configured `extra_images.<id>.default` is never returned, so the defaults
 * stay with UiKit's map. The URL is the file route of the original (`{files.path_prefix}/brand/extra_<id>/<hash12>.<ext>`,
 * served by the file controller with its `ETag` and immutable cache headers), without a WebP source.
 *
 * Where the image is resolved from depends on `files.store`:
 *
 * - `filesystem`: from the field's file on disk (`<files.directory>/brand/extra_<id>.<ext>`) and its metadata file
 *   (hash, width, height), never from the database or over HTTP, so it also answers while the database is down;
 * - any other store (1.26, Beacon spec 298: `doctrine`): through {@see InstanceSettingsInterface::getFile()}, the same
 *   path as every other brand image (the setting row's `isf:` reference, then the store's metadata row).
 *
 * An error page must render whatever the store does: any failure while resolving (the database down or in an aborted
 * transaction, an unreadable directory) answers null, so UiKit shows its own map (the bundled default illustration),
 * and is logged at warning level with the exception class only (error level for a `LogicException` or `Error` outside
 * Doctrine: a programming or configuration error, not an outage). The first failure ends the lookup (the base image is not
 * tried against a store that just failed).
 *
 * Stateless (FrankenPHP worker mode with the kernel kept alive): every call resolves again; the only memo involved is
 * {@see InstanceSettingsInterface}'s own, bound to the main request and reset with it.
 */
final readonly class BrandErrorIllustrationProvider implements ErrorIllustrationProviderInterface
{
    /** Public service id to put in `nowo_ui_kit.error_pages.illustration_provider`. */
    public const SERVICE_ID = 'nowo_instance_settings.brand.error_illustration_provider';

    /** Extra image id prefix of a per-code illustration (`error_404`). */
    public const CODE_ID_PREFIX = 'error_';

    /** Extra image ids of a per-code illustration: `error_` and an HTTP error status (400–599). */
    public const CODE_ID_PATTERN = '/^error_([45][0-9]{2})$/D';

    /**
     * @param FilesystemSettingFileStore|null $store filesystem image store (reads only) with `files.store: filesystem`;
     *                                               null = resolve through `$settings` (any other store)
     * @param SettingFileUrls $urls file route URLs
     * @param array<int, string> $codeFields status code => field of its declared extra image (`extra_error_<code>`)
     * @param string|null $baseField field of the base extra image (`extra_<base>`), null = none
     * @param InstanceSettingsInterface|null $settings 1.26: the settings reader, used when `$store` is null
     * @param LoggerInterface|null $logger 1.26: warning (exception class only) when the store fails
     */
    public function __construct(
        private ?FilesystemSettingFileStore $store,
        private SettingFileUrls $urls,
        private array $codeFields = [],
        private ?string $baseField = null,
        private ?InstanceSettingsInterface $settings = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * The uploaded `error_<code>` image, else the uploaded base image, else null (UiKit's map); null as well when the
     * store fails (never an exception from inside an error page).
     */
    public function getIllustration(int $statusCode): ?ErrorIllustration
    {
        foreach ([$this->codeFields[$statusCode] ?? null, $this->baseField] as $field) {
            if ($field === null) {
                continue;
            }
            try {
                $found = $this->resolve($field);
            } catch (Throwable $e) {
                // A store outage is a warning; a programming or configuration error (a LogicException or an Error
                // outside Doctrine, e.g. a registry mismatch after a deploy) is logged at error level so it does not
                // pass for an outage. Either way the error page renders.
                $level = self::isOutage($e) ? 'warning' : 'error';
                $this->logger?->log($level, 'Instance settings: brand error illustration unavailable, the default illustration is used.', ['field' => $field, 'exception_class' => $e::class]);

                return null;
            }
            if ($found !== false) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The illustration of an uploaded image of `$field`, null when it is uploaded but the file route is not mounted,
     * false when nothing is uploaded (try the next field).
     */
    private function resolve(string $field): ErrorIllustration|false|null
    {
        if ($this->store instanceof FilesystemSettingFileStore) {
            $record = $this->store->storedRecord(BrandSection::NAME, $field);
            if (!$record instanceof SettingFileRecord) {
                return false;
            }
            $url = $this->urls->path(BrandSection::NAME, $record->field, $record->sha256, $record->mimeType);

            return $url === null ? null : ErrorIllustration::fromUrl($url, $record->width, $record->height);
        }
        $file = $this->settings?->getFile(BrandSection::NAME . '.' . $field);
        if (!$file instanceof StoredSettingFile) {
            return false;
        }
        $url = $file->url();

        return $url === null ? null : ErrorIllustration::fromUrl($url, $file->width, $file->height);
    }

    /**
     * Whether a failure is the store's (runtime, database) rather than a programming or configuration error.
     */
    private static function isOutage(Throwable $e): bool
    {
        if (str_starts_with($e::class, 'Doctrine\\')) {
            return true;
        }

        return !$e instanceof LogicException && !$e instanceof Error;
    }

    /**
     * Status code => field of each declared per-code extra image (`error_404` → `[404 => 'extra_error_404']`).
     *
     * @param iterable<int|string> $extraIds declared `brand.extra_images` ids
     *
     * @return array<int, string>
     */
    public static function codeFields(iterable $extraIds): array
    {
        $fields = [];
        foreach ($extraIds as $id) {
            if (preg_match(self::CODE_ID_PATTERN, (string) $id, $match) === 1) {
                $fields[(int) $match[1]] = BrandSection::EXTRA_FIELD_PREFIX . $id;
            }
        }

        return $fields;
    }
}
