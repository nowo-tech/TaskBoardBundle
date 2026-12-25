<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Transition;

/**
 * Since 3.26.0 (Beacon minor B): one field a column transition requires. `$id` is {@see self::REASON_KEY} for the reason
 * and the custom field's id for a custom field. `$label` is plain text: what the host named it ('' = the bundle's own
 * label for the reason, the field's name for a custom field). `$type` is the custom field's type (`text`, `number`,
 * `dropdown`), filled by the bundle; null for the reason. `$options` are a dropdown's options (`id`, `name`), filled
 * by the bundle; the client API answers them (it has no field endpoint), the Task API does not. Framework-free.
 */
final readonly class TransitionField
{
    public const REASON_KEY = 'reason';

    /** The longest reason taken (characters, after trimming). */
    public const REASON_MAX = 1000;

    public function __construct(
        public TransitionFieldKind $kind,
        public string $id,
        public string $label = '',
        public ?string $type = null,
        /** @var list<array{id: string, name: string}> */
        public array $options = [],
    ) {
    }

    public static function reason(string $label = ''): self
    {
        return new self(TransitionFieldKind::Reason, self::REASON_KEY, $label);
    }

    public static function customField(string $fieldId, string $label = ''): self
    {
        return new self(TransitionFieldKind::CustomField, $fieldId, $label);
    }

    /**
     * The field as the APIs answer it; `$withOptions` adds a dropdown's `options`.
     *
     * @return array{kind: string, id: string, name: string, type: string|null, options?: list<array{id: string, name: string}>}
     */
    public function toArray(bool $withOptions = false): array
    {
        $field = ['kind' => $this->kind->value, 'id' => $this->id, 'name' => $this->label, 'type' => $this->type];

        return $withOptions && $this->type === 'dropdown' ? $field + ['options' => $this->options] : $field;
    }
}
