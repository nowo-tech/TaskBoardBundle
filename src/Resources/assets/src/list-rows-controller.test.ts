// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { Application } from '@hotwired/stimulus';
import ListRowsController, { ROWS_EVENT, bodyOf, moveRows, yieldToMain } from './list-rows-controller';

/** Since 3.35.0 (board.views.list.progressive): the List's rows past first_batch, drawn in batches. */

const ID = 'nowo-task-board-list-rows';

let app: Application | null = null;

function rows(from: number, to: number): string {
    let html = '';
    for (let i = from; i <= to; i += 1) {
        html += `<tr data-task-id="t${i}"><td>${i}</td></tr>`;
    }

    return html;
}

function group(shown: number, rest: number, offset = 0): string {
    return `<section><div class="body"><div class="wrap"><table><tbody>${rows(offset + 1, offset + shown)}</tbody></table></div>`
        + (rest > 0 ? `<template data-${ID}-target="rest"><table><tbody>${rows(offset + shown + 1, offset + shown + rest)}</tbody></table></template>` : '')
        + '</div></section>';
}

async function flush(times = 8): Promise<void> {
    for (let i = 0; i < times; i += 1) {
        await new Promise((done) => setTimeout(done, 0));
    }
}

async function mount(html: string, batch = 2): Promise<{ list: HTMLElement; events: boolean[] }> {
    document.body.innerHTML = `<div class="nowo-task-list" data-controller="${ID}" data-${ID}-batch-value="${batch}"><form><input name="q"></form>${html}</div>`;
    const list = document.body.firstElementChild as HTMLElement;
    const events: boolean[] = [];
    list.addEventListener(ROWS_EVENT, (event) => events.push((event as CustomEvent<{ complete: boolean }>).detail.complete));
    app = Application.start();
    app.register(ID, ListRowsController);

    return { list, events };
}

function ids(list: HTMLElement): string[] {
    return Array.from(list.querySelectorAll('tbody > tr')).map((row) => row.getAttribute('data-task-id') as string);
}

afterEach(() => {
    app?.stop();
    app = null;
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
});

describe('list rows: helpers', () => {
    it('moves a batch, or every row, and says how many wait', () => {
        document.body.innerHTML = group(1, 3);
        const template = document.querySelector('template') as HTMLTemplateElement;
        const body = bodyOf(template) as Element;
        expect(moveRows(template, body, 2)).toBe(1);
        expect(Array.from(body.children).map((row) => row.getAttribute('data-task-id'))).toEqual(['t1', 't2', 't3']);
        expect(moveRows(template, body, 0)).toBe(0);
        expect(body.children).toHaveLength(4);
    });

    it('finds no table for a template outside a group', () => {
        document.body.innerHTML = `<template data-${ID}-target="rest"></template>`;
        expect(bodyOf(document.querySelector('template') as HTMLTemplateElement)).toBeNull();
        const orphan = document.createElement('template');
        expect(bodyOf(orphan)).toBeNull();
    });

    it('yields with scheduler.yield where there is one, else a task', async () => {
        const yielded = vi.fn(() => Promise.resolve());
        vi.stubGlobal('scheduler', { yield: yielded });
        await yieldToMain();
        expect(yielded).toHaveBeenCalledOnce();
        vi.stubGlobal('scheduler', undefined);
        await expect(yieldToMain()).resolves.toBeUndefined();
    });
});

describe('list rows: the controller', () => {
    it('draws every group in batches and says when it is complete', async () => {
        const { list, events } = await mount(group(1, 3) + group(2, 1, 10) + group(1, 0, 20));
        await flush();
        expect(ids(list)).toEqual(['t1', 't2', 't3', 't4', 't11', 't12', 't13', 't21']);
        expect(list.querySelectorAll('template')).toHaveLength(0);
        expect(events).toEqual([false, true]);
    });

    it('draws everything at once on the first input of the list form', async () => {
        const { list, events } = await mount(group(1, 5), 1);
        (list.querySelector('input') as HTMLInputElement).dispatchEvent(new Event('input', { bubbles: true }));
        expect(ids(list)).toHaveLength(6);
        expect(events.at(-1)).toBe(true);
        // Inputs outside a form or toggle, and later inputs, move nothing.
        list.dispatchEvent(new Event('click', { bubbles: true }));
        (list.querySelector('input') as HTMLInputElement).dispatchEvent(new Event('change', { bubbles: true }));
        await flush();
        expect(ids(list)).toHaveLength(6);
    });

    it('stops between batches when disconnected', async () => {
        const { list } = await mount(group(1, 6), 1);
        list.removeAttribute('data-controller');
        await flush();
        expect(ids(list).length).toBeLessThan(7);
        expect(list.querySelectorAll('template')).toHaveLength(1);
    });

    it('drops a template that has no table', async () => {
        const { list, events } = await mount(`<template data-${ID}-target="rest"><table><tbody>${rows(1, 2)}</tbody></table></template>`);
        await flush();
        expect(list.querySelectorAll('template')).toHaveLength(0);
        expect(events).toEqual([true]);
        (list.querySelector('input') as HTMLInputElement).dispatchEvent(new Event('input', { bubbles: true }));
        expect(events).toEqual([true]);
    });
});
