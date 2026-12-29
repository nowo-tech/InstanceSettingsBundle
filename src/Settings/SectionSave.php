<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Settings;

use LogicException;
use SensitiveParameter;

/**
 * One section of a multi-section save (1.28, {@see MultiSectionSettingsWriterInterface::saveAll()}): the section, its
 * submitted values (field => value, as {@see InstanceSettingsInterface::save()} takes them) and, for a form, the
 * {@see SectionSnapshot} of the section as the editor opened it (null = no merge, like `save()`).
 *
 * Immutable; never serialized (the values may hold a submitted secret).
 */
final readonly class SectionSave
{
    /**
     * @param string $section section name
     * @param array<array-key, mixed> $values field => submitted value
     * @param SectionSnapshot|null $base the section as the editor opened it (1.19 merge), or null
     */
    public function __construct(
        public string $section,
        #[SensitiveParameter]
        public array $values,
        public ?SectionSnapshot $base = null,
    ) {
    }

    /**
     * Refused: the values may hold a secret and must not be persisted or queued.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException('A section save cannot be serialized.');
    }
}
