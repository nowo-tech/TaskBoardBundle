<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Twig;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Section\TaskHostSections;
use Nowo\TaskBoardBundle\Section\TaskSection;
use Nowo\TaskBoardBundle\Section\TaskSectionPosition;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Throwable;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

use function array_fill_keys;

/**
 * Since 3.8.0: the host sections and tabs of the task page and panel, for the signed-in user.
 *
 * - `nowo_task_board_task_sections(task)`: the sections by position value (`before_time`, `after_subtasks`,
 *   `before_relations`, `after_activity`); every list empty without a user who may view the task;
 * - `nowo_task_board_task_tabs(task)`: the host tabs this user may see (`key`, `label`, `label_domain`, `icon`, `href`),
 *   empty without any. `@NowoTaskBoardBundle/manage/_task_tabs.html.twig` draws them, also on a host page;
 * - `nowo_task_board_host_section(section, position)`: one section rendered with the page context
 *   (`_task_host_section.html.twig`). A section that fails to render (a missing template, a template or icon that throws)
 *   is dropped and logged (its key, template and the exception class at warning level, the message at debug only), so a
 *   bad host entry never breaks the task page or panel.
 *
 * Without the service (a test environment) both answer nothing. Stateless: the user is read from the token storage per
 * call.
 */
final class TaskHostSectionsTwigExtension extends AbstractExtension
{
    public const SECTION_TEMPLATE = '@NowoTaskBoardBundle/manage/_task_host_section.html.twig';

    public function __construct(
        private readonly ?TaskHostSections $hostSections = null,
        private readonly ?TokenStorageInterface $tokenStorage = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('nowo_task_board_task_sections', $this->sections(...)),
            new TwigFunction('nowo_task_board_task_tabs', $this->tabs(...)),
            new TwigFunction('nowo_task_board_host_section', $this->hostSection(...), ['needs_environment' => true, 'needs_context' => true, 'is_safe' => ['html']]),
        ];
    }

    /**
     * @return array<string, list<TaskSection>>
     */
    public function sections(Task $task): array
    {
        return $this->hostSections?->sections($task, $this->user()) ?? array_fill_keys(TaskSectionPosition::values(), []);
    }

    /**
     * @return list<array{key: string, label: string, label_domain: string, icon: string|null, href: string}>
     */
    public function tabs(Task $task): array
    {
        return $this->hostSections?->tabs($task, $this->user()) ?? [];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function hostSection(Environment $twig, array $context, TaskSection $section, string $position): string
    {
        try {
            return $twig->render(self::SECTION_TEMPLATE, ['hostSection' => $section, 'position' => $position] + $context);
        } catch (Throwable $exception) {
            $this->logger?->warning('TaskBoard task section {section} ({template}) left out: {class}', ['bundle' => 'nowo_task_board', 'section' => $section->key, 'template' => $section->template, 'class' => $exception::class]);
            $this->logger?->debug('TaskBoard task section {section} left out: {message}', ['bundle' => 'nowo_task_board', 'section' => $section->key, 'exception' => $exception, 'message' => $exception->getMessage()]);

            return '';
        }
    }

    private function user(): ?object
    {
        return $this->tokenStorage?->getToken()?->getUser();
    }
}
