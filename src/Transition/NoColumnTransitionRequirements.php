<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Transition;

use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;

/**
 * Since 3.26.0: the default: no transition requires a field. Stateless.
 */
final readonly class NoColumnTransitionRequirements implements ColumnTransitionRequirementsInterface
{
    public function requiredFieldsFor(ColumnTransition $transition): array
    {
        return [];
    }
}
