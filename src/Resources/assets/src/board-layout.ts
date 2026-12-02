import { applyCssVars } from './css-vars';
import { safeStorage } from './storage';

/**
 * Since 3.14.0 (Beacon 2026-12-01): the board's layout helpers, kept out of the Stimulus controller so they are unit
 * tested. No state outside the instances: every one belongs to one board element and is dropped with it.
 *
 * - {@link FitViewport} (TB-FIT, `board.fit_viewport`): the board takes the room left under it in its scroll container.
 * - {@link BoardPan} (TB-PAN, `board.pan`): dragging the board's background with a mouse or pen scrolls it sideways.
 * - {@link ColumnResize} (TB-WIDTH): the width of the columns, dragged or set with the arrow keys, saved per person and board.
 *
 * No animation is involved (nothing for `prefers-reduced-motion` to reduce).
 */

export const PAN_THRESHOLD = 4;

/** Interactive elements a pan never starts on. Only those inside the board count: see {@link isPanTarget}. */
export const INTERACTIVE_SELECTOR =
    'a[href], button, input, select, textarea, label, summary, [contenteditable], [role="button"], [role="menu"], [role="separator"], [tabindex]';

const CARD_SELECTOR = '.nowo-task-board__task, [data-nowo-task-board-target="task"]';

/**
 * Whether a press on `target` may start a pan of `board`: not on a card, a draggable element or an interactive element
 * **of the board**. The board itself (it is a focusable region) and the focusable `<main>` around it do not count.
 */
export function isPanTarget(target: EventTarget | null, board: HTMLElement): boolean {
    if (!(target instanceof Element) || !board.contains(target)) {
        return false;
    }
    if (target.closest(CARD_SELECTOR) !== null || target.closest('[draggable="true"]') !== null) {
        return false;
    }
    const interactive = target.closest(INTERACTIVE_SELECTOR);

    return interactive === null || interactive === board || !board.contains(interactive);
}

/** Drag-to-pan with the primary button of a mouse or pen. Touch pans natively. */
export class BoardPan {
    private startX = 0;

    private startScroll = 0;

    private pointerId: number | null = null;

    private panning = false;

    private swallowClick = false;

    constructor(
        private readonly board: HTMLElement,
        private readonly threshold = PAN_THRESHOLD,
    ) {}

    attach(): void {
        this.board.addEventListener('pointerdown', this.onDown);
        this.board.addEventListener('pointermove', this.onMove);
        this.board.addEventListener('pointerup', this.onEnd);
        this.board.addEventListener('pointercancel', this.onEnd);
        this.board.addEventListener('click', this.onClick, true);
    }

    detach(): void {
        this.board.removeEventListener('pointerdown', this.onDown);
        this.board.removeEventListener('pointermove', this.onMove);
        this.board.removeEventListener('pointerup', this.onEnd);
        this.board.removeEventListener('pointercancel', this.onEnd);
        this.board.removeEventListener('click', this.onClick, true);
        this.finish();
    }

    private onDown = (event: PointerEvent): void => {
        if (event.button !== 0 || (event.pointerType !== 'mouse' && event.pointerType !== 'pen')) {
            return;
        }
        if (this.board.scrollWidth <= this.board.clientWidth || !isPanTarget(event.target, this.board)) {
            return;
        }
        this.pointerId = event.pointerId;
        this.startX = event.clientX;
        this.startScroll = this.board.scrollLeft;
        this.panning = false;
    };

    private onMove = (event: PointerEvent): void => {
        if (this.pointerId === null || event.pointerId !== this.pointerId) {
            return;
        }
        const dx = event.clientX - this.startX;
        if (!this.panning) {
            if (Math.abs(dx) < this.threshold) {
                return;
            }
            this.panning = true;
            try {
                this.board.setPointerCapture(event.pointerId);
            } catch {
                // The pointer is already gone: the pan still works while it moves over the board.
            }
            this.board.classList.add('is-panning');
        }
        this.board.scrollLeft = this.startScroll - dx;
    };

    private onEnd = (event: PointerEvent): void => {
        if (this.pointerId === null || event.pointerId !== this.pointerId) {
            return;
        }
        this.finish();
    };

    /** The click that ends a pan is swallowed once; a timer drops the flag if no click follows. */
    private finish(): void {
        if (this.panning) {
            this.swallowClick = true;
            window.setTimeout(() => {
                this.swallowClick = false;
            }, 0);
            try {
                if (this.pointerId !== null && this.board.hasPointerCapture(this.pointerId)) {
                    this.board.releasePointerCapture(this.pointerId);
                }
            } catch {
                // Released with the pointer.
            }
        }
        this.board.classList.remove('is-panning');
        this.panning = false;
        this.pointerId = null;
    }

    private onClick = (event: Event): void => {
        if (!this.swallowClick) {
            return;
        }
        this.swallowClick = false;
        event.preventDefault();
        event.stopPropagation();
    };
}

/** The nearest ancestor that scrolls vertically (`overflow-y: auto | scroll`), or null: the document scrolls. */
export function scrollContainer(element: HTMLElement): HTMLElement | null {
    for (let node = element.parentElement; node !== null; node = node.parentElement) {
        const overflow = window.getComputedStyle(node).overflowY;
        if (overflow === 'auto' || overflow === 'scroll') {
            return node;
        }
    }

    return null;
}

/**
 * The room left for the board: from its top to the bottom of the scroll container (or the window), minus what follows it in
 * the container. Never negative; the stylesheet's `min-height` (`--nowo-task-board-min-height`, 18rem) is the floor.
 */
export function measureRoom(board: HTMLElement, container: HTMLElement | null): number {
    const box = board.getBoundingClientRect();
    if (container === null) {
        const root = document.documentElement;
        const following = root.scrollHeight - (box.bottom + window.scrollY);

        return Math.max(0, Math.floor(root.clientHeight - box.top - Math.max(0, following)));
    }
    const area = container.getBoundingClientRect();
    const following = container.scrollHeight - (box.bottom - area.top + container.scrollTop);

    return Math.max(0, Math.floor(area.bottom - box.top - Math.max(0, following)));
}

/** `board.fit_viewport`: sets `--nowo-task-board-height` and keeps it current. */
export class FitViewport {
    private frame: number | null = null;

    private observer: ResizeObserver | null = null;

    private container: HTMLElement | null = null;

    constructor(private readonly board: HTMLElement) {}

    attach(): void {
        this.container = scrollContainer(this.board);
        window.addEventListener('resize', this.schedule);
        if (typeof ResizeObserver !== 'undefined') {
            this.observer = new ResizeObserver(this.schedule);
            const root = this.container ?? document.body;
            this.observer.observe(root);
            Array.from(root.children).forEach((child) => this.observer?.observe(child));
        }
        this.update();
    }

    detach(): void {
        window.removeEventListener('resize', this.schedule);
        this.observer?.disconnect();
        this.observer = null;
        if (this.frame !== null) {
            window.cancelAnimationFrame(this.frame);
            this.frame = null;
        }
        this.board.style.removeProperty('--nowo-task-board-height');
    }

    /** Measures now and sets the property when it changed (so the observer settles instead of looping). */
    update(): void {
        const value = `${measureRoom(this.board, this.container)}px`;
        if (this.board.style.getPropertyValue('--nowo-task-board-height') !== value) {
            this.board.style.setProperty('--nowo-task-board-height', value);
        }
    }

    private schedule = (): void => {
        if (this.frame !== null) {
            return;
        }
        this.frame = window.requestAnimationFrame(() => {
            this.frame = null;
            this.update();
        });
    };
}

export const RESIZE_STEP = 16;
export const MIN_COLUMN_WIDTH = 224;
export const MAX_COLUMN_WIDTH = 480;
export const USER_WIDTH_VAR = '--nowo-task-column-width-user';
export const WIDTH_EVENT = 'nowo-task-board:column-width';

export function clampWidth(pixels: number): number {
    return Math.min(MAX_COLUMN_WIDTH, Math.max(MIN_COLUMN_WIDTH, Math.round(pixels)));
}

/** The width saved under `key` (pixels in range), or null; every storage failure reads as none. */
export function readStoredWidth(key: string, storage: Storage | null = safeStorage()): number | null {
    try {
        const value = Number(storage?.getItem(key) ?? '');

        return Number.isFinite(value) && value >= MIN_COLUMN_WIDTH && value <= MAX_COLUMN_WIDTH ? value : null;
    } catch {
        return null;
    }
}

/** Saves the width (null forgets it); a blocked or full storage keeps nothing and is ignored. */
export function writeStoredWidth(key: string, width: number | null, storage: Storage | null = safeStorage()): void {
    try {
        if (width === null) {
            storage?.removeItem(key);
        } else {
            storage?.setItem(key, String(width));
        }
    } catch {
        // Private mode or quota: the width is simply not remembered.
    }
}

export interface ColumnResizeOptions {
    /** Local storage key (per person and board), or '' for none. */
    storageKey: string;
    /** The host keeps the width (`board.column_width_preference`): only the event is fired, local storage is left alone. */
    host: boolean;
    storage?: Storage | null;
}

/**
 * Drag (or arrow keys) on the separator at the right edge of a column header: every column of the board gets the width.
 * The width is a user-level override (`--nowo-task-column-width-user`) of the board's setting; a double click clears it.
 */
export class ColumnResize {
    private readonly storage: Storage | null;

    private startX = 0;

    private startWidth = 0;

    private dragging: HTMLElement | null = null;

    /** The width this instance last set; null while the board's own (or the host's) width is in force. */
    private width: number | null = null;

    constructor(
        private readonly board: HTMLElement,
        private readonly handles: HTMLElement[],
        private readonly options: ColumnResizeOptions,
    ) {
        this.storage = options.storage === undefined ? safeStorage() : options.storage;
    }

    attach(): void {
        if (!this.options.host && this.options.storageKey !== '') {
            const stored = readStoredWidth(this.options.storageKey, this.storage);
            if (stored !== null) {
                this.apply(stored);
            }
        }
        this.handles.forEach((handle) => {
            handle.hidden = false;
            handle.addEventListener('pointerdown', this.onDown);
            handle.addEventListener('pointermove', this.onMove);
            handle.addEventListener('pointerup', this.onUp);
            handle.addEventListener('pointercancel', this.onUp);
            handle.addEventListener('keydown', this.onKey);
            handle.addEventListener('dblclick', this.onReset);
        });
        this.syncValue(this.width ?? this.current());
    }

    detach(): void {
        this.handles.forEach((handle) => {
            handle.removeEventListener('pointerdown', this.onDown);
            handle.removeEventListener('pointermove', this.onMove);
            handle.removeEventListener('pointerup', this.onUp);
            handle.removeEventListener('pointercancel', this.onUp);
            handle.removeEventListener('keydown', this.onKey);
            handle.removeEventListener('dblclick', this.onReset);
        });
    }

    /** The width of the first column now, in pixels (the lower bound when the browser cannot tell). */
    current(): number {
        const column = this.board.querySelector<HTMLElement>('[data-nowo-task-board-target="column"]');

        return clampWidth(column?.getBoundingClientRect().width || MIN_COLUMN_WIDTH);
    }

    private apply(width: number): void {
        this.width = width;
        this.board.style.setProperty(USER_WIDTH_VAR, `${width}px`);
        this.board.classList.add('is-sized');
        this.syncValue(width);
    }

    private syncValue(width: number): void {
        this.handles.forEach((handle) => handle.setAttribute('aria-valuenow', String(width)));
    }

    private save(width: number | null): void {
        if (!this.options.host && this.options.storageKey !== '') {
            writeStoredWidth(this.options.storageKey, width, this.storage);
        }
        this.board.dispatchEvent(
            new CustomEvent(WIDTH_EVENT, { bubbles: true, detail: { boardId: this.board.dataset.boardId ?? '', width } }),
        );
    }

    private onDown = (event: PointerEvent): void => {
        if (event.button !== 0) {
            return;
        }
        // No text selection and no column drag (the header is draggable) from the handle.
        event.preventDefault();
        event.stopPropagation();
        this.dragging = event.currentTarget as HTMLElement;
        this.startX = event.clientX;
        this.startWidth = this.width ?? this.current();
        try {
            this.dragging.setPointerCapture(event.pointerId);
        } catch {
            // The pointer is already gone.
        }
    };

    private onMove = (event: PointerEvent): void => {
        if (this.dragging === null) {
            return;
        }
        const direction = this.board.closest('[dir="rtl"]') !== null ? -1 : 1;
        this.apply(clampWidth(this.startWidth + direction * (event.clientX - this.startX)));
    };

    private onUp = (): void => {
        if (this.dragging === null) {
            return;
        }
        this.dragging = null;
        this.save(this.width);
    };

    private onKey = (event: KeyboardEvent): void => {
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
            return;
        }
        event.preventDefault();
        const step = event.key === 'ArrowRight' ? RESIZE_STEP : -RESIZE_STEP;
        const width = clampWidth((this.width ?? this.current()) + step);
        this.apply(width);
        this.save(width);
    };

    private onReset = (event: Event): void => {
        event.preventDefault();
        this.board.style.removeProperty(USER_WIDTH_VAR);
        this.board.classList.remove('is-sized');
        this.width = null;
        // The board's own setting (data-nowo-task-vars) stays in force.
        applyCssVars(this.board);
        this.syncValue(this.current());
        this.save(null);
    };
}
