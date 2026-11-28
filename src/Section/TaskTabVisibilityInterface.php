<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Section;

/**
 * Since 3.8.0: who sees a host tab of the task page (`templates.task_tabs`). With `autoconfigure` the service is tagged
 * `nowo_task_board.task_tab_visibility` (or tag it by hand). A tab is shown when one implementation answers true (and no
 * `TaskBoardEvents::TASK_TAB_CHECK` listener denies it); without any, no tab is shown (deny by default).
 *
 * Asked only for a viewer who may view the task (and, with tenancy, only for a task of the request's tenant). An
 * implementation that fails counts as false and is logged. Stateless: no viewer or answer in a property (REQ-RUNTIME-002).
 */
interface TaskTabVisibilityInterface
{
    public function isTabVisible(string $tabKey, TaskSectionViewer $viewer): bool;
}
