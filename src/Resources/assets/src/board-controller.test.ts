// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { Application } from '@hotwired/stimulus';
import BoardController from './board-controller';

/** Since 3.34.0 (board.cards.progressive): cards a column appends later are draggable; a drop posts placement=end. */

let app: Application | null = null;

function card(id: string): string {
    return `<li draggable="true" data-nowo-task-board-target="task" data-task-id="${id}">${id}</li>`;
}

async function mount(): Promise<HTMLElement> {
    document.body.innerHTML = `<div data-controller="nowo-task-board" data-nowo-task-board-move-csrf-token-value="tok" data-nowo-task-board-move-url-template="/task/__TASK__/move">
        <section data-nowo-task-board-target="column" data-column-id="c1"><ul data-nowo-task-board-target="taskList">${card('1')}</ul></section>
        <section data-nowo-task-board-target="column" data-column-id="c2"><ul data-nowo-task-board-target="taskList">${card('2')}${card('3')}</ul></section>
    </div>`;
    app = Application.start();
    app.register('nowo-task-board', BoardController);
    await new Promise((done) => setTimeout(done, 0));

    return document.body.firstElementChild as HTMLElement;
}

describe('board drag and drop with appended cards', () => {
    beforeEach(() => {
        // jsdom has no DragEvent.
        vi.stubGlobal('DragEvent', class extends Event {});
    });

    afterEach(() => {
        app?.stop();
        app = null;
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('a card inserted after connect drags, and the drop posts placement=end with the position', async () => {
        const fetch = vi.fn(async () => new Response('', { status: 400 }));
        vi.stubGlobal('fetch', fetch);
        const board = await mount();
        board.querySelector('[data-column-id="c1"] ul')?.insertAdjacentHTML('beforeend', card('9'));
        await new Promise((done) => setTimeout(done, 0));
        const inserted = board.querySelector('[data-task-id="9"]') as HTMLElement;

        inserted.dispatchEvent(new Event('dragstart', { bubbles: true }));
        expect(inserted.classList.contains('is-dragging')).toBe(true);
        const target = board.querySelector('[data-column-id="c2"]') as HTMLElement;
        target.dispatchEvent(new Event('drop', { bubbles: true, cancelable: true }));
        await new Promise((done) => setTimeout(done, 0));

        expect(fetch).toHaveBeenCalledTimes(1);
        const [url, init] = fetch.mock.calls[0] as unknown as [string, RequestInit];
        expect(url).toBe('/task/9/move');
        const body = new URLSearchParams(init.body as string);
        expect(body.get('columnId')).toBe('c2');
        expect(body.get('placement')).toBe('end');
        expect(body.get('position')).toBe('2');
        expect(body.get('_token')).toBe('tok');

        inserted.dispatchEvent(new Event('dragend', { bubbles: true }));
        expect(inserted.classList.contains('is-dragging')).toBe(false);
    });

    it('a removed card no longer listens', async () => {
        const board = await mount();
        const first = board.querySelector('[data-task-id="1"]') as HTMLElement;
        first.remove();
        await new Promise((done) => setTimeout(done, 0));
        first.dispatchEvent(new Event('dragstart'));
        expect(first.classList.contains('is-dragging')).toBe(false);
    });
});
