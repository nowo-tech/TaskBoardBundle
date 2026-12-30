<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Integration\Switches;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Nowo\FormKitBundle\NowoFormKitBundle;
use Nowo\TaskBoardBundle\TaskBoardBundle;
use Nowo\TaskBoardBundle\Tests\Fixtures\RoutingEntity\HostUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\FunctionalKernel;
use Nowo\UiKitBundle\NowoUiKitBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

use function sys_get_temp_dir;

/**
 * Application kernel with debug off, configured by an array or by a YAML file with `when@<env>` blocks: every compiler
 * pass runs and the container is dumped, as in an application.
 */
final class SwitchesKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly array $config, private readonly ?string $file, string $environment)
    {
        parent::__construct($environment, false);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new TwigBundle();
        yield new TwigExtraBundle();
        yield new SecurityBundle();
        yield new NowoUiKitBundle();
        yield new NowoFormKitBundle();
        yield new TaskBoardBundle();
    }

    public function getProjectDir(): string
    {
        return self::root();
    }

    public function getCacheDir(): string
    {
        return self::root() . '/cache';
    }

    public function getLogDir(): string
    {
        return self::root() . '/log';
    }

    public static function root(): string
    {
        return sys_get_temp_dir() . '/nowo-task-board-switches';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret'                => 'switches-test',
            'test'                  => true,
            'http_method_override'  => false,
            'handle_all_throwables' => true,
            'router'                => ['utf8' => true],
            'session'               => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'form'                  => ['enabled' => true],
            'csrf_protection'       => ['enabled' => true],
            'php_errors'            => ['log' => true],
        ]);
        $container->extension('security', [
            'providers' => ['users' => ['memory' => null]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'users']],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm'  => [
                'auto_mapping' => true,
                'mappings'     => ['HostRoutingFixtures' => [
                    'type'      => 'attribute',
                    'is_bundle' => false,
                    'dir'       => __DIR__ . '/../../Fixtures/RoutingEntity',
                    'prefix'    => 'Nowo\\TaskBoardBundle\\Tests\\Fixtures\\RoutingEntity',
                ]],
            ] + FunctionalKernel::nativeLazyObjects(),
        ]);
        $container->extension('nowo_task_board', $this->config + ['user_class' => HostUser::class]);
        if ($this->file !== null) {
            $container->import(__DIR__ . '/config/' . $this->file . '.yaml');
        }
        $container->services()->set('logger', NullLogger::class);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
    }
}
