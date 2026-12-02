<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Twig;

use Nowo\TaskBoardBundle\DependencyInjection\Configuration;
use Nowo\TaskBoardBundle\DependencyInjection\TaskBoardExtension;
use Nowo\TaskBoardBundle\Provenance\WriteChannel;
use Nowo\TaskBoardBundle\Support\ChannelIcons;
use Nowo\TaskBoardBundle\Twig\TaskBoardTwigExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

use function array_replace;

/**
 * Since 3.14.0 (Beacon 2026-12-02, TB-VIA-ICON): `history.channel_icons` and `nowo_task_board_channel_icon()`.
 */
final class ChannelIconsTest extends TestCase
{
    public function testEveryChannelHasADefaultIcon(): void
    {
        foreach (WriteChannel::cases() as $channel) {
            self::assertArrayHasKey($channel->value, ChannelIcons::DEFAULTS);
        }
        $extension = new TaskBoardTwigExtension();
        self::assertSame(['id' => 'tabler:robot', 'known' => true], $extension->channelIcon(WriteChannel::Mcp));
        self::assertSame(['id' => 'tabler:terminal-2', 'known' => true], $extension->channelIcon(WriteChannel::Cli));
    }

    public function testAMapEntryWinsABareNameIsTablerAndAMissingOrBadOneIsGeneric(): void
    {
        $extension = new TaskBoardTwigExtension(channelIcons: ['web' => 'lucide:globe', 'api' => 'plug', 'mcp' => 'bad icon!', 'cli' => 42]);
        self::assertSame(['id' => 'lucide:globe', 'known' => true], $extension->channelIcon(WriteChannel::Web));
        self::assertSame(['id' => 'tabler:plug', 'known' => true], $extension->channelIcon(WriteChannel::Api));
        self::assertSame(['id' => ChannelIcons::GENERIC, 'known' => false], $extension->channelIcon(WriteChannel::Mcp));
        self::assertSame(['id' => ChannelIcons::GENERIC, 'known' => false], $extension->channelIcon(WriteChannel::Cli));
        self::assertSame(['id' => ChannelIcons::GENERIC, 'known' => false], $extension->channelIcon(WriteChannel::App));
    }

    public function testTheConfigurationDefaultsAndValidatesTheMap(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => stdClass::class]]);
        self::assertSame(ChannelIcons::DEFAULTS, $config['history']['channel_icons']);

        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => stdClass::class, 'history' => ['channel_icons' => ['mcp' => 'tabler:sparkles']]]]);
        self::assertSame(['mcp' => 'tabler:sparkles'], $config['history']['channel_icons']);
    }

    /** @return iterable<string, array{array<mixed>}> */
    public static function badMaps(): iterable
    {
        yield 'a path' => [['web' => '../../etc']];
        yield 'markup' => [['web' => '<svg onload=1>']];
        yield 'an empty name' => [['web' => '']];
        yield 'a number' => [['web' => 5]];
        yield 'two prefixes' => [['web' => 'a:b:c']];
        yield 'a bad channel' => [['We b' => 'tabler:browser']];
    }

    /**
     * @param array<mixed> $map
     */
    #[DataProvider('badMaps')]
    public function testAnUnsafeMapIsRefused(array $map): void
    {
        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [['user_class' => stdClass::class, 'history' => ['channel_icons' => $map]]]);
    }

    public function testTheContainerMergesTheEntriesOverTheDefaults(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', __DIR__);
        $container->setParameter('kernel.bundles', ['SecurityBundle' => stdClass::class]);
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.environment', 'test');
        (new TaskBoardExtension())->load([['user_class' => stdClass::class, 'history' => ['channel_icons' => ['mcp' => 'tabler:sparkles']]]], $container);

        self::assertSame(array_replace(ChannelIcons::DEFAULTS, ['mcp' => 'tabler:sparkles']), $container->getParameter('nowo_task_board.history.channel_icons'));
    }
}
