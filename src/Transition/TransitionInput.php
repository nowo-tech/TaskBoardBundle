<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Transition;

use function is_string;
use function trim;

/**
 * Since 3.27.0 (Beacon minor B): what a caller sends with a move or a create for the fields its transition requires:
 * a reason, and custom field values by field id (a dropdown by option id or exact name, as
 * `TaskCustomFieldManager::setField()` takes them). Written in the same unit as the move. Framework-free.
 */
final readonly class TransitionInput
{
    /**
     * @param array<string, float|int|string|null> $customFields field id => value
     */
    public function __construct(
        public ?string $reason = null,
        public array $customFields = [],
    ) {
    }

    public static function none(): self
    {
        return new self();
    }

    /** The reason, trimmed; null when none was sent or it is blank. */
    public function reasonText(): ?string
    {
        $reason = is_string($this->reason) ? trim($this->reason) : '';

        return $reason === '' ? null : $reason;
    }

    /** Whether a non-blank value was sent for the field. */
    public function hasValue(string $fieldId): bool
    {
        $value = $this->customFields[$fieldId] ?? null;

        return $value !== null && (!is_string($value) || trim($value) !== '');
    }

    public function isEmpty(): bool
    {
        return $this->reasonText() === null && $this->customFields === [];
    }
}
