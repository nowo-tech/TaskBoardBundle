<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Twig;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Section\TaskHostSections;
use Nowo\TaskBoardBundle\Section\TaskSection;
use Nowo\TaskBoardBundle\Section\TaskSectionPosition;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

use function array_fill_keys;

/**
 * Since 3.8.0: the host sections and tabs of the task page and panel, for the signed-in user.
 *
 * - `nowo_task_board_task_sections(task)`: the sections by position value (`before_time`, `after_subtasks`,
 *   `before_relations`, `after_activity`); every list empty without a user who may view the task;
 * - `nowo_task_board_task_tabs(task)`: the host tabs this user may see (`key`, `label`, `label_domain`, `icon`, `href`),
 *   empty without any. `@NowoTaskBoardBundle/manage/_task_tabs.html.twig` draws them, also on a host page.
 *
 * Without the service (a test environment) both answer nothing. Stateless: the user is read from the token storage per
 * call.
 */
final class TaskHostSectionsTwigExtension extends AbstractExtension
{
    public function __construct(
        private readonly ?TaskHostSections $hostSections = null,
        private readonly ?TokenStorageInterface $tokenStorage = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('nowo_task_board_task_sections', $this->sections(...)),
            new TwigFunction('nowo_task_board_task_tabs', $this->tabs(...)),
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

    private function user(): ?object
    {
        return $this->tokenStorage?->getToken()?->getUser();
    }
}
