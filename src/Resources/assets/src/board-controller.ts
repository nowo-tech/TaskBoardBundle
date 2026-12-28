import { Controller } from '@hotwired/stimulus';
import { BoardPan, ColumnResize, FitViewport } from './board-layout';
import { openTransitionDialog } from './transition-dialog';
import { moveUrlOf } from './move-url';

/**
 * Kanban board: drag tasks between columns, reorder columns, POST changes to the server.
 */
export default class BoardController extends Controller<HTMLElement> {
    static targets = ['column', 'task', 'resizeHandle'];

    static values = {
        reorderUrl: String,
        reorderCsrfToken: String,
        moveCsrfToken: String,
        // Since 3.14.0 (Beacon 2026-12-01): board.fit_viewport, board.pan and the dragged column width.
        fitViewport: Boolean,
        pan: Boolean,
        widthKey: String,
        widthHost: Boolean,
        userWidth: Number,
    };

    declare readonly columnTargets: HTMLElement[];

    declare readonly taskTargets: HTMLElement[];

    declare readonly reorderUrlValue: string;

    declare readonly reorderCsrfTokenValue: string;

    declare readonly moveCsrfTokenValue: string;

    declare readonly resizeHandleTargets: HTMLElement[];

    declare readonly fitViewportValue: boolean;

    declare readonly panValue: boolean;

    declare readonly widthKeyValue: string;

    declare readonly widthHostValue: boolean;

    declare readonly userWidthValue: number;

    private layout: { detach(): void }[] = [];

    private columnResize: ColumnResize | null = null;

    private draggedTask: HTMLElement | null = null;

    private draggingColumn: HTMLElement | null = null;

    connect(): void {
        this.connectLayout();

        this.columnTargets.forEach((column) => {
            column.addEventListener('dragover', this.onDragOver);
            column.addEventListener('drop', this.onDrop);

            const header = column.querySelector('[data-column-handle]');
            if (header instanceof HTMLElement) {
                header.addEventListener('dragstart', this.onColumnDragStart);
                header.addEventListener('dragend', this.onColumnDragEnd);
            }
        });
    }

    disconnect(): void {
        this.layout.forEach((part) => part.detach());
        this.layout = [];

        this.columnTargets.forEach((column) => {
            column.removeEventListener('dragover', this.onDragOver);
            column.removeEventListener('drop', this.onDrop);

            const header = column.querySelector('[data-column-handle]');
            if (header instanceof HTMLElement) {
                header.removeEventListener('dragstart', this.onColumnDragStart);
                header.removeEventListener('dragend', this.onColumnDragEnd);
            }
        });
    }

    /**
     * Since 3.34.0 (board.cards.progressive): each card, also one a column appends later, is draggable from the moment it
     * is a target (Stimulus calls these for the cards of the first response too, and on disconnect).
     */
    taskTargetConnected(task: HTMLElement): void {
        task.addEventListener('dragstart', this.onTaskDragStart);
        task.addEventListener('dragend', this.onTaskDragEnd);
    }

    taskTargetDisconnected(task: HTMLElement): void {
        task.removeEventListener('dragstart', this.onTaskDragStart);
        task.removeEventListener('dragend', this.onTaskDragEnd);
    }

    /** Since 3.14.0: the fit, the pan and the column resize (each an instance of board-layout.ts, dropped on disconnect). */
    private connectLayout(): void {
        if (this.fitViewportValue) {
            const fit = new FitViewport(this.element);
            fit.attach();
            this.layout.push(fit);
        }
        if (this.panValue) {
            const pan = new BoardPan(this.element);
            pan.attach();
            this.layout.push(pan);
        }
        if (this.resizeHandleTargets.length > 0) {
            const resize = new ColumnResize(this.element, this.resizeHandleTargets, { storageKey: this.widthKeyValue, host: this.widthHostValue, userWidth: this.userWidthValue });
            resize.attach();
            this.columnResize = resize;
            this.layout.push(resize);
        }
    }

    private onTaskDragStart = (event: Event): void => {
        const task = event.currentTarget as HTMLElement;
        this.draggedTask = task;
        this.draggingColumn = null;
        task.classList.add('is-dragging');
        if (event instanceof DragEvent && event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', task.dataset.taskId ?? '');
        }
    };

    private onTaskDragEnd = (): void => {
        if (this.draggedTask) {
            this.draggedTask.classList.remove('is-dragging');
            this.draggedTask = null;
        }
        this.clearColumnDropTargets();
    };

    private onColumnDragStart = (event: Event): void => {
        // The resize handle sits in the draggable header (the dragstart target is the header, never the handle): while a
        // press on the handle is in progress (ColumnResize.resizing) no column drag starts.
        if (this.columnResize?.resizing) {
            event.preventDefault();

            return;
        }
        const header = event.currentTarget as HTMLElement;
        const column = header.closest('[data-nowo-task-board-target="column"]');
        if (!(column instanceof HTMLElement) || column.classList.contains('nowo-task-board__column--add')) {
            return;
        }

        this.draggingColumn = column;
        this.draggedTask = null;
        column.classList.add('is-dragging-column');
        if (event instanceof DragEvent && event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', column.dataset.columnId ?? '');
        }
    };

    private onColumnDragEnd = (): void => {
        if (this.draggingColumn) {
            this.draggingColumn.classList.remove('is-dragging-column');
            this.draggingColumn = null;
        }
        this.clearColumnDropTargets();
    };

    private onDragOver = (event: Event): void => {
        if (!(event.currentTarget instanceof HTMLElement)) {
            return;
        }

        const column = event.currentTarget;
        if (column.classList.contains('nowo-task-board__column--add')) {
            return;
        }

        event.preventDefault();
        if (event instanceof DragEvent && event.dataTransfer) {
            event.dataTransfer.dropEffect = 'move';
        }

        if (this.draggingColumn && this.draggingColumn !== column) {
            column.classList.add('is-drop-target');
        }
    };

    private onDrop = async (event: Event): Promise<void> => {
        event.preventDefault();
        if (!(event.currentTarget instanceof HTMLElement)) {
            return;
        }

        const column = event.currentTarget;
        if (column.classList.contains('nowo-task-board__column--add')) {
            return;
        }

        if (this.draggingColumn) {
            this.reorderColumn(column);
            return;
        }

        if (!this.draggedTask) {
            return;
        }

        const columnId = column.dataset.columnId ?? '';
        const moveUrl = moveUrlOf(this.draggedTask, this.element as HTMLElement);
        if (columnId === '' || moveUrl === '') {
            return;
        }

        const list = column.querySelector('[data-nowo-task-board-target="taskList"]');
        const position = list instanceof HTMLElement
            ? list.querySelectorAll('[data-nowo-task-board-target="task"]').length
            : 0;

        const body = new URLSearchParams();
        body.set('columnId', columnId);
        // Since 3.34.0: a drop is "at the end of the column" (the server's real end, also of a column still loading its
        // cards); `position` stays for a server before 3.34.0.
        body.set('placement', 'end');
        body.set('position', String(position));
        if (this.moveCsrfTokenValue !== '') {
            body.set('_token', this.moveCsrfTokenValue);
        }

        try {
            const response = await fetch(moveUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                body: body.toString(),
                credentials: 'same-origin',
            });

            // Since 3.27.0 (Beacon minor B): 422, the column requires fields — the "Move task" dialog asks for them.
            if (response.status === 422) {
                const payload: unknown = await response.json().catch(() => null);
                if (!openTransitionDialog(document, payload, (url) => window.location.assign(url))) {
                    window.location.reload();
                }
                this.clearColumnDropTargets();

                return;
            }
            // 409: the host's limit refused reopening the task; the page shows why.
            if (response.ok || response.status === 409) {
                window.location.reload();
            }
        } catch {
            // The request did not finish (offline, or the page is leaving): the board shows what the server has.
            window.location.reload();
        }

        this.clearColumnDropTargets();
    };

    private reorderColumn(targetColumn: HTMLElement): void {
        if (!this.draggingColumn || this.draggingColumn === targetColumn) {
            return;
        }

        targetColumn.parentNode?.insertBefore(this.draggingColumn, targetColumn);
        this.submitColumnOrder();
        this.draggingColumn = null;
        this.clearColumnDropTargets();
    }

    private submitColumnOrder(): void {
        if (this.reorderUrlValue === '') {
            window.location.reload();
            return;
        }

        const body = new URLSearchParams();
        this.columnTargets.forEach((column) => {
            if (column.classList.contains('nowo-task-board__column--add')) {
                return;
            }

            const columnId = column.dataset.columnId ?? '';
            if (columnId !== '') {
                body.append('columnOrder[]', columnId);
            }
        });
        if (this.reorderCsrfTokenValue !== '') {
            body.set('_token', this.reorderCsrfTokenValue);
        }

        fetch(this.reorderUrlValue, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString(),
            credentials: 'same-origin',
        }).then((response) => {
            if (response.ok) {
                window.location.reload();
            }
        });
    }

    private clearColumnDropTargets(): void {
        this.columnTargets.forEach((column) => column.classList.remove('is-drop-target'));
    }
}
