<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use Nowo\TaskBoardBundle\Section\TaskSectionViewer;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Since 3.8.0: dispatched as {@see TaskBoardEvents::TASK_TAB_CHECK} for each host tab of the task page
 * (`templates.task_tabs`), after the task's view check passed. The default decision ({@see self::isDefaultGranted()}) is
 * true only when a `TaskTabVisibilityInterface` allowed the tab; a listener calls {@see self::grant()} or
 * {@see self::deny()} (the last call wins). Ids only (REQ-ARCH-001 rule 4).
 */
final class TaskTabCheckEvent extends Event
{
    private bool $granted = false;

    private bool $denied = false;

    public function __construct(
        private readonly string $tabKey,
        private readonly TaskSectionViewer $viewer,
        private readonly bool $defaultGranted = false,
    ) {
    }

    public function getTabKey(): string
    {
        return $this->tabKey;
    }

    public function getViewer(): TaskSectionViewer
    {
        return $this->viewer;
    }

    public function getTaskId(): string
    {
        return $this->viewer->taskId;
    }

    public function getUserId(): ?string
    {
        return $this->viewer->userId;
    }

    public function isDefaultGranted(): bool
    {
        return $this->defaultGranted;
    }

    public function grant(): void
    {
        // @igor-ignore - Request-scoped Event DTO; not a shared worker service.
        $this->granted = true;
        // @igor-ignore - Request-scoped Event DTO; not a shared worker service.
        $this->denied = false;
    }

    public function deny(): void
    {
        // @igor-ignore - Request-scoped Event DTO; not a shared worker service.
        $this->denied = true;
        // @igor-ignore - Request-scoped Event DTO; not a shared worker service.
        $this->granted = false;
    }

    public function isGranted(): bool
    {
        return $this->granted;
    }

    public function isDenied(): bool
    {
        return $this->denied;
    }

    /** The decision: a listener's grant or deny, else the default. */
    public function isAllowed(): bool
    {
        return $this->granted || (!$this->denied && $this->defaultGranted);
    }
}
