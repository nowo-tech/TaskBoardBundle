import { Controller } from '@hotwired/stimulus';

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS, `board.views.list.progressive`): the List's rows past `first_batch`, drawn in
 * batches. Each group with more rows has a `<template>` (`rest` target, inert: no layout, no controllers) after its
 * table; this controller moves `batch` rows at a time into the group's `<tbody>`, yielding to the main thread between
 * batches, and dispatches {@link ROWS_EVENT} on the list after each one (the filters, totals, sort and tree fold run
 * again). The first input, change or click in the list's forms or toggles moves every row left at once first, so a
 * filter, a sort or a fold always sees the whole list. Nothing is fetched.
 */
export const ROWS_EVENT = 'nowo-task-board:list-rows';

/** Gives the main thread a turn (scheduler.yield where the browser has it). */
export function yieldToMain(): Promise<void> {
    const scheduler = (globalThis as { scheduler?: { yield?: () => Promise<void> } }).scheduler;
    if (typeof scheduler?.yield === 'function') {
        return scheduler.yield();
    }

    return new Promise((resolve) => setTimeout(resolve, 0));
}

/** Moves at most `count` rows (all with `count` ≤ 0) from `template` into `body`; the rows still waiting. */
export function moveRows(template: HTMLTemplateElement, body: Element, count: number): number {
    const rows = Array.from(template.content.querySelectorAll('tr'));
    const taken = count > 0 ? rows.slice(0, count) : rows;
    const fragment = body.ownerDocument.createDocumentFragment();
    taken.forEach((row) => fragment.appendChild(body.ownerDocument.importNode(row, true)));
    taken.forEach((row) => row.remove());
    body.appendChild(fragment);

    return rows.length - taken.length;
}

/** The `<tbody>` of the table the template belongs to (its group). */
export function bodyOf(template: HTMLTemplateElement): Element | null {
    return template.parentElement?.querySelector('table > tbody') ?? null;
}

export default class ListRowsController extends Controller<HTMLElement> {
    static targets = ['rest'];

    static values = { batch: { type: Number, default: 200 } };

    declare readonly restTargets: HTMLTemplateElement[];

    declare readonly batchValue: number;

    private stopped = false;

    private readonly onInput = (event: Event): void => {
        if (event.target instanceof Element && event.target.closest('form, [data-nowo-task-board-tree-fold-target="toggle"]') !== null) {
            this.flush();
        }
    };

    connect(): void {
        this.stopped = false;
        for (const type of ['input', 'change', 'click']) {
            this.element.addEventListener(type, this.onInput, true);
        }
        void this.drain();
    }

    disconnect(): void {
        this.stopped = true;
        for (const type of ['input', 'change', 'click']) {
            this.element.removeEventListener(type, this.onInput, true);
        }
    }

    /** Moves every row left now (and says so once). */
    flush(): void {
        if (this.step(0)) {
            this.announce(true);
        }
    }

    private async drain(): Promise<void> {
        while (!this.stopped && this.restTargets.length > 0) {
            this.step(this.batchValue);
            this.announce(this.restTargets.length === 0);
            await yieldToMain();
        }
    }

    private announce(complete: boolean): void {
        this.element.dispatchEvent(new CustomEvent(ROWS_EVENT, { bubbles: true, detail: { complete } }));
    }

    /** One batch per group (`count` ≤ 0: all); whether any row moved. */
    private step(count: number): boolean {
        let moved = false;
        for (const template of this.restTargets) {
            const body = bodyOf(template);
            if (body === null) {
                template.remove();
                continue;
            }
            moved = true;
            if (moveRows(template, body, count) === 0) {
                template.remove();
            }
        }

        return moved;
    }
}
