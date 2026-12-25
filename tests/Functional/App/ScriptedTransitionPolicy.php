<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Closure;
use Nowo\TaskBoardBundle\Transition\ColumnTransitionPolicyInterface;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionDecision;

/**
 * Since 2.16.0 (spec 234): a host policy for the UI tests: a column named "Blocked" refuses every channel, with a host
 * message (or none, when `$message` is empty); every transition asked is kept. Since 3.27.0 (Beacon minor B) a column
 * named "Limited" holds at most `$limit` tasks: asked under the locks with that many, it answers `WIP_LIMIT` (409).
 */
final class ScriptedTransitionPolicy implements ColumnTransitionPolicyInterface
{
    /** @var list<ColumnTransition> */
    public static array $asked = [];

    public static string $message = 'A blocked task needs a reason';

    /** Since 2.21.0: runs while the policy is asked (a concurrent write between the checks and the lock); null: none. */
    public static ?Closure $meanwhile = null;

    /** Since 3.27.0: the work-in-progress limit of the column named "Limited". */
    public static int $limit = 2;

    /** Since 3.27.0 (audit ZQC): decides instead of the rules above when set; null: none. */
    public static ?Closure $decider = null;

    public function decide(ColumnTransition $transition): ColumnTransitionDecision
    {
        self::$asked[] = $transition;
        if (self::$meanwhile instanceof Closure) {
            (self::$meanwhile)($transition);
        }
        if (self::$decider instanceof Closure) {
            $decision = (self::$decider)($transition);
            if ($decision instanceof ColumnTransitionDecision) {
                return $decision;
            }
        }

        if ($transition->to->name === 'Limited' && $transition->toTaskCount !== null && $transition->toTaskCount >= self::$limit) {
            return ColumnTransitionDecision::wipLimit('This column is full', self::$limit);
        }

        return $transition->to->name === 'Blocked' ? ColumnTransitionDecision::refuse('BLOCK_REASON_REQUIRED', self::$message) : ColumnTransitionDecision::allow();
    }
}
