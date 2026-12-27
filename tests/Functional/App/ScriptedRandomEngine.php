<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Random\Engine;

use function pack;

/**
 * Since 3.32.0: the random engine of the functional kernel's `Random\Randomizer` (the sync backlog's probe picker), so
 * the narrowing tests know which task is probed: every draw gives {@see self::$next} (0: the first task of a half). Static
 * and reset by the tests that change it.
 */
final class ScriptedRandomEngine implements Engine
{
    public static int $next = 0;

    public static function reset(): void
    {
        self::$next = 0;
    }

    public function generate(): string
    {
        return pack('P', self::$next);
    }
}
