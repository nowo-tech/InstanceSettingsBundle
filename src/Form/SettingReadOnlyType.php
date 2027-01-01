<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Form;

use Nowo\InstanceSettingsBundle\NowoInstanceSettingsBundle;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

use function is_scalar;
use function is_string;
use function trim;

/**
 * Row of a read-only field (1.29, {@see SettingField::withReadOnly()}): the value as text, without any form control.
 *
 * The child is always `disabled`, so the form ignores a value posted for it, also while the row is left out because the
 * field is empty. `Form/read_only.html.twig` draws the row; without that theme (a host template with its own form themes)
 * it falls back to a disabled text input, which is not saved either.
 *
 * @extends AbstractType<mixed>
 */
final class SettingReadOnlyType extends AbstractType
{
    /** Block prefix of the row. */
    public const BLOCK_PREFIX = 'nowo_instance_settings_read_only';

    /** Form theme holding the row block (added to the section form only when such a row exists). */
    public const FORM_THEME = '@NowoInstanceSettingsBundle/Form/read_only.html.twig';

    /** Option: the {@see SettingField} shown. */
    public const FIELD = 'setting_field';

    /** View variable: the text to print (a string as is, a {@see TranslatableMessage} translated); null = no row. */
    public const TEXT = 'read_only_text';

    /** View variable: whether the text is the field's empty text. */
    public const IS_EMPTY = 'read_only_empty';

    /**
     * Whether the row of `$field` is left out for this value: it has none and declares no text for that.
     */
    public static function isLeftOut(SettingField $field, mixed $value): bool
    {
        return $field->readOnly && $field->emptyText === null && self::isEmpty($field, $value);
    }

    /**
     * The text of the row.
     *
     * @param FormInterface<mixed> $form
     * @param array{setting_field: SettingField, translation_domain: string} $options
     */
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $field = $options[self::FIELD];
        $value = $form->getData();
        $empty = self::isEmpty($field, $value);

        $view->vars[self::IS_EMPTY] = $empty;
        $view->vars[self::TEXT]     = match (true) {
            !$empty                    => self::text($field, is_scalar($value) ? (string) $value : '', $options['translation_domain']),
            $field->emptyText !== null => new TranslatableMessage($field->emptyText, [], $options['translation_domain']),
            default                    => null,
        };
    }

    /**
     * Always disabled, never required.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired([self::FIELD]);
        $resolver->setAllowedTypes(self::FIELD, SettingField::class);
        $resolver->setAllowedTypes('translation_domain', 'string');
        $resolver->setDefaults(['disabled' => true, 'required' => false]);
        $resolver->setAllowedValues('disabled', true);
    }

    /**
     * {@see TextType}.
     */
    public function getParent(): string
    {
        return TextType::class;
    }

    /**
     * `nowo_instance_settings_read_only`.
     */
    public function getBlockPrefix(): string
    {
        return self::BLOCK_PREFIX;
    }

    /**
     * A boolean always has a value (null counts as false, as everywhere).
     */
    private static function isEmpty(SettingField $field, mixed $value): bool
    {
        return $field->type !== SettingType::Bool && ($value === null || (is_string($value) && trim($value) === ''));
    }

    /**
     * What the user reads: yes / no for a boolean, the label of a choice, else the value itself.
     */
    private static function text(SettingField $field, string $value, string $domain): string|TranslatableMessage
    {
        if ($field->type === SettingType::Bool) {
            return new TranslatableMessage('read_only.value.' . ($value === '1' ? 'checked' : 'unchecked'), [], NowoInstanceSettingsBundle::TRANSLATION_DOMAIN);
        }
        foreach ($field->choices as $label => $choice) {
            if ((string) $choice === $value) {
                return new TranslatableMessage($label, [], $domain);
            }
        }

        return $value;
    }
}
