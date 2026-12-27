<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read\ClickUpReader;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestCredentialResolver;
use Psr\Cache\CacheItemPoolInterface;
use ReflectionProperty;

use function array_replace_recursive;
use function hash_hmac;
use function is_string;

/**
 * Since 3.31.0 (audit ZQU-M1): linking and unlinking a ClickUp connection forgets its read port "feature off" flags (a
 * new generation each time); another provider's connection leaves them alone.
 */
final class ClickUpReadForgetTest extends SyncFunctionalTestCase
{
    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['providers' => ['clickup' => ['enabled' => true]]]]);
    }

    public function testLinkAndUnlinkStartANewGeneration(): void
    {
        $reader = self::getContainer()->get(ClickUpReader::class);
        self::assertInstanceOf(ClickUpReader::class, $reader);
        $pool = (new ReflectionProperty(ClickUpReader::class, 'cache'))->getValue($reader);
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $secret = self::getContainer()->getParameter('kernel.secret');
        self::assertIsString($secret);
        $key        = 'nowo_task_board_cu_gen_' . hash_hmac('sha256', 'conn-1', $secret);
        $generation = static fn (): ?string => is_string($value = $pool->getItem($key)->get()) ? $value : null;
        $pool->deleteItem($key);

        $board = $this->board();
        $this->link($board, $this->provider);
        $linked = $generation();
        self::assertNotNull($linked);

        $this->service()->unlink($this->freshBoard($board), $this->owner);
        self::assertNotNull($generation());
        self::assertNotSame($linked, $generation());

        // A connection of another provider: the ClickUp flags stay.
        $before = $generation();
        $other  = new InMemoryTaskProvider('jira');
        $other->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false));
        $this->link($this->freshBoard($board), $other);
        $this->service()->unlink($this->freshBoard($board), $this->owner);
        self::assertSame($before, $generation());
    }

    private function link(TaskBoard $board, InMemoryTaskProvider $provider): void
    {
        $this->service()->link($board, $provider, new ProviderCredential(TestCredentialResolver::$secret, 'conn-1'), new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, 's:1', true, false), $this->owner);
    }
}
