<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Twig;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Since 3.8.0: a logger of the Twig tests that keeps the level and the context of each record.
 */
final class TestLogger extends AbstractLogger
{
    /** @var list<array{string, array<string, mixed>}> */
    public array $records = [];

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [(string) $level, $context];
    }
}
