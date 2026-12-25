<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Transition;

use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionDecision;

use function array_map;

/**
 * Since 3.26.0 (Beacon minor B): what a transition needs, as the requirement reads answer it: the fields it requires,
 * those still empty (no value stored on the task; the reason is always asked again), and the column transition
 * policy's decision on the transition as it is now (asked without locks: the move asks it again under them).
 */
final readonly class TransitionCheck
{
    /**
     * @param list<TransitionField> $required
     * @param list<TransitionField> $missing
     */
    public function __construct(
        public array $required,
        public array $missing,
        public ColumnTransitionDecision $decision,
    ) {
    }

    public function isReady(): bool
    {
        return $this->missing === [] && $this->decision->allowed;
    }

    /**
     * @return array{required: list<array<string, mixed>>, missing: list<array<string, mixed>>, allowed: bool, code: string|null}
     */
    public function toArray(bool $withOptions = false): array
    {
        return [
            'required' => array_map(static fn (TransitionField $field): array => $field->toArray($withOptions), $this->required),
            'missing'  => array_map(static fn (TransitionField $field): array => $field->toArray($withOptions), $this->missing),
            'allowed'  => $this->decision->allowed,
            'code'     => $this->decision->allowed ? null : $this->decision->code,
        ];
    }
}
