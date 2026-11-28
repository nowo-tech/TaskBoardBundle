<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\DependencyInjection;

use App\Entity\User;
use Nowo\TaskBoardBundle\DependencyInjection\Configuration;
use Nowo\TaskBoardBundle\DependencyInjection\TaskBoardExtension;
use Nowo\TaskBoardBundle\Section\TaskHostSections;
use Nowo\TaskBoardBundle\Section\TaskSectionProviderInterface;
use Nowo\TaskBoardBundle\Section\TaskTabVisibilityInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Since 3.8.0: `templates.task_sections` and `templates.task_tabs`.
 */
final class TaskHostSectionsConfigTest extends TestCase
{
    /**
     * @param array<string, mixed> $templates
     *
     * @return array<string, mixed>
     */
    private function process(array $templates): array
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'templates' => $templates]]);
        self::assertIsArray($config['templates']);

        return $config['templates'];
    }

    public function testByDefaultThereAreNoSectionsOrTabs(): void
    {
        $templates = $this->process([]);

        self::assertSame([], $templates['task_sections']);
        self::assertSame([], $templates['task_tabs']);
        self::assertNull($templates['task_time_before']);
    }

    public function testSectionsAndTabsGetTheirDefaults(): void
    {
        $templates = $this->process([
            'task_sections' => [['template' => 'a.html.twig'], ['key' => 'crm', 'template' => 'crm.html.twig', 'position' => 'after_activity', 'order' => -1, 'label' => 'crm.title', 'label_domain' => 'host', 'icon' => 'link']],
            'task_tabs'     => [['key' => 'email', 'label' => 'tab.email', 'route' => 'app_email', 'route_parameters' => ['taskId' => '{taskId}']]],
        ]);

        // Key order follows the config tree; the values are what counts.
        self::assertEquals([
            ['key' => null, 'template' => 'a.html.twig', 'position' => 'before_time', 'order' => 0, 'label' => null, 'label_domain' => 'messages', 'icon' => null],
            ['key' => 'crm', 'template' => 'crm.html.twig', 'position' => 'after_activity', 'order' => -1, 'label' => 'crm.title', 'label_domain' => 'host', 'icon' => 'link'],
        ], $templates['task_sections']);
        self::assertEquals([
            ['key' => 'email', 'label' => 'tab.email', 'route' => 'app_email', 'route_parameters' => ['taskId' => '{taskId}'], 'label_domain' => 'messages', 'icon' => null, 'order' => 0],
        ], $templates['task_tabs']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalid(): iterable
    {
        yield 'section without template' => [['task_sections' => [['key' => 'a']]], 'template'];
        yield 'unknown position' => [['task_sections' => [['template' => 'a', 'position' => 'top']]], 'position'];
        yield 'invalid section key' => [['task_sections' => [['key' => 'A B', 'template' => 'a']]], 'task_sections.*.key'];
        yield 'non-string section key' => [['task_sections' => [['key' => 12, 'template' => 'a']]], 'task_sections.*.key'];
        yield 'duplicate section keys' => [['task_sections' => [['key' => 'a', 'template' => 'a'], ['key' => 'a', 'template' => 'b']]], 'unique'];
        yield 'time slot key' => [['task_sections' => [['key' => 'task_time_before', 'template' => 'a']]], 'unique'];
        yield 'tab without route' => [['task_tabs' => [['key' => 'email', 'label' => 'x']]], 'route'];
        yield 'task tab key' => [['task_tabs' => [['key' => 'task', 'label' => 'x', 'route' => 'r']]], 'task_tabs.*.key'];
        yield 'invalid tab key' => [['task_tabs' => [['key' => 'E-mail', 'label' => 'x', 'route' => 'r']]], 'task_tabs.*.key'];
        yield 'duplicate tab keys' => [['task_tabs' => [['key' => 'a', 'label' => 'x', 'route' => 'r'], ['key' => 'a', 'label' => 'y', 'route' => 's']]], 'unique'];
    }

    /**
     * @param array<string, mixed> $templates
     */
    #[DataProvider('invalid')]
    public function testInvalidEntriesAreRefused(array $templates, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);
        $this->process($templates);
    }

    public function testTheExtensionSetsTheParametersAndTheAutoconfiguration(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.bundles', ['SecurityBundle' => SecurityBundle::class]);
        (new TaskBoardExtension())->load([['user_class' => User::class, 'templates' => [
            'task_time_before' => 'timer.html.twig',
            'task_sections'    => [['template' => 'a.html.twig']],
            'task_tabs'        => [['key' => 'email', 'label' => 'tab.email', 'route' => 'app_email']],
        ]]], $container);

        self::assertSame('timer.html.twig', $container->getParameter('nowo_task_board.templates.task_time_before'));
        self::assertCount(1, (array) $container->getParameter('nowo_task_board.templates.task_sections'));
        self::assertCount(1, (array) $container->getParameter('nowo_task_board.templates.task_tabs'));
        $autoconfigured = $container->getAutoconfiguredInstanceof();
        self::assertArrayHasKey(TaskHostSections::SECTION_PROVIDER_TAG, $autoconfigured[TaskSectionProviderInterface::class]->getTags());
        self::assertArrayHasKey(TaskHostSections::TAB_VISIBILITY_TAG, $autoconfigured[TaskTabVisibilityInterface::class]->getTags());
        self::assertTrue($container->hasDefinition(TaskHostSections::class));
    }
}
