<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\DependencyInjection\Compiler;

use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

use function array_unique;
use function dirname;
use function is_array;
use function is_file;
use function is_string;
use function realpath;
use function rtrim;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): resolves `board.cards.model: auto` and `board.cards.menu: auto`. A host that overrides
 * a card template may rely on the `Task` entity (or on the whole inline menu), so `auto` keeps the 3.33 behaviour for it:
 * model `entity` when `manage/_task_card`, `_task_member_avatar`, `_task_member_label`, `_task_menu`, `_board_column` or
 * `board` is overridden (under `templates/bundles/NowoTaskBoardBundle/` or another Twig path of the bundle's namespace) or
 * `templates.board` is not the bundle's, or `sync.creator.on_cards` is on (the remote creator line reads task entities); menu `inline` when `_task_menu` or `_task_card` is overridden. Otherwise `view` and
 * `shared`. Since 3.35.0 also `board.views.pickers: auto` — `choices` when `manage/_add_task_modal` or
 * `_task_dependency_dialog` is overridden, else `remote`. Explicit values are kept (but {@see TaskViewPortsPass}, which
 * runs before, sets `choices` when the host's own task repository cannot be searched).
 */
final class BoardCardTemplateOverridesPass implements CompilerPassInterface
{
    public const DEFAULT_BOARD_TEMPLATE = '@NowoTaskBoardBundle/manage/board.html.twig';

    /** Templates whose override selects model `entity`. */
    public const MODEL_TEMPLATES = ['_task_card', '_task_member_avatar', '_task_member_label', '_task_menu', '_board_column', 'board'];

    /** Templates whose override selects menu `inline`. */
    public const MENU_TEMPLATES = ['_task_menu', '_task_card'];

    /** Since 3.35.0: templates whose override selects `board.views.pickers` choices. */
    public const PICKER_TEMPLATES = ['_add_task_modal', '_task_dependency_dialog'];

    private const TWIG_NAMESPACE = 'NowoTaskBoardBundle';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('nowo_task_board.board.cards.model_resolved')) {
            return;
        }

        $dirs = $this->overrideDirs($container);
        // Audit ZRO (info): adding or removing a host override rebuilds the container, so `auto` is resolved again.
        foreach ($dirs as $dir) {
            foreach (array_unique([...self::MODEL_TEMPLATES, ...self::MENU_TEMPLATES, ...self::PICKER_TEMPLATES]) as $name) {
                $container->addResource(new FileExistenceResource($dir . '/manage/' . $name . '.html.twig'));
            }
        }
        if ($container->getParameter('nowo_task_board.board.cards.model_resolved') === 'auto') {
            $templates = $container->hasParameter('nowo_task_board.templates') ? $container->getParameter('nowo_task_board.templates') : [];
            $board     = is_array($templates) ? ($templates['board'] ?? self::DEFAULT_BOARD_TEMPLATE) : self::DEFAULT_BOARD_TEMPLATE;
            $container->setParameter(
                'nowo_task_board.board.cards.model_resolved',
                $board !== self::DEFAULT_BOARD_TEMPLATE || $this->creatorsOnCards($container) || self::overridden($dirs, self::MODEL_TEMPLATES) ? 'entity' : 'view',
            );
        }
        if ($container->getParameter('nowo_task_board.board.cards.menu_resolved') === 'auto') {
            $container->setParameter('nowo_task_board.board.cards.menu_resolved', self::overridden($dirs, self::MENU_TEMPLATES) ? 'inline' : 'shared');
        }
        if ($container->hasParameter('nowo_task_board.board.views.pickers_resolved') && $container->getParameter('nowo_task_board.board.views.pickers_resolved') === 'auto') {
            $container->setParameter('nowo_task_board.board.views.pickers_resolved', self::overridden($dirs, self::PICKER_TEMPLATES) ? 'choices' : 'remote');
        }
    }

    /**
     * Whether one of `$names` exists as `manage/<name>.html.twig` in one of `$dirs`.
     *
     * @param list<string> $dirs
     * @param list<string> $names
     */
    public static function overridden(array $dirs, array $names): bool
    {
        foreach ($dirs as $dir) {
            foreach ($names as $name) {
                if (is_file($dir . '/manage/' . $name . '.html.twig')) {
                    return true;
                }
            }
        }

        return false;
    }

    private function creatorsOnCards(ContainerBuilder $container): bool
    {
        return $container->hasParameter('nowo_task_board.sync.creator.on_cards') && $container->getParameter('nowo_task_board.sync.creator.on_cards') === true;
    }

    /**
     * The directories that can hold a host copy of the bundle's templates: `templates/bundles/NowoTaskBoardBundle` and every
     * other path of the `NowoTaskBoardBundle` Twig namespace (twig.paths), the bundle's own views left out.
     *
     * @return list<string>
     */
    private function overrideDirs(ContainerBuilder $container): array
    {
        $own  = realpath(dirname(__DIR__, 2) . '/Resources/views');
        $dirs = [];
        if ($container->hasParameter('kernel.project_dir')) {
            $project = $container->getParameter('kernel.project_dir');
            if (is_string($project)) {
                $dirs[] = rtrim($project, '/\\') . '/templates/bundles/' . self::TWIG_NAMESPACE;
            }
        }
        if ($container->hasDefinition('twig.loader.native_filesystem')) {
            foreach ($container->getDefinition('twig.loader.native_filesystem')->getMethodCalls() as [$method, $arguments]) {
                $path = $arguments[0] ?? null;
                if (($method === 'addPath' || $method === 'prependPath') && ($arguments[1] ?? null) === self::TWIG_NAMESPACE && is_string($path) && realpath($path) !== $own) {
                    $dirs[] = $path;
                }
            }
        }

        return $dirs;
    }
}
