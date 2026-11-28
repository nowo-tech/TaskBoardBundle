<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Section;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskTabCheckEvent;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantContext;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Throwable;
use UnexpectedValueException;

use function array_fill_keys;
use function array_map;
use function get_debug_type;
use function is_string;
use function sprintf;
use function usort;

/**
 * Since 3.8.0: the host sections and tabs of a task page or panel for its viewer — `templates.task_time_before`,
 * `templates.task_sections`, the tagged {@see TaskSectionProviderInterface} services and `templates.task_tabs`.
 *
 * Nothing is shown unless the viewer may view the task and, with tenancy, the task belongs to the request's tenant (the
 * same checks as the task page). Providers then filter their own sections; a tab also needs a
 * {@see TaskTabVisibilityInterface} (or a `TASK_TAB_CHECK` listener) to allow it: deny by default.
 *
 * Stateless: the configuration is read once, everything about the viewer lives in the call (FrankenPHP worker mode,
 * REQ-RUNTIME-002).
 *
 * @internal
 */
final readonly class TaskHostSections
{
    public const SECTION_PROVIDER_TAG = 'nowo_task_board.task_section_provider';
    public const TAB_VISIBILITY_TAG   = 'nowo_task_board.task_tab_visibility';

    /** The key of the `templates.task_time_before` section. */
    public const TIME_BEFORE_KEY = 'task_time_before';

    /** @var list<TaskSection> */
    private array $configuredSections;

    /** @var list<TaskTab> */
    private array $configuredTabs;

    private LoggerInterface $logger;

    /**
     * @param iterable<TaskSectionProviderInterface> $providers
     * @param iterable<TaskTabVisibilityInterface> $tabVisibility
     * @param list<array{key?: ?string, template: string, position?: string, order?: int, label?: ?string, label_domain?: string, icon?: ?string}> $sections `templates.task_sections`
     * @param list<array{key: string, label: string, route: string, route_parameters?: array<string, scalar|null>, label_domain?: string, icon?: ?string, order?: int}> $tabs `templates.task_tabs`
     * @param string|null $timeBefore `templates.task_time_before`
     */
    public function __construct(
        private TaskBoardResourceAccessChecker $access,
        private UrlGeneratorInterface $urls,
        private iterable $providers = [],
        private iterable $tabVisibility = [],
        array $sections = [],
        array $tabs = [],
        ?string $timeBefore = null,
        private ?TaskBoardTenantContext $tenantContext = null,
        private ?EventDispatcherInterface $eventDispatcher = null,
        ?LoggerInterface $logger = null,
    ) {
        $configured = is_string($timeBefore) && $timeBefore !== '' ? [new TaskSection(self::TIME_BEFORE_KEY, $timeBefore)] : [];
        foreach ($sections as $index => $section) {
            $configured[] = new TaskSection(
                $section['key'] ?? sprintf('section_%d', $index),
                $section['template'],
                TaskSectionPosition::from($section['position'] ?? TaskSectionPosition::BeforeTime->value),
                $section['order'] ?? 0,
                $section['label'] ?? null,
                $section['label_domain'] ?? 'messages',
                $section['icon'] ?? null,
            );
        }
        $this->configuredSections = $configured;

        $configuredTabs = array_map(static fn (array $tab): TaskTab => new TaskTab(
            $tab['key'],
            $tab['label'],
            $tab['route'],
            $tab['route_parameters'] ?? [],
            $tab['label_domain'] ?? 'messages',
            $tab['icon'] ?? null,
            $tab['order'] ?? 0,
        ), $tabs);
        usort($configuredTabs, static fn (TaskTab $a, TaskTab $b): int => $a->order <=> $b->order);
        $this->configuredTabs = $configuredTabs;
        $this->logger         = $logger ?? new NullLogger();
    }

    /**
     * The viewer of the task, or null when this user may not see it (no user, another tenant's task, no view access).
     */
    public function viewer(Task $task, ?object $user): ?TaskSectionViewer
    {
        if ($user === null || $this->tenantContext?->owns($task->getBoard(), $user) === false || !$this->access->canViewTask($user, $task)) {
            return null;
        }

        return new TaskSectionViewer(ActorId::of($user), $task->getId(), $task->getBoard()->getId(), $task->getBoard()->getTenantKey());
    }

    /**
     * The sections this user may see, by position value (every position, in page order), each list by `order` then
     * configuration order (the configured sections first, then the providers in tag order).
     *
     * @return array<string, list<TaskSection>>
     */
    public function sections(Task $task, ?object $user): array
    {
        /** @var array<string, list<TaskSection>> $byPosition */
        $byPosition = array_fill_keys(TaskSectionPosition::values(), []);
        $viewer     = $this->viewer($task, $user);
        if (!$viewer instanceof TaskSectionViewer) {
            return $byPosition;
        }

        $sections = $this->configuredSections;
        $keys     = [];
        foreach ($sections as $section) {
            $keys[$section->key] = true;
        }
        foreach ($this->providers as $provider) {
            foreach ($this->provided($provider, $viewer) as $section) {
                if (isset($keys[$section->key])) {
                    $this->logger->warning('TaskBoard task section {section} of {provider} left out: its key is taken.', ['bundle' => 'nowo_task_board', 'section' => $section->key, 'provider' => $provider::class]);

                    continue;
                }
                $keys[$section->key] = true;
                $sections[]          = $section;
            }
        }

        usort($sections, static fn (TaskSection $a, TaskSection $b): int => $a->order <=> $b->order);
        foreach ($sections as $section) {
            $byPosition[$section->position->value][] = $section;
        }

        return $byPosition;
    }

    /**
     * The host tabs this user may see, by `order`, with their URL.
     *
     * @return list<array{key: string, label: string, label_domain: string, icon: string|null, href: string}>
     */
    public function tabs(Task $task, ?object $user): array
    {
        if ($this->configuredTabs === []) {
            return [];
        }
        $viewer = $this->viewer($task, $user);
        if (!$viewer instanceof TaskSectionViewer) {
            return [];
        }

        $links = [];
        foreach ($this->configuredTabs as $tab) {
            if (!$this->tabAllowed($tab, $viewer)) {
                continue;
            }
            try {
                $href = $this->urls->generate($tab->route, $this->routeParameters($tab, $viewer));
            } catch (Throwable $exception) {
                // A tab whose route cannot be built (unknown route, missing or invalid parameter) is dropped; the page
                // still renders. The route name and the exception class only.
                $this->logger->warning('TaskBoard task tab {tab} left out: route {route} failed with {class}', ['bundle' => 'nowo_task_board', 'tab' => $tab->key, 'route' => $tab->route, 'class' => $exception::class]);

                continue;
            }
            $links[] = [
                'key'          => $tab->key,
                'label'        => $tab->label,
                'label_domain' => $tab->labelDomain,
                'icon'         => $tab->icon,
                'href'         => $href,
            ];
        }

        return $links;
    }

    /**
     * The sections of one provider; a failing provider (or one returning anything but {@see TaskSection}) gives none.
     *
     * @return list<TaskSection>
     */
    private function provided(TaskSectionProviderInterface $provider, TaskSectionViewer $viewer): array
    {
        $found = [];

        try {
            foreach ($provider->sections($viewer) as $section) {
                if (!$section instanceof TaskSection) {
                    throw new UnexpectedValueException(sprintf('A task section provider returned %s.', get_debug_type($section)));
                }
                $found[] = $section;
            }
        } catch (Throwable $exception) {
            // A failing provider never breaks the task page: its sections are left out. The class at warning level; the
            // message (which may hold data) at debug only.
            $this->logger->warning('TaskBoard task section provider {provider} failed: {class}', ['bundle' => 'nowo_task_board', 'provider' => $provider::class, 'class' => $exception::class]);
            $this->logger->debug('TaskBoard task section provider {provider} failed: {message}', ['bundle' => 'nowo_task_board', 'provider' => $provider::class, 'exception' => $exception, 'message' => $exception->getMessage()]);

            return [];
        }

        return $found;
    }

    private function tabAllowed(TaskTab $tab, TaskSectionViewer $viewer): bool
    {
        $allowed = false;
        foreach ($this->tabVisibility as $visibility) {
            try {
                $allowed = $visibility->isTabVisible($tab->key, $viewer);
            } catch (Throwable $exception) {
                $this->logger->warning('TaskBoard task tab visibility {visibility} failed: {class}', ['bundle' => 'nowo_task_board', 'visibility' => $visibility::class, 'class' => $exception::class]);
                $allowed = false;
            }
            if ($allowed) {
                break;
            }
        }

        $event = new TaskTabCheckEvent($tab->key, $viewer, $allowed);
        $this->eventDispatcher?->dispatch($event, TaskBoardEvents::TASK_TAB_CHECK);

        return $event->isAllowed();
    }

    /**
     * @return array<string, scalar|null>
     */
    private function routeParameters(TaskTab $tab, TaskSectionViewer $viewer): array
    {
        return array_map(static fn (string|int|float|bool|null $value): string|int|float|bool|null => match ($value) {
            '{taskId}'    => $viewer->taskId,
            '{boardId}'   => $viewer->boardId,
            '{tenantKey}' => $viewer->tenantKey,
            default       => $value,
        }, $tab->routeParameters);
    }
}
