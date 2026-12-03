<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\DependencyInjection;

use Doctrine\Bundle\DoctrineBundle\DependencyInjection\DoctrineExtension;
use Nowo\TaskBoardBundle\Controller\TaskBoardSettingsController;
use Nowo\TaskBoardBundle\DependencyInjection\TaskBoardExtension;
use Nowo\TaskBoardBundle\Ui\TaskBoardPages;
use Nowo\UiKitBundle\DependencyInjection\NowoUiKitExtension;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

use function array_keys;
use function array_reverse;
use function json_encode;
use function sort;

/**
 * Since 3.17.0 (TB-MODAL-ONLY): prepend() marks the bundle's form dialog routes as UiKit remote dialog content
 * (`nowo_ui_kit.remote_dialog.direct_get.routes`) — as configured, per tenant copy, the trash and field routes only when
 * they exist, nothing with `web_ui.dialog_direct_get: false` (the last file that sets it wins) or without UiKit. Also
 * the reminder table is mapped only with `task_questions.reminders.enabled`.
 */
final class TaskBoardDialogDirectGetPrependTest extends TestCase
{
    public function testTheDefaultRoutesPointAtTheirPages(): void
    {
        $routes = $this->routes([[]]);
        $keys   = array_keys($routes);
        sort($keys);
        self::assertSame(['nowo_task_board_board_delete', 'nowo_task_board_board_field_edit', 'nowo_task_board_board_field_new', 'nowo_task_board_board_import', 'nowo_task_board_board_settings'], $keys);
        self::assertSame(['page' => 'nowo_task_board_board', 'dialog' => TaskBoardSettingsController::SETTINGS_DIALOG, 'page_parameters' => ['boardId']], $routes['nowo_task_board_board_settings']);
        self::assertSame(['page' => 'nowo_task_board_board', 'dialog' => TaskBoardSettingsController::DELETE_DIALOG, 'page_parameters' => ['boardId']], $routes['nowo_task_board_board_delete']);
        self::assertSame(['page' => 'nowo_task_board_board', 'dialog' => TaskBoardPages::IMPORT_DIALOG, 'page_parameters' => ['boardId']], $routes['nowo_task_board_board_import']);
        self::assertSame(['page' => 'nowo_task_board_board_fields', 'dialog' => TaskBoardPages::FIELD_DIALOG, 'page_parameters' => ['boardId']], $routes['nowo_task_board_board_field_edit']);
    }

    public function testTrashRenamedRoutesAndTenantCopies(): void
    {
        $routes = $this->routes([[
            'trash'   => ['enabled' => true],
            'routes'  => ['board' => ['name' => 'app_board'], 'board_delete' => ['name' => 'app_board_delete'], 'board_trash' => ['name' => ''], 'nothing' => 'x'],
            'web_ui'  => ['custom_fields_page' => false],
            'tenancy' => ['enabled' => true, 'tenant_paths' => [['name_prefix' => 'app_org_', 'path' => '/org/{tenantSlug}'], ['path' => '/x'], 'invalid']],
        ]]);
        self::assertSame(['page' => 'app_board', 'dialog' => TaskBoardSettingsController::DELETE_DIALOG, 'page_parameters' => ['boardId']], $routes['app_board_delete']);
        self::assertSame(['page' => 'app_org_app_board', 'dialog' => TaskBoardSettingsController::DELETE_DIALOG, 'page_parameters' => ['tenantSlug', 'boardId']], $routes['app_org_app_board_delete']);
        self::assertSame(['page' => 'app_board', 'dialog' => TaskBoardSettingsController::DELETE_DIALOG, 'page_parameters' => ['boardId']], $routes['nowo_task_board_board_empty']);
        self::assertSame(['page' => 'nowo_task_board_board_trash', 'dialog' => TaskBoardSettingsController::DELETE_DIALOG, 'page_parameters' => []], $routes['nowo_task_board_board_trash_purge']);
        self::assertSame(['page' => 'app_org_nowo_task_board_board_trash', 'dialog' => TaskBoardSettingsController::DELETE_DIALOG, 'page_parameters' => ['tenantSlug']], $routes['app_org_nowo_task_board_board_trash_purge']);
        self::assertArrayNotHasKey('nowo_task_board_board_field_new', $routes, 'no Custom fields page');

        // The trash page off: Delete for good stays a page; tenancy off: no copies.
        $routes = $this->routes([['trash' => ['enabled' => true, 'page' => false], 'tenancy' => ['enabled' => false, 'tenant_paths' => [['name_prefix' => 'app_org_']]]]]);
        self::assertArrayHasKey('nowo_task_board_board_empty', $routes);
        self::assertArrayNotHasKey('nowo_task_board_board_trash_purge', $routes);
        self::assertArrayNotHasKey('app_org_nowo_task_board_board_empty', $routes);
    }

    public function testTheLastFileThatSetsTheOptionDecides(): void
    {
        self::assertSame([], $this->routes([[], ['web_ui' => ['dialog_direct_get' => false]]]));
        self::assertNotSame([], $this->routes([['web_ui' => ['dialog_direct_get' => false]], ['web_ui' => ['dialog_direct_get' => true]]]));
        self::assertSame([], $this->routes([['web_ui' => ['dialog_direct_get' => false]], ['web_ui' => ['drawer_stay' => true]]]), 'an override that does not say keeps it off');
    }

    public function testNothingWithoutUiKit(): void
    {
        $container = $this->container([[]], false);
        self::assertSame([], $container->getExtensionConfig('nowo_ui_kit'));
    }

    public function testTheReminderTableIsMappedOnlyWithReminders(): void
    {
        $questions = ['task_questions' => ['enabled' => true]];
        self::assertStringNotContainsString('TaskBoardQuestionReminder', $this->doctrine([$questions]));
        self::assertStringContainsString('TaskBoardQuestionReminder', $this->doctrine([['task_questions' => ['enabled' => true, 'reminders' => ['enabled' => true]]]]));
        self::assertStringNotContainsString('TaskBoardQuestionReminder', $this->doctrine([['task_questions' => ['enabled' => true, 'reminders' => ['enabled' => true]]], ['task_questions' => ['reminders' => ['enabled' => false]]]]));
        self::assertStringNotContainsString('TaskBoardQuestionReminder', $this->doctrine([['task_questions' => ['enabled' => false, 'reminders' => ['enabled' => true]]]]));
    }

    /**
     * @param list<array<string, mixed>> $files
     *
     * @return array<string, mixed>
     */
    private function routes(array $files): array
    {
        $routes = [];
        foreach ($this->container($files)->getExtensionConfig('nowo_ui_kit') as $config) {
            $routes += $config['remote_dialog']['direct_get']['routes'] ?? [];
        }

        return $routes;
    }

    /**
     * @param list<array<string, mixed>> $files
     */
    private function doctrine(array $files): string
    {
        return (string) json_encode($this->container($files)->getExtensionConfig('doctrine'));
    }

    /**
     * @param list<array<string, mixed>> $files the host's config files, in the order they load
     */
    private function container(array $files, bool $uiKit = true): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new DoctrineExtension());
        if ($uiKit) {
            $container->registerExtension(new NowoUiKitExtension());
        }
        $container->setParameter('kernel.debug', false);
        foreach (array_reverse($files) as $file) {
            $container->prependExtensionConfig('nowo_task_board', ['user_class' => stdClass::class] + $file);
        }
        (new TaskBoardExtension())->prepend($container);

        return $container;
    }
}
