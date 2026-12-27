<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read\ClickUpReader;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read\ClickUpReadInterface;
use Nowo\TaskBoardBundle\Tests\Functional\App\FunctionalKernel;
use Nowo\TaskBoardBundle\ValueObject\TenantRef;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

use function array_replace_recursive;

/**
 * Since 3.31.0 (ClickUp complete import): with the ClickUp provider on, the read port is a public service a host gets
 * as `ClickUpReadInterface`; off, it is not registered.
 */
final class ClickUpReadPortWiringTest extends KernelTestCase
{
    private static bool $clickup = true;

    protected static function createKernel(array $options = []): KernelInterface
    {
        return new FunctionalKernel(array_replace_recursive(SyncFunctionalTestCase::SYNC_CONFIG, ['sync' => ['providers' => ['clickup' => ['enabled' => self::$clickup]]]]));
    }

    public function testTheReadPortIsAPublicService(): void
    {
        self::$clickup = true;
        self::bootKernel();
        $reader = self::$kernel?->getContainer()->get(ClickUpReadInterface::class);
        self::assertInstanceOf(ClickUpReader::class, $reader);
        self::assertSame('refused:path', $reader->get(new TenantRef('t1'), 'conn-1', 'v2', '../oauth/token')->code());
        self::assertSame('refused:connection', $reader->get(new TenantRef('t1'), 'conn-9', 'v2', 'team')->code());
    }

    public function testNotRegisteredWithoutClickUp(): void
    {
        self::$clickup = false;
        self::bootKernel();
        self::assertFalse(self::getContainer()->has(ClickUpReadInterface::class));
        self::$clickup = true;
    }
}
