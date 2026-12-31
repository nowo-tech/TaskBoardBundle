/**
 * TaskBoard bundle frontend entrypoint (Stimulus controllers).
 */
import { Application } from '@hotwired/stimulus';
import BoardController from './board-controller';
import ColumnCardsController from './column-cards-controller';
import AddTaskModalController from './add-task-modal-controller';
import ListFilterController from './list-filter-controller';
import ListRowsController from './list-rows-controller';
import TaskNavController from './task-nav-controller';
import SubtaskTreeController from './subtask-tree-controller';
import TaskStatusController from './task-status-controller';
import TaskMembersModalController from './task-members-modal-controller';
import TaskPriorityModalController from './task-priority-modal-controller';
import TaskLinksModalController from './task-links-modal-controller';
import GanttController from './gantt-controller';
import EditColumnModalController from './edit-column-modal-controller';
import PickerController from './picker-controller';
import OptionFilterController from './option-filter-controller';
import MentionController from './mention-controller';
import ActivityFilterController from './activity-filter-controller';
import ContainerBrowserController from './container-browser-controller';
import SyncProgressController from './sync-progress-controller';
import SyncQueuedController from './sync-queued-controller';
import SelectAnchorController from './select-anchor-controller';
import BoardCreateStepsController from './board-create-steps-controller';
import FilterFoldController from './filter-fold-controller';
import CalendarController from './calendar-controller';
import QuickAddController from './quick-add-controller';
import { installClampTitles } from './clamp-title';
import TitleFieldController from './title-field-controller';
import DeleteConfirmController from './delete-confirm-controller';
import TreeFoldController from './tree-fold-controller';
import PlanTreeController from './plan-tree-controller';
import { installDrawerStay } from './drawer-stay';
import { installFormConfirm } from './ask-confirm';
import { installBoardOpeners } from './board-openers';
import { installColumnCollapse } from './column-collapse';
import { installMenuRoom } from './menu-room';
import { installSharedMenus } from './task-menu-shared';
import { installQuestionAsk } from './task-questions';
import { observeCssVars } from './css-vars';
import { createBundleLogger } from './logger';

declare const __TASK_BOARD_BUILD_TIME__: string;

if (typeof __TASK_BOARD_BUILD_TIME__ !== 'undefined') {
    document.documentElement.dataset.taskBoardBuild = __TASK_BOARD_BUILD_TIME__;
}

createBundleLogger('task-board', {
    buildTime: typeof __TASK_BOARD_BUILD_TIME__ !== 'undefined' ? __TASK_BOARD_BUILD_TIME__ : undefined,
}).scriptLoaded();

const application = Application.start();
application.register('nowo-task-board', BoardController);
// Since 3.34.0 (board.cards.progressive): the next cards of a column, in batches.
application.register('nowo-task-board-column-cards', ColumnCardsController);
application.register('nowo-task-board-create-steps', BoardCreateStepsController);
application.register('nowo-task-board-add-task-modal', AddTaskModalController);
application.register('nowo-task-board-list-filter', ListFilterController);
// Since 3.35.0 (TB-VIEWS-ALL-TASKS).
application.register('nowo-task-board-list-rows', ListRowsController);
// Since 2.0.0: the filter fold works with no host peer (a bundle identifier, so a host's own peer never toggles it twice).
application.register('nowo-task-board-filter-fold', FilterFoldController);
application.register('nowo-task-board-subtask-tree', SubtaskTreeController);
application.register('nowo-task-board-task-status', TaskStatusController);
application.register('nowo-task-board-task-members-modal', TaskMembersModalController);
application.register('nowo-task-board-task-priority-modal', TaskPriorityModalController);
application.register('nowo-task-board-task-links-modal', TaskLinksModalController);
application.register('nowo-task-board-gantt', GanttController);
// Since 2.1.0 (spec 214).
application.register('nowo-task-board-calendar', CalendarController);
application.register('nowo-task-board-edit-column-modal', EditColumnModalController);
application.register('nowo-task-board-picker', PickerController);
application.register('nowo-task-board-option-filter', OptionFilterController);
application.register('nowo-task-board-mention', MentionController);
application.register('nowo-task-board-activity-filter', ActivityFilterController);
application.register('nowo-task-board-task-nav', TaskNavController);
// Since 1.23: provider connections.
application.register('nowo-task-board-container-browser', ContainerBrowserController);
application.register('nowo-task-board-sync-progress', SyncProgressController);
// Since 3.35.1: a refresh that waits for a worker.
application.register('nowo-task-board-sync-queued', SyncQueuedController);
// Since 1.24: the import help link follows the selected source (help_link.anchor_from: source).
application.register('nowo-task-board-select-anchor', SelectAnchorController);
// Since 3.11.0 (Beacon 2026-12-01): the quick add of a column (one task per line) and Delete board's typed name.
application.register('nowo-task-board-quick-add', QuickAddController);
// Since 3.19.1 (TB-NARROW): the task title is a wrapping textarea; Enter saves, a line break becomes a space.
application.register('nowo-task-board-title-field', TitleFieldController);
application.register('nowo-task-board-delete-confirm', DeleteConfirmController);
// Since 3.16.0 (TB-GANTT-FOLD, web_ui.tree_fold): subtasks fold in the Gantt and the List.
application.register('nowo-task-board-tree-fold', TreeFoldController);
// Unreleased (import-plan wizard): the Lists step's tree opens levels in place.
application.register('nowo-task-board-plan-tree', PlanTreeController);

// Since 2.0.0: forms with data-confirm ask through the kit's dialog.
installFormConfirm(document);
// Since 2.0.0 (TB-10): a host's button opens the column-set dialogs.
installBoardOpeners(document);
// Since 2.22.0: "Hide / collapse" of a column header's menu.
installColumnCollapse(document);
// Since 2.22.0: Status, Priority and Due date of the task menus, from the page's one template.
installSharedMenus(document);
// Since 3.35.0 (TB-ROW-MENU-TOP-LAYER): the task and column menus never leave the window.
installMenuRoom(document);
// Since 2.23.0 (Beacon spec 242): links to the ask form of a task's questions open it.
installQuestionAsk(document);
// Since 3.16.0 (TB-DRAWER-STAY, web_ui.drawer_stay): a dialog saved from the task panel keeps the panel open.
installDrawerStay(document);
// Since 3.33.0 (TB-HEADER-FORM): a column name cut to two lines shows its full text as a tooltip.
installClampTitles(document);

// Since 1.11: CSS custom properties from data-nowo-task-vars (no inline style), also inside panels loaded later.
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => observeCssVars(document.documentElement));
} else {
    observeCssVars(document.documentElement);
}
