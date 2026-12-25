<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Transition;

use function is_string;
use function preg_replace;
use function trim;

/**
 * Since 3.27.0 (Beacon minor B): what a caller sends with a move or a create for the fields its transition requires:
 * a reason, and custom field values by field id (a dropdown by option id or exact name, as
 * `TaskCustomFieldManager::setField()` takes them). Written in the same unit as the move. Framework-free.
 */
final readonly class TransitionInput
{
    /** Since 3.27.0 (audit ZQC): the most custom field values one write may send (a transition requires fewer). */
    public const MAX_FIELDS = 100;

    /**
     * @param array<string, float|int|string|null> $customFields field id => value
     * @param array<string, string> $expected since 3.27.0 (audit ZQC L3-b): field id => the value the caller's form showed
     *                                        (as `TaskCustomFieldForm` spells it; '' for none). A value sent for such a
     *                                        field is written only while the stored one is still that one; otherwise
     *                                        `TaskChangedException` and nothing is written
     */
    public function __construct(
        public ?string $reason = null,
        public array $customFields = [],
        public array $expected = [],
    ) {
    }

    public static function none(): self
    {
        return new self();
    }

    /** The reason, trimmed ({@see self::trim()}); null when none was sent or it is blank. */
    public function reasonText(): ?string
    {
        $reason = is_string($this->reason) ? self::trim($this->reason) : '';

        return $reason === '' ? null : $reason;
    }

    /** Whether a non-blank value was sent for the field (blank: {@see self::isBlank()}). */
    public function hasValue(string $fieldId): bool
    {
        $value = $this->customFields[$fieldId] ?? null;

        return $value !== null && (!is_string($value) || !self::isBlank($value));
    }

    /**
     * Since 3.27.0 (audit ZQC): `$text` without leading and trailing white space, Unicode's included (a no-break space,
     * an ideographic space, a zero-width space, a byte order mark), as every check of a required field trims it.
     */
    public static function trim(string $text): string
    {
        return preg_replace('/^[\s\p{Z}\x{200B}\x{FEFF}]+|[\s\p{Z}\x{200B}\x{FEFF}]+$/u', '', $text) ?? trim($text);
    }

    /** Since 3.27.0 (audit ZQC): whether a stored or sent text leaves a required field empty ({@see self::trim()}). */
    public static function isBlank(string $text): bool
    {
        return self::trim($text) === '';
    }

    public function isEmpty(): bool
    {
        return $this->reasonText() === null && $this->customFields === [];
    }
}
