<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ValueObject;

use Nowo\TaskBoardBundle\Transition\TransitionField;

use function array_values;
use function preg_match;

/**
 * Since 2.16.0 (spec 234): a column transition policy's answer. A refusal carries a code the Task API answers as its
 * `ECODE` (`STATUS_HUMANS_ONLY`, `BLOCK_REASON_REQUIRED`, …: `[A-Z][A-Z0-9_]{0,63}`, else `STATUS_REFUSED`) and a message
 * the person or the client reads as it is (the host translates it; plain text, never HTML; empty: the bundle's own text).
 * The board UI shows that message when a drag or a form is refused.
 *
 * Since 3.26.0 (Beacon minor B) two codes answer differently: {@see self::CODE_WIP_LIMIT} (the column is full) is a 409
 * on every API, and {@see self::CODE_FIELDS_REQUIRED} (fields the transition requires are empty, with them in
 * `$fields`) a 422. Any other code stays a 403.
 */
final readonly class ColumnTransitionDecision
{
    public const CODE_REFUSED = 'STATUS_REFUSED';

    public const CODE_HUMANS_ONLY = 'STATUS_HUMANS_ONLY';

    /** Since 3.26.0: fields the transition requires are empty ({@see self::$fields}). */
    public const CODE_FIELDS_REQUIRED = 'STATUS_FIELDS_REQUIRED';

    /** Since 3.26.0: the column holds as many tasks as it may (its work-in-progress limit). */
    public const CODE_WIP_LIMIT = 'WIP_LIMIT';

    /**
     * @param list<TransitionField> $fields
     */
    private function __construct(
        public bool $allowed,
        public string $code,
        public string $message,
        // Since 3.26.0: the empty fields of a {@see self::CODE_FIELDS_REQUIRED} refusal; [] otherwise.
        public array $fields = [],
        // Since 3.26.0: the column's limit of a {@see self::CODE_WIP_LIMIT} refusal, when the policy gave it.
        public ?int $limit = null,
    ) {
    }

    public static function allow(): self
    {
        return new self(true, '', '');
    }

    public static function refuse(string $code = self::CODE_REFUSED, string $message = ''): self
    {
        return new self(false, preg_match('/^[A-Z][A-Z0-9_]{0,63}$/D', $code) === 1 ? $code : self::CODE_REFUSED, $message);
    }

    /**
     * Since 3.26.0: the fields the transition requires that are still empty (the bundle builds it from
     * `ColumnTransitionRequirementsInterface`; a policy may return it too).
     *
     * @param list<TransitionField> $fields
     */
    public static function fieldsRequired(array $fields, string $message = ''): self
    {
        return new self(false, self::CODE_FIELDS_REQUIRED, $message, array_values($fields));
    }

    /** Since 3.26.0: the column is full; `$limit` is its limit when the policy wants clients to show it. */
    public static function wipLimit(string $message = '', ?int $limit = null): self
    {
        return new self(false, self::CODE_WIP_LIMIT, $message, [], $limit);
    }

    public function isWipLimit(): bool
    {
        return $this->code === self::CODE_WIP_LIMIT;
    }

    public function requiresFields(): bool
    {
        return $this->code === self::CODE_FIELDS_REQUIRED;
    }
}
