<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\DependencyInjection;

use App\Entity\User;
use Nowo\TaskBoardBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTest extends TestCase
{
    public function testDefaults(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [[
            'user_class' => User::class,
        ]]);

        self::assertSame('task_board_', $config['table_prefix']);
        self::assertSame('/tools/task-board', $config['routes']['index']['path']);
        self::assertNull($config['web_ui']['layout_template']);
        self::assertArrayNotHasKey('layout', $config['templates']);
        self::assertArrayNotHasKey('css_framework', $config['templates']);
        self::assertArrayNotHasKey('firewall', $config);
        self::assertFalse($config['security']['allow_unauthenticated']);
        self::assertSame(['ROLE_USER'], $config['security']['access_roles']);
        self::assertTrue($config['security']['resource_scoping']);
        self::assertSame(['ROLE_ADMIN'], $config['security']['manage_roles']);
    }

    public function testBoardFitViewportPanAndWidthPreferenceDefaultToOff(): void
    {
        $board = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class]])['board'];
        self::assertFalse($board['fit_viewport']);
        self::assertFalse($board['pan']);
        self::assertFalse($board['column_resize']);
        self::assertNull($board['column_width_preference']);

        $board = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'board' => ['fit_viewport' => true, 'pan' => true, 'column_resize' => true, 'column_width_preference' => 'app.width']]])['board'];
        self::assertTrue($board['fit_viewport']);
        self::assertTrue($board['pan']);
        self::assertTrue($board['column_resize']);
        self::assertSame('app.width', $board['column_width_preference']);
    }

    /** Since 3.23.0 (TB-INDEX-EMPTY): `web_ui.index.card_title` defaults to true (the 3.22 markup). */
    public function testTheIndexCardTitleDefaultsToTrue(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class]]);
        self::assertSame(['card_title' => true], $config['web_ui']['index']);

        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'web_ui' => ['index' => ['card_title' => false]]]]);
        self::assertFalse($config['web_ui']['index']['card_title']);
    }

    /** Since 3.24.0 (TB-IMPORT-HOST): the Import dialog template and its button order default to the 3.23 dialog. */
    public function testTheImportDialogDefaultsToThe3230Dialog(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class]]);
        self::assertSame(['actions_order' => 'primary_first'], $config['web_ui']['import_dialog']);
        self::assertSame('@NowoTaskBoardBundle/manage/_import_dialog.html.twig', $config['templates']['import_dialog']);

        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'web_ui' => ['import_dialog' => ['actions_order' => 'cancel_first'], 'templates' => ['import_dialog' => 'host/_import.html.twig']]]]);
        self::assertSame('cancel_first', $config['web_ui']['import_dialog']['actions_order']);
        self::assertSame('host/_import.html.twig', $config['web_ui']['templates']['import_dialog']);

        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'web_ui' => ['import_dialog' => ['actions_order' => 'reversed']]]]);
    }

    /** Since 3.33.0 (TB-HEADER-FORM): every new option defaults to the 3.32 output. */
    public function testTheOptionsOf3330DefaultToThe332Output(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class]]);
        self::assertSame(['layout' => 'classic', 'description_rows' => null], $config['web_ui']['add_task']);
        self::assertSame('icon', $config['board']['add_column_display']);
        self::assertSame(3, $config['board']['description_lines']);
        self::assertSame('header', $config['board']['description_placement']);

        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'web_ui' => ['add_task' => ['layout' => 'grouped', 'description_rows' => 20]], 'board' => ['add_column_display' => 'icon_text', 'description_lines' => 6, 'description_placement' => 'content']]]);
        self::assertSame(['layout' => 'grouped', 'description_rows' => 20], $config['web_ui']['add_task']);
        self::assertSame('icon_text', $config['board']['add_column_display']);
        self::assertSame(6, $config['board']['description_lines']);
        self::assertSame('content', $config['board']['description_placement']);

        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'board' => ['description_placement' => 'none']]]);
        self::assertSame('none', $config['board']['description_placement']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid3330Options(): iterable
    {
        yield 'layout' => [['web_ui' => ['add_task' => ['layout' => 'stacked']]]];
        yield 'rows below 2' => [['web_ui' => ['add_task' => ['description_rows' => 1]]]];
        yield 'rows above 20' => [['web_ui' => ['add_task' => ['description_rows' => 21]]]];
        yield 'add column display' => [['board' => ['add_column_display' => 'text']]];
        yield 'lines below 1' => [['board' => ['description_lines' => 0]]];
        yield 'lines above 6' => [['board' => ['description_lines' => 7]]];
        yield 'placement' => [['board' => ['description_placement' => 'footer']]];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('invalid3330Options')]
    public function testTheOptionsOf3330RefuseValuesOutOfRange(array $options): void
    {
        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class] + $options]);
    }

    public function testTheOptionsOf3160DefaultToOff(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class]]);
        self::assertFalse($config['web_ui']['tree_fold']);
        self::assertFalse($config['web_ui']['drawer_stay']);
        self::assertSame(['on_cards' => false, 'on_list' => false], $config['sync']['creator']);

        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'web_ui' => ['tree_fold' => true, 'drawer_stay' => true], 'sync' => ['creator' => ['on_cards' => true, 'on_list' => true]]]]);
        self::assertTrue($config['web_ui']['tree_fold']);
        self::assertTrue($config['web_ui']['drawer_stay']);
        self::assertSame(['on_cards' => true, 'on_list' => true], $config['sync']['creator']);
    }

    public function testMaxTasksDefaultsToABoundAndRejectsZero(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class]]);
        self::assertSame(Configuration::DEFAULT_MAX_TASKS, $config['board']['max_tasks']);
        self::assertSame(500, Configuration::DEFAULT_MAX_TASKS);

        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'board' => ['max_tasks' => 1000]]]);
        self::assertSame(1000, $config['board']['max_tasks']);

        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'board' => ['max_tasks' => 0]]]);
    }

    /** Since 3.0.0: the removed options fail, naming their replacement; their siblings and an array without them pass. */
    public function testRemovedOptionsAreRefused(): void
    {
        foreach ([['templates' => ['layout' => 'x.html.twig']], ['templates' => ['css_framework' => 'tabler']], ['firewall' => 'admin']] as $removed) {
            try {
                (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class] + $removed]);
                self::fail('refused');
            } catch (InvalidConfigurationException $failure) {
                self::assertStringContainsString('was removed in 3.0', $failure->getMessage());
            }
        }
        self::assertSame(['templates' => ['index' => 'i.html.twig']], Configuration::refuseRemovedOptions(['templates' => ['index' => 'i.html.twig']]));
        self::assertSame(['templates' => 'not an array'], Configuration::refuseRemovedOptions(['templates' => 'not an array']));
    }

    /** Since 3.30.0 (Beacon D-20261226-14): `routes.my_questions.host_path`, null by default, a path or null. */
    public function testTheHostPathOfMyQuestions(): void
    {
        $routes = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class]])['routes'];
        self::assertNull($routes['my_questions']['host_path']);
        self::assertSame('/tools/task-board/questions', $routes['my_questions']['path']);

        foreach (['/tasks/questions', null] as $path) {
            $routes = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'routes' => ['my_questions' => ['host_path' => $path]]]])['routes'];
            self::assertSame($path, $routes['my_questions']['host_path']);
        }

        foreach (['tasks/questions', '/tasks//questions', '/tasks/', '/tasks/{id}', '/tasks?x=1', '/tasks#a', '/my tasks', '/tasks/../admin', '/tasks/./q', '/..', '', 42] as $bad) {
            try {
                (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'routes' => ['my_questions' => ['host_path' => $bad]]]]);
                self::fail('Accepted host_path ' . var_export($bad, true));
            } catch (InvalidConfigurationException $e) {
                self::assertStringContainsString('routes.my_questions.host_path must be a path such as /tasks/questions', $e->getMessage());
            }
        }
        $routes = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'routes' => ['my_questions' => ['host_path' => '/tasks/my-questions.v2']]]])['routes'];
        self::assertSame('/tasks/my-questions.v2', $routes['my_questions']['host_path']);
    }
}
