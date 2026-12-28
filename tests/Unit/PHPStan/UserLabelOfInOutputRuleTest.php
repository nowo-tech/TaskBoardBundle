<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\PHPStan;

use Nowo\TaskBoardBundle\Tests\PHPStan\UserLabelOfInOutputRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * Since 3.34.0: UserLabel::of() is refused in an output namespace (Twig here) and allowed for internal matching (Import).
 *
 * @extends RuleTestCase<UserLabelOfInOutputRule>
 */
final class UserLabelOfInOutputRuleTest extends RuleTestCase
{
    public function testOfIsRefusedInTheOutputLayersOnly(): void
    {
        $this->analyse([__DIR__ . '/data/user-label-of.php'], [
            ['UserLabel::of() may return an e-mail and is for internal matching only: use UserLabel::display() in the output layers (owner decision 2026-12-28).', 11],
        ]);
    }

    protected function getRule(): Rule
    {
        return new UserLabelOfInOutputRule();
    }
}
