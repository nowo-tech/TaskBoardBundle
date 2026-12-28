// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { Application } from '@hotwired/stimulus';
import ColumnCardsController, { BOARD_COMPLETE_EVENT, MAX_EAGER, RequestSlots, batchUrl, slotsOf, wantedCard } from './column-cards-controller';
import { installSharedMenus } from './task-menu-shared';

/** Since 3.34.0 (board.cards.progressive): the next cards of a column, in batches. */

const ID = 'nowo-task-board-column-cards';

let app: Application | null = null;

type ColumnOptions = {
    id?: string | null;
    cards?: string[];
    cursor?: string;
    total?: number;
    prefetch?: string;
    max?: number;
    labels?: boolean;
    status?: boolean;
    collapsed?: boolean;
    scroll?: boolean;
};

function card(id: string): string {
    return `<li class="card" data-nowo-task-board-target="task" id="nowo-task-card-${id}" data-task-id="${id}">${id}</li>`;
}

function column(options: ColumnOptions = {}): string {
    const id = options.id === undefined ? 'c1' : options.id;
    const labels = options.labels === false ? '' : ` data-${ID}-more-label-value="Show %count% more" data-${ID}-loading-label-value="Loading…"`;
    const status = options.status === false ? '' : `<span data-${ID}-target="status">Show more</span>`;

    return `<section class="nowo-task-column${options.collapsed ? ' is-collapsed' : ''}" data-nowo-task-board-target="column"${id !== null ? ` data-column-id="${id}"` : ''}
        data-controller="${ID}" data-${ID}-url-value="/board/b/column/${id ?? 'x'}/cards"
        data-${ID}-cursor-value="${options.cursor ?? 'k1'}" data-${ID}-total-value="${options.total ?? 6}"
        data-${ID}-prefetch-value="${options.prefetch ?? 'eager'}"${options.max !== undefined ? ` data-${ID}-max-value="${options.max}"` : ''}${labels}
        data-nowo-task-board-column-complete="false">
        <ul data-nowo-task-board-target="taskList" data-${ID}-target="list"${options.scroll ? ' style="overflow-y: auto"' : ''}>${(options.cards ?? ['1', '2']).map(card).join('')}</ul>
        <a href="/board/b/column/${id ?? 'x'}/cards?after=k1" data-${ID}-target="more" data-action="${ID}#load">${status}</a>
        <p hidden data-${ID}-target="error">Failed <button type="button" data-action="${ID}#retry">Try again</button></p>
    </section>`;
}

async function flush(times = 6): Promise<void> {
    for (let i = 0; i < times; i += 1) {
        await new Promise((done) => setTimeout(done, 0));
    }
}

async function mount(html: string, board = true): Promise<HTMLElement> {
    document.body.innerHTML = board ? `<div class="nowo-task-board" data-controller="nowo-task-board" data-board-id="b">${html}</div>` : html;
    app = Application.start();
    app.register(ID, ColumnCardsController);
    await flush(1);

    return document.body.firstElementChild as HTMLElement;
}

function answer(ids: string[], next: string, total: string | null = '6', status = 200): Response {
    const headers: Record<string, string> = { 'X-Nowo-Task-Board-Next': next };
    if (total !== null) {
        headers['X-Nowo-Task-Board-Total'] = total;
    }

    return new Response(`${ids.map(card).join('\n')}\n<p>not a card</p>`, { status, headers });
}

/** A fetch whose answers are given by the test, in order, per call. */
function deferredFetch(): { fetch: ReturnType<typeof vi.fn>; resolve: (i: number, response: Response) => void; calls: () => number } {
    const pending: { resolve: (response: Response) => void; reject: (reason: unknown) => void }[] = [];
    const fetch = vi.fn((_url: string, init: RequestInit) => new Promise<Response>((resolve, reject) => {
        pending.push({ resolve, reject });
        init.signal?.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
    }));
    vi.stubGlobal('fetch', fetch);

    return { fetch, resolve: (i, response) => pending[i].resolve(response), calls: () => fetch.mock.calls.length };
}

class FakeObserver {
    static instances: FakeObserver[] = [];

    readonly observed: Element[] = [];

    readonly root: Element | null;

    readonly rootMargin: string;

    constructor(private readonly callback: IntersectionObserverCallback, options: IntersectionObserverInit = {}) {
        this.root = (options.root as Element | null | undefined) ?? null;
        this.rootMargin = options.rootMargin ?? '';
        FakeObserver.instances.push(this);
    }

    observe(target: Element): void {
        this.observed.push(target);
    }

    disconnect(): void {
        this.observed.length = 0;
    }

    fire(intersecting: boolean): void {
        this.callback(this.observed.map((target) => ({ target, isIntersecting: intersecting }) as IntersectionObserverEntry), this as unknown as IntersectionObserver);
    }
}

function ids(section: Element): string[] {
    return [...section.querySelectorAll('[data-task-id]')].map((el) => el.getAttribute('data-task-id') as string);
}

describe('column cards (3.34.0)', () => {
    beforeEach(() => {
        FakeObserver.instances = [];
        vi.stubGlobal('IntersectionObserver', FakeObserver);
        window.history.replaceState(null, '', '/board/b');
        Element.prototype.scrollIntoView = vi.fn();
    });

    afterEach(() => {
        app?.stop();
        app = null;
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    it('eager: loads batch after batch, skips cards already there, then marks the column and the board complete', async () => {
        window.history.replaceState(null, '', '/board/b?sort=priority');
        const { fetch, resolve } = deferredFetch();
        const board = await mount(column());
        const section = board.querySelector('section') as HTMLElement;
        const list = section.querySelector('ul') as HTMLElement;
        const loaded = vi.fn();
        const boardComplete = vi.fn();
        section.addEventListener(`${ID}:loaded`, (event) => loaded((event as CustomEvent).detail));
        board.addEventListener(BOARD_COMPLETE_EVENT, boardComplete);
        await flush();

        expect(fetch).toHaveBeenCalledTimes(1);
        const [url, init] = fetch.mock.calls[0] as [string, RequestInit & { priority: string }];
        expect(url).toBe('/board/b/column/c1/cards?after=k1&sort=priority');
        expect(init.headers).toEqual({ 'X-Nowo-Task-Board-Cards': '1', Accept: 'text/html' });
        expect(init.priority).toBe('low');
        expect(list.getAttribute('aria-busy')).toBe('true');
        expect(section.querySelector('[data-nowo-task-board-column-cards-target="status"]')?.textContent).toBe('Loading…');

        // Card 2 was moved here meanwhile: it is not added twice.
        resolve(0, answer(['2', '3'], 'k2'));
        await flush();
        expect(ids(section)).toEqual(['1', '2', '3']);
        expect(loaded).toHaveBeenLastCalledWith({ columnId: 'c1', loaded: 3, total: 6, complete: false });
        expect(section.getAttribute(`data-${ID}-cursor-value`)).toBe('k2');
        expect(fetch.mock.calls[1][0]).toBe('/board/b/column/c1/cards?after=k2&sort=priority');

        resolve(1, answer(['4', '5', '6'], '', '6'));
        await flush();
        expect(ids(section)).toEqual(['1', '2', '3', '4', '5', '6']);
        expect(list.hasAttribute('aria-busy')).toBe(false);
        expect(section.getAttribute('data-nowo-task-board-column-complete')).toBe('true');
        expect((section.querySelector('a') as HTMLElement).hidden).toBe(true);
        expect(loaded).toHaveBeenLastCalledWith({ columnId: 'c1', loaded: 6, total: 6, complete: true });
        expect(boardComplete).toHaveBeenCalledTimes(1);
        expect(board.getAttribute('data-nowo-task-board-cards-complete')).toBe('true');
        expect(fetch).toHaveBeenCalledTimes(2);
    });

    it('eager: at most two requests at a time across the board; a folded column waits until it is expanded', async () => {
        const { fetch, resolve, calls } = deferredFetch();
        const board = await mount(column({ id: 'a' }) + column({ id: 'b' }) + column({ id: 'c' }) + column({ id: 'd', collapsed: true }));
        await flush();
        expect(MAX_EAGER).toBe(2);
        expect(calls()).toBe(2);
        expect(fetch.mock.calls.map((call) => call[0])).toEqual(['/board/b/column/a/cards?after=k1', '/board/b/column/b/cards?after=k1']);

        resolve(0, answer(['3'], ''));
        await flush();
        expect(calls()).toBe(3);
        expect(fetch.mock.calls[2][0]).toBe('/board/b/column/c/cards?after=k1');
        resolve(1, answer(['3'], ''));
        resolve(2, answer(['3'], ''));
        await flush();
        expect(calls()).toBe(3);

        const folded = board.querySelector('[data-column-id="d"]') as HTMLElement;
        folded.classList.add('other');
        await flush();
        expect(calls()).toBe(3);
        folded.classList.remove('is-collapsed');
        await flush();
        expect(calls()).toBe(4);
        expect(fetch.mock.calls[3][0]).toBe('/board/b/column/d/cards?after=k1');
        resolve(3, answer(['3'], ''));
        await flush();
        expect(board.getAttribute('data-nowo-task-board-cards-complete')).toBe('true');
    });

    it('eager: stops after max cards; past it the link is a plain link', async () => {
        const { fetch, resolve } = deferredFetch();
        const board = await mount(column({ max: 3, total: 10 }));
        await flush();
        resolve(0, answer(['3'], 'k2', '10'));
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
        const more = board.querySelector('a') as HTMLAnchorElement;
        expect(more.hidden).toBe(false);
        expect(more.getAttribute('href')).toBe('/board/b/column/c1/cards?after=k2');
        expect(more.textContent).toBe('Show 7 more');
        const click = new MouseEvent('click', { bubbles: true, cancelable: true });
        let prevented: boolean | null = null;
        document.addEventListener('click', (event) => {
            prevented = event.defaultPrevented;
            event.preventDefault();
        }, { once: true });
        more.dispatchEvent(click);
        expect(prevented).toBe(false);
        expect(fetch).toHaveBeenCalledTimes(1);
    });

    it('visible: the viewport is the root and the link the sentinel; a batch observes again', async () => {
        const { fetch, resolve } = deferredFetch();
        const board = await mount(column({ prefetch: 'visible' }));
        const observer = FakeObserver.instances[0];
        expect(observer.root).toBeNull();
        expect(observer.rootMargin).toBe('0px 0px 100% 0px');
        expect(observer.observed).toEqual([board.querySelector('a')]);
        observer.fire(false);
        expect(fetch).not.toHaveBeenCalled();

        observer.fire(true);
        observer.fire(true);
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
        expect((fetch.mock.calls[0][1] as { priority: string }).priority).toBe('auto');
        resolve(0, answer(['3'], 'k2'));
        await flush();
        expect(observer.observed).toEqual([board.querySelector('a')]);
        observer.fire(true);
        await flush();
        resolve(1, answer(['4'], ''));
        await flush();
        expect(ids(board)).toEqual(['1', '2', '3', '4']);
        expect(observer.observed).toEqual([]);
    });

    it('visible: a list that scrolls itself (board.fit_viewport) is the root and its last card the sentinel', async () => {
        deferredFetch();
        const board = await mount(column({ prefetch: 'visible', scroll: true }));
        const observer = FakeObserver.instances[0];
        expect(observer.root).toBe(board.querySelector('ul'));
        expect(observer.observed).toEqual([board.querySelector('[data-task-id="2"]')]);
    });

    it('visible: without IntersectionObserver the link stays; a click loads the batch', async () => {
        vi.stubGlobal('IntersectionObserver', undefined);
        const { fetch, resolve } = deferredFetch();
        const board = await mount(column({ prefetch: 'visible' }));
        await flush();
        expect(fetch).not.toHaveBeenCalled();
        const more = board.querySelector('a') as HTMLAnchorElement;
        const click = new MouseEvent('click', { bubbles: true, cancelable: true });
        more.dispatchEvent(click);
        more.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        expect(click.defaultPrevented).toBe(true);
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
        resolve(0, answer(['3'], '', null));
        await flush();
        expect(ids(board)).toEqual(['1', '2', '3']);
        expect(board.querySelector('section')?.getAttribute(`data-${ID}-total-value`)).toBe('6');
    });

    it('a failed batch shows the error and Try again loads it again (visible and eager)', async () => {
        const failed = vi.fn();
        const fetch = vi.fn()
            .mockResolvedValueOnce(new Response('', { status: 500 }))
            .mockResolvedValueOnce(answer(['3'], ''))
            .mockRejectedValueOnce(new TypeError('offline'))
            .mockResolvedValueOnce(answer(['3'], ''));
        vi.stubGlobal('fetch', fetch);
        let board = await mount(column({ prefetch: 'visible' }));
        board.addEventListener(`${ID}:failed`, (event) => failed((event as CustomEvent).detail));
        FakeObserver.instances[0].fire(true);
        await flush();
        const error = board.querySelector('p') as HTMLElement;
        expect(error.hidden).toBe(false);
        expect(failed).toHaveBeenCalledWith({ columnId: 'c1' });
        expect(board.querySelector('[data-nowo-task-board-column-cards-target="status"]')?.textContent).toBe('Show 4 more');
        (error.querySelector('button') as HTMLButtonElement).click();
        expect(error.hidden).toBe(true);
        await flush();
        expect(ids(board)).toEqual(['1', '2', '3']);

        app?.stop();
        board = await mount(column());
        await flush();
        const eagerError = board.querySelector('p') as HTMLElement;
        expect(eagerError.hidden).toBe(false);
        (eagerError.querySelector('button') as HTMLButtonElement).click();
        await flush();
        expect(eagerError.hidden).toBe(true);
        expect(ids(board)).toEqual(['1', '2', '3']);
        expect(fetch).toHaveBeenCalledTimes(4);
    });

    it('disconnect aborts the batch in flight; nothing is shown afterwards', async () => {
        const { fetch } = deferredFetch();
        const board = await mount(column());
        await flush();
        const signal = (fetch.mock.calls[0][1] as RequestInit).signal as AbortSignal;
        const section = board.querySelector('section') as HTMLElement;
        const list = section.querySelector('ul') as HTMLElement;
        section.remove();
        await flush();
        expect(signal.aborted).toBe(true);
        expect((section.querySelector('p') as HTMLElement).hidden).toBe(true);
        expect(list.getAttribute('aria-busy')).toBeNull();
        expect(slotsOf(board).active).toBe(0);
    });

    it('#nowo-task-card-<id> not on the page: batches until it is, then it is scrolled into view', async () => {
        window.history.replaceState(null, '', '/board/b#nowo-task-card-9');
        let other = 20;
        const fetch = vi.fn(async (url: string) => {
            if (url.includes('/c1/')) {
                return url.endsWith('after=k1') ? answer(['3'], 'k2') : answer(['9'], 'k3');
            }
            other += 1;

            return answer([String(other)], `k${other}`);
        });
        vi.stubGlobal('fetch', fetch);
        const board = await mount(column({ prefetch: 'visible' }) + column({ id: 'c2', prefetch: 'visible' }));
        await flush(12);
        const wanted = board.querySelector('#nowo-task-card-9') as HTMLElement;
        expect(board.querySelector('[data-column-id="c1"]')?.contains(wanted)).toBe(true);
        expect(wanted.scrollIntoView).toHaveBeenCalledWith({ block: 'center' });
        expect(Element.prototype.scrollIntoView).toHaveBeenCalledTimes(1);
        // c2 stops as soon as the card is on the page.
        expect(fetch.mock.calls.filter((call) => call[0].includes('/c1/'))).toHaveLength(2);
        expect(fetch.mock.calls.length).toBeLessThanOrEqual(4);
    });

    it('#nowo-task-card-<id> already on the page, or of no column: no batch for it', async () => {
        window.history.replaceState(null, '', '/board/b#nowo-task-card-1');
        const fetch = vi.fn(async () => answer([], ''));
        vi.stubGlobal('fetch', fetch);
        await mount(column({ prefetch: 'visible' }));
        await flush();
        expect(fetch).not.toHaveBeenCalled();

        app?.stop();
        window.history.replaceState(null, '', '/board/b#nowo-task-card-404');
        await mount(column({ prefetch: 'visible', max: 3 }));
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
        expect(Element.prototype.scrollIntoView).not.toHaveBeenCalled();
    });

    it('a complete column, no labels, no status, no column id and no board', async () => {
        const fetch = vi.fn(async () => answer(['3'], ''));
        vi.stubGlobal('fetch', fetch);
        const done = await mount(column({ cursor: '', prefetch: 'visible' }));
        expect((done.querySelector('a') as HTMLElement).hidden).toBe(true);
        expect(done.querySelector('section')?.getAttribute('data-nowo-task-board-column-complete')).toBe('true');
        expect(FakeObserver.instances).toHaveLength(0);
        (done.querySelector('a') as HTMLElement).click();
        await flush();
        expect(fetch).not.toHaveBeenCalled();

        app?.stop();
        const loaded = vi.fn();
        const listen = (event: Event): void => loaded((event as CustomEvent).detail);
        document.addEventListener(`${ID}:loaded`, listen);
        await mount(column({ id: null, labels: false, status: false }), false);
        await flush();
        document.removeEventListener(`${ID}:loaded`, listen);
        expect(loaded).toHaveBeenCalledWith({ columnId: '', loaded: 3, total: 6, complete: true });
        expect(slotsOf(document.documentElement).active).toBe(0);
    });

    it('a second start while a column pumps or waits is ignored; a failed search stops', async () => {
        const { fetch, resolve } = deferredFetch();
        const board = await mount(column() + column({ id: 'c2', collapsed: true }));
        await flush();
        const retry = (id: string): void => (board.querySelector(`[data-column-id="${id}"] p button`) as HTMLButtonElement).click();
        retry('c1');
        retry('c2');
        retry('c2');
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
        resolve(0, answer(['3'], ''));
        await flush();

        app?.stop();
        window.history.replaceState(null, '', '/board/b#nowo-task-card-9');
        vi.stubGlobal('fetch', vi.fn(async () => new Response('', { status: 500 })));
        const searching = await mount(column({ prefetch: 'visible' }));
        await flush();
        expect((searching.querySelector('p') as HTMLElement).hidden).toBe(false);
        expect(Element.prototype.scrollIntoView).not.toHaveBeenCalled();
    });

    it('a card without data-task-id is kept; an answer without the next header completes the column', async () => {
        vi.stubGlobal('fetch', vi.fn(async () => new Response('<li data-nowo-task-board-target="task">host</li>')));
        const board = await mount(column().replace('</ul>', '<li data-nowo-task-board-target="task">own</li></ul>'));
        await flush();
        expect(board.querySelectorAll('li')).toHaveLength(4);
        expect(board.querySelector('section')?.getAttribute('data-nowo-task-board-column-complete')).toBe('true');
    });

    it('cards inserted later get the shared menu and its context menu (document delegation)', async () => {
        const fetch = vi.fn().mockResolvedValue(new Response(`<li data-nowo-task-board-target="task" data-task-id="7" data-nowo-ui-context-menu-scope tabindex="0"><details class="nowo-task-menu"><summary>⋮</summary><ul><li hidden data-nowo-task-menu-shared="7" data-column="c1"></li></ul></details></li>`, { headers: { 'X-Nowo-Task-Board-Next': '' } }));
        vi.stubGlobal('fetch', fetch);
        installSharedMenus(document);
        const board = await mount(column());
        document.body.insertAdjacentHTML('afterbegin', '<template id="nowo-task-menu-shared"><li><button value="__TASK__|status:c2">Doing</button></li></template>');
        await flush();
        const inserted = board.querySelector('[data-task-id="7"]') as HTMLElement;
        expect(inserted).not.toBeNull();
        inserted.dispatchEvent(new Event('contextmenu', { bubbles: true }));
        expect(inserted.querySelector('button')?.getAttribute('value')).toBe('7|status:c2');
    });
});

describe('column cards helpers', () => {
    it('slots let two run and the others wait in order', async () => {
        const slots = new RequestSlots();
        const order: string[] = [];
        await slots.acquire();
        await slots.acquire();
        const third = slots.acquire().then(() => order.push('third'));
        const fourth = slots.acquire().then(() => order.push('fourth'));
        expect(slots.active).toBe(2);
        slots.release();
        await third;
        slots.release();
        await fourth;
        expect(order).toEqual(['third', 'fourth']);
        slots.release();
        slots.release();
        slots.release();
        expect(slots.active).toBe(0);
        const board = document.createElement('div');
        expect(slotsOf(board)).toBe(slotsOf(board));
    });

    it('reads the card of the hash and builds the batch URL', () => {
        expect(wantedCard('#nowo-task-card-ab-12')).toBe('nowo-task-card-ab-12');
        expect(wantedCard('#nowo-task-card-')).toBe('');
        expect(wantedCard('#other')).toBe('');
        expect(batchUrl('/c?sort=votes', 'k', 'https://x.test/b?sort=priority')).toBe('/c?sort=votes&after=k');
        expect(batchUrl('/c', 'k', 'https://x.test/b?sort=')).toBe('/c?after=k');
    });
});
