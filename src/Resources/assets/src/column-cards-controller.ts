import { Controller } from '@hotwired/stimulus';

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS, `board.cards.progressive`): the next cards of one board column, appended in batches
 * (`nowo-task-board-column-cards`, on the column `<section>` of `_board_column.html.twig` when the column has more cards
 * than the first response drew).
 *
 * - `prefetch: visible`: an IntersectionObserver loads the next batch when the column's end nears the viewport. When the
 *   list scrolls inside the column (`board.fit_viewport`) the root is the list and the sentinel its last card (a root
 *   margin only grows the root, so a preload inside an inner scroller needs that root); else the root is the viewport
 *   and the sentinel the "Show N more" link.
 * - `prefetch: eager`: batches one after another per column, at most {@link MAX_EAGER} requests at a time on the board
 *   (low fetch priority); a column folded by Hide / collapse waits until it is expanded.
 * - A click on the link loads the same batch; without JavaScript the link opens the column's cards page.
 * - Each answer is parsed through a `<template>` (a same-origin fragment of the bundle's card partial); a card already in
 *   the column (moved meanwhile) is skipped. The cursor comes from `X-Nowo-Task-Board-Next` (empty: the column is
 *   complete). Auto-loading stops after `max` cards; past it the link stays a plain link.
 * - `#nowo-task-card-<id>` (the redirect after a create) that is not on the page: the columns load batches until the
 *   card is there (bounded by `max`), then it is scrolled into view.
 * - Events: `nowo-task-board-column-cards:loaded` {columnId, loaded, total, complete}, `nowo-task-board-column-cards:failed`
 *   {columnId}, and `nowo-task-board:cards-complete` on the board once every progressive column is complete.
 */
export const CARDS_HEADER = 'X-Nowo-Task-Board-Cards';
export const NEXT_HEADER = 'X-Nowo-Task-Board-Next';
export const TOTAL_HEADER = 'X-Nowo-Task-Board-Total';
/** Eager requests in flight at a time on one board. */
export const MAX_EAGER = 2;
export const COMPLETE_ATTR = 'data-nowo-task-board-column-complete';
export const BOARD_COMPLETE_EVENT = 'nowo-task-board:cards-complete';

const CARD = '[data-nowo-task-board-target="task"]';
const BOARD = '[data-controller~="nowo-task-board"]';
const PROGRESSIVE = '[data-controller~="nowo-task-board-column-cards"]';
const HASH = /^#(nowo-task-card-[A-Za-z0-9_-]+)$/;

/** The request slots shared by the columns of one board: at most `limit` run, the others wait in order. */
export class RequestSlots {
    private running = 0;

    private readonly waiting: (() => void)[] = [];

    constructor(private readonly limit: number = MAX_EAGER) {}

    get active(): number {
        return this.running;
    }

    acquire(): Promise<void> {
        if (this.running < this.limit) {
            this.running += 1;

            return Promise.resolve();
        }

        return new Promise((resolve) => this.waiting.push(resolve));
    }

    release(): void {
        const next = this.waiting.shift();
        if (next !== undefined) {
            next();

            return;
        }
        this.running = Math.max(0, this.running - 1);
    }
}

const slotsByBoard = new WeakMap<Element, RequestSlots>();

/** The slots of the board (one per board element, dropped with it). */
export function slotsOf(board: Element): RequestSlots {
    let slots = slotsByBoard.get(board);
    if (slots === undefined) {
        slots = new RequestSlots();
        slotsByBoard.set(board, slots);
    }

    return slots;
}

/** The card id of `#nowo-task-card-<id>`, or ''. */
export function wantedCard(hash: string): string {
    return HASH.exec(hash)?.[1] ?? '';
}

/** The fragment (and no-JavaScript page) URL of the next batch: `after=<cursor>`, the page's `sort` unless it has one. */
export function batchUrl(url: string, cursor: string, pageHref: string): string {
    const target = new URL(url, pageHref);
    target.searchParams.set('after', cursor);
    const sort = new URL(pageHref).searchParams.get('sort');
    if (sort !== null && sort !== '' && !target.searchParams.has('sort')) {
        target.searchParams.set('sort', sort);
    }

    return target.pathname + target.search;
}

/** The list scrolls inside the column (board.fit_viewport): it is the observer's root. */
function scrollsItself(list: HTMLElement): boolean {
    const overflow = window.getComputedStyle(list).overflowY;

    return overflow === 'auto' || overflow === 'scroll';
}

export default class ColumnCardsController extends Controller<HTMLElement> {
    static targets = ['list', 'more', 'status', 'error'];

    static values = {
        url: String,
        cursor: String,
        total: Number,
        prefetch: { type: String, default: 'visible' },
        max: { type: Number, default: 5000 },
        moreLabel: String,
        loadingLabel: String,
    };

    declare readonly listTarget: HTMLElement;

    declare readonly moreTarget: HTMLAnchorElement;

    declare readonly hasStatusTarget: boolean;

    declare readonly statusTarget: HTMLElement;

    declare readonly errorTarget: HTMLElement;

    declare readonly urlValue: string;

    declare cursorValue: string;

    declare totalValue: number;

    declare readonly prefetchValue: string;

    declare readonly maxValue: number;

    declare readonly moreLabelValue: string;

    declare readonly loadingLabelValue: string;

    private abort = new AbortController();

    private observer: IntersectionObserver | null = null;

    private folding: MutationObserver | null = null;

    private loading: Promise<boolean> | null = null;

    private pumping = false;

    connect(): void {
        this.abort = new AbortController();
        this.refresh();
        if (this.prefetchValue === 'eager') {
            void this.pump();
        } else {
            this.observe();
        }
        const wanted = wantedCard(window.location.hash);
        if (wanted !== '' && document.getElementById(wanted) === null) {
            void this.seek(wanted);
        }
    }

    disconnect(): void {
        this.abort.abort();
        this.observer?.disconnect();
        this.observer = null;
        this.folding?.disconnect();
        this.folding = null;
    }

    /** The "Show N more" link: the next batch here; past `max` it opens the cards page as a plain link. */
    load(event: Event): void {
        if (this.loaded() >= this.maxValue) {
            return;
        }
        event.preventDefault();
        void this.batch(false);
    }

    /** The error's "Try again". */
    retry(event?: Event): void {
        event?.preventDefault();
        this.errorTarget.hidden = true;
        if (this.prefetchValue === 'eager') {
            void this.pump();

            return;
        }
        void this.batch(false);
    }

    private columnId(): string {
        return this.element.dataset.columnId ?? '';
    }

    private loaded(): number {
        return this.listTarget.querySelectorAll(CARD).length;
    }

    private complete(): boolean {
        return this.cursorValue === '';
    }

    /** No more automatic batches: the column is complete or has `max` cards. */
    private done(): boolean {
        return this.complete() || this.loaded() >= this.maxValue;
    }

    private board(): Element {
        return this.element.closest(BOARD) ?? document.documentElement;
    }

    private refresh(): void {
        const complete = this.complete();
        this.element.setAttribute(COMPLETE_ATTR, complete ? 'true' : 'false');
        this.moreTarget.hidden = complete;
        if (!complete) {
            this.moreTarget.setAttribute('href', batchUrl(this.urlValue, this.cursorValue, window.location.href));
            if (this.moreLabelValue !== '') {
                this.status(this.moreLabelValue.split('%count%').join(String(Math.max(0, this.totalValue - this.loaded()))));
            }
        }
        if (this.done()) {
            this.observer?.disconnect();
            this.observer = null;
        }
    }

    private status(text: string): void {
        if (this.hasStatusTarget && text !== '') {
            this.statusTarget.textContent = text;
        }
    }

    /** One batch at a time per column: a second call while one loads shares it. */
    private batch(low: boolean): Promise<boolean> {
        if (this.loading === null) {
            this.loading = this.request(low).finally(() => {
                this.loading = null;
            });
        }

        return this.loading;
    }

    private async request(low: boolean): Promise<boolean> {
        if (this.complete()) {
            return false;
        }
        const { signal } = this.abort;
        this.listTarget.setAttribute('aria-busy', 'true');
        this.errorTarget.hidden = true;
        this.status(this.loadingLabelValue);
        let ok = false;
        try {
            const response = await fetch(batchUrl(this.urlValue, this.cursorValue, window.location.href), {
                headers: { [CARDS_HEADER]: '1', Accept: 'text/html' },
                credentials: 'same-origin',
                signal,
                // Modern Web Guidance (deprioritize background fetches): eager prefetching never slows what the person asked for.
                priority: low ? 'low' : 'auto',
            } as RequestInit);
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            this.insert(await response.text());
            this.cursorValue = response.headers.get(NEXT_HEADER) ?? '';
            const total = Number.parseInt(response.headers.get(TOTAL_HEADER) ?? '', 10);
            if (Number.isFinite(total)) {
                this.totalValue = total;
            }
            ok = true;
        } catch {
            if (!signal.aborted) {
                this.errorTarget.hidden = false;
                this.dispatch('failed', { detail: { columnId: this.columnId() } });
            }
        }
        this.listTarget.removeAttribute('aria-busy');
        if (signal.aborted) {
            return false;
        }
        this.refresh();
        this.reobserve();
        if (ok) {
            this.announce();
        }

        return ok;
    }

    /** Appends the fragment's cards, except the ones already in the column. */
    private insert(html: string): void {
        const template = document.createElement('template');
        template.innerHTML = html;
        const present = new Set(Array.from(this.listTarget.querySelectorAll<HTMLElement>(CARD), (card) => card.dataset.taskId ?? ''));
        Array.from(template.content.children).forEach((card) => {
            if (!card.matches(CARD)) {
                return;
            }
            const id = card.getAttribute('data-task-id') ?? '';
            if (id !== '' && present.has(id)) {
                return;
            }
            present.add(id);
            this.listTarget.append(card);
        });
    }

    /** After the cursor and total are known: the public `loaded` event and, once every column is, the board's. */
    private announce(): void {
        this.dispatch('loaded', { detail: { columnId: this.columnId(), loaded: this.loaded(), total: this.totalValue, complete: this.complete() } });
        const board = this.element.closest(BOARD);
        if (board === null || board.hasAttribute('data-nowo-task-board-cards-complete')) {
            return;
        }
        const columns = Array.from(board.querySelectorAll(PROGRESSIVE));
        if (columns.every((column) => column.getAttribute(COMPLETE_ATTR) === 'true')) {
            board.setAttribute('data-nowo-task-board-cards-complete', 'true');
            board.dispatchEvent(new CustomEvent(BOARD_COMPLETE_EVENT, { bubbles: true }));
        }
    }

    private observe(): void {
        if (typeof IntersectionObserver === 'undefined' || this.done()) {
            return;
        }
        const root = scrollsItself(this.listTarget) ? this.listTarget : null;
        this.observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting) && !this.done()) {
                void this.batch(false);
            }
        }, { root, rootMargin: '0px 0px 100% 0px' });
        this.reobserve();
    }

    /** The sentinel again (a new last card; a still visible end fires the next batch). */
    private reobserve(): void {
        if (this.observer === null) {
            return;
        }
        this.observer.disconnect();
        const cards = this.listTarget.querySelectorAll<HTMLElement>(CARD);
        const last = cards.item(cards.length - 1);
        this.observer.observe(this.observer.root !== null && last !== null ? last : this.moreTarget);
    }

    private collapsed(): boolean {
        return this.element.classList.contains('is-collapsed');
    }

    /** Eager: batch after batch through the board's slots; a folded column waits until it is expanded. */
    private async pump(): Promise<void> {
        if (this.pumping) {
            return;
        }
        this.pumping = true;
        const { signal } = this.abort;
        const slots = slotsOf(this.board());
        try {
            while (!this.done() && !signal.aborted) {
                if (this.collapsed()) {
                    this.waitUntilExpanded();

                    return;
                }
                await slots.acquire();
                let ok = false;
                try {
                    ok = !signal.aborted && (await this.batch(true));
                } finally {
                    slots.release();
                }
                if (!ok) {
                    return;
                }
            }
        } finally {
            this.pumping = false;
        }
    }

    private waitUntilExpanded(): void {
        if (this.folding !== null) {
            return;
        }
        this.folding = new MutationObserver(() => {
            if (!this.collapsed()) {
                this.folding?.disconnect();
                this.folding = null;
                void this.pump();
            }
        });
        this.folding.observe(this.element, { attributes: true, attributeFilter: ['class'] });
    }

    /** `#nowo-task-card-<id>` not on the page: batches (through the board's slots) until it is, then into view. */
    private async seek(id: string): Promise<void> {
        const { signal } = this.abort;
        const slots = slotsOf(this.board());
        while (document.getElementById(id) === null && !this.done() && !signal.aborted) {
            await slots.acquire();
            let ok = false;
            try {
                ok = !signal.aborted && document.getElementById(id) === null && (await this.batch(false));
            } finally {
                slots.release();
            }
            if (!ok) {
                break;
            }
        }
        const card = document.getElementById(id);
        if (card !== null && this.listTarget.contains(card)) {
            card.scrollIntoView({ block: 'center' });
        }
    }
}
