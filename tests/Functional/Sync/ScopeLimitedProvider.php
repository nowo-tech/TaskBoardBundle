<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider;

use function array_shift;

/**
 * The in-memory provider as an adapter that asks its provider for the import scope: it meets a limit there for each number of
 * seconds in `$waits`.
 */
final class ScopeLimitedProvider extends InMemoryTaskProvider
{
    /** @var list<int> */
    public array $waits = [];

    public int $asked = 0;

    public function importScope(ProviderCredential $credential): string
    {
        ++$this->asked;
        $wait = array_shift($this->waits);
        if ($wait !== null) {
            throw new RateLimitedException($wait);
        }

        return parent::importScope($credential);
    }
}
