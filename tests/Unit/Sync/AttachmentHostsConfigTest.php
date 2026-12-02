<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync;

use App\Entity\User;
use Nowo\TaskBoardBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/**
 * Since 1.23 (audit EG-I9): `sync.providers.clickup.attachment_hosts` refuses a pattern that would allow a whole TLD.
 */
final class AttachmentHostsConfigTest extends TestCase
{
    public function testABareTldWildcardIsRefused(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'sync' => ['providers' => ['clickup' => ['attachment_hosts' => ['*.files.example.com', 'cdn.example.com']]]]]]);
        self::assertSame(['*.files.example.com', 'cdn.example.com'], $config['sync']['providers']['clickup']['attachment_hosts']);

        // Since 3.12.0: Jira's hosts, the same rule.
        $defaults = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class]]);
        self::assertSame([false, ['*.atlassian.net', 'api.media.atlassian.com']], [$defaults['sync']['providers']['jira']['enabled'], $defaults['sync']['providers']['jira']['attachment_hosts']]);
        try {
            (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'sync' => ['providers' => ['jira' => ['attachment_hosts' => ['*.net']]]]]]);
            self::fail('a bare TLD');
        } catch (InvalidConfigurationException) {
        }

        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'sync' => ['providers' => ['clickup' => ['attachment_hosts' => ['*.com']]]]]]);
    }
}
