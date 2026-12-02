import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    BoardPan,
    ColumnResize,
    FitViewport,
    INTERACTIVE_SELECTOR,
    MAX_COLUMN_WIDTH,
    MIN_COLUMN_WIDTH,
    PAN_THRESHOLD,
    RESIZE_STEP,
    USER_WIDTH_VAR,
    WIDTH_EVENT,
    clampWidth,
    isPanTarget,
    measureRoom,
    readStoredWidth,
    scrollContainer,
    writeStoredWidth,
} from './board-layout';

function html(): string {
    return `<main tabindex="-1" id="main"><div class="scroller" id="scroller"><div class="nowo-task-board is-pannable" id="board" tabindex="0" role="region" data-board-id="b1" data-controller="nowo-task-board">
        <section data-nowo-task-board-target="column" data-column-id="c1">
            <div class="nowo-task-board__column-header" draggable="true" id="header"><a href="#x" id="link">x</a><button id="btn">b</button><span id="plain">p</span>
                <span class="nowo-task-board__column-resize" role="separator" tabindex="0" id="h1" hidden data-nowo-task-board-target="resizeHandle"></span></div>
            <ul><li class="nowo-task-board__task" id="card" data-nowo-task-board-target="task"><span id="in-card">t</span></li></ul>
            <div id="empty">empty</div>
        </section>
        <section data-nowo-task-board-target="column" data-column-id="c2"><div class="nowo-task-board__column-header"><span class="nowo-task-board__column-resize" role="separator" tabindex="0" id="h2" hidden data-nowo-task-board-target="resizeHandle"></span></div></section>
    </div></div></main>`;
}

function ptr(type: string, init: PointerEventInit & { clientX?: number } = {}): PointerEvent {
    return new PointerEvent(type, { bubbles: true, cancelable: true, button: 0, buttons: type === 'pointermove' ? 1 : 0, pointerType: 'mouse', pointerId: 1, ...init });
}

function size(el: HTMLElement, props: Record<string, number>): void {
    for (const [name, value] of Object.entries(props)) {
        Object.defineProperty(el, name, { configurable: true, value });
    }
}

describe('isPanTarget (3.14.0, TB-PAN)', () => {
    beforeEach(() => {
        document.body.innerHTML = html();
    });

    it('accepts the background and plain elements, and the board itself', () => {
        const board = document.getElementById('board')!;
        expect(isPanTarget(board, board)).toBe(true);
        expect(isPanTarget(document.getElementById('empty'), board)).toBe(true);
        expect(isPanTarget(document.querySelector('section'), board)).toBe(true);
    });

    it('refuses cards, draggable elements and interactive elements inside the board', () => {
        const board = document.getElementById('board')!;
        for (const id of ['card', 'in-card', 'header', 'plain', 'link', 'btn', 'h1']) {
            expect(isPanTarget(document.getElementById(id), board), id).toBe(false);
        }
    });

    it('does not count the focusable <main> or other elements outside the board', () => {
        const board = document.getElementById('board')!;
        expect(isPanTarget(document.getElementById('main'), board)).toBe(false);
        expect(isPanTarget(document.getElementById('scroller'), board)).toBe(false);
        expect(isPanTarget(null, board)).toBe(false);
        expect(isPanTarget(document, board)).toBe(false);
        // A tabindex on an ancestor outside the board is not an interactive element of the board.
        const empty = document.getElementById('empty')!;
        expect(empty.closest(INTERACTIVE_SELECTOR)).toBe(board);
        expect(isPanTarget(empty, board)).toBe(true);
        // Without a tabindex on the board the nearest match is the page's focusable <main>: still not a blocker.
        board.removeAttribute('tabindex');
        expect(empty.closest(INTERACTIVE_SELECTOR)).toBe(document.getElementById('main'));
        expect(isPanTarget(empty, board)).toBe(true);
    });
});

describe('BoardPan (3.14.0, TB-PAN)', () => {
    let board: HTMLElement;
    let pan: BoardPan;

    beforeEach(() => {
        vi.useFakeTimers();
        document.body.innerHTML = html();
        board = document.getElementById('board')!;
        size(board, { scrollWidth: 2000, clientWidth: 500 });
        board.scrollLeft = 100;
        board.setPointerCapture = vi.fn();
        board.releasePointerCapture = vi.fn();
        board.hasPointerCapture = vi.fn(() => true);
        pan = new BoardPan(board);
        pan.attach();
    });

    afterEach(() => {
        pan.detach();
        vi.useRealTimers();
    });

    it('pans only after the threshold, captures the pointer and sets the class', () => {
        const target = document.getElementById('empty')!;
        target.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        target.dispatchEvent(ptr('pointermove', { clientX: 300 - (PAN_THRESHOLD - 1) }));
        expect(board.classList.contains('is-panning')).toBe(false);
        expect(board.scrollLeft).toBe(100);

        target.dispatchEvent(ptr('pointermove', { clientX: 300 - PAN_THRESHOLD }));
        expect(board.classList.contains('is-panning')).toBe(true);
        expect(board.setPointerCapture).toHaveBeenCalledWith(1);
        expect(board.scrollLeft).toBe(100 + PAN_THRESHOLD);

        target.dispatchEvent(ptr('pointermove', { clientX: 200 }));
        expect(board.scrollLeft).toBe(200);

        target.dispatchEvent(ptr('pointerup', { clientX: 200 }));
        expect(board.classList.contains('is-panning')).toBe(false);
        expect(board.releasePointerCapture).toHaveBeenCalledWith(1);
    });

    it('swallows the click that ends a pan, once', () => {
        const target = document.getElementById('empty')!;
        const seen = vi.fn();
        document.addEventListener('click', seen);
        target.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        target.dispatchEvent(ptr('pointermove', { clientX: 200 }));
        target.dispatchEvent(ptr('pointerup', { clientX: 200 }));
        target.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        expect(seen).not.toHaveBeenCalled();

        target.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        expect(seen).toHaveBeenCalledTimes(1);
        document.removeEventListener('click', seen);
    });

    it('drops the swallow flag when no click follows', () => {
        const target = document.getElementById('empty')!;
        const seen = vi.fn();
        document.addEventListener('click', seen);
        target.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        target.dispatchEvent(ptr('pointermove', { clientX: 200 }));
        target.dispatchEvent(ptr('pointerup', { clientX: 200 }));
        vi.runAllTimers();
        target.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        expect(seen).toHaveBeenCalledTimes(1);
        document.removeEventListener('click', seen);
    });

    it('does not swallow the click of a press that never became a pan', () => {
        const target = document.getElementById('empty')!;
        const seen = vi.fn();
        document.addEventListener('click', seen);
        target.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        target.dispatchEvent(ptr('pointerup', { clientX: 301 }));
        target.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        expect(seen).toHaveBeenCalledTimes(1);
        document.removeEventListener('click', seen);
    });

    it('ignores touch, other buttons, interactive targets and a board that does not overflow', () => {
        const target = document.getElementById('empty')!;
        target.dispatchEvent(ptr('pointerdown', { clientX: 300, pointerType: 'touch' }));
        target.dispatchEvent(ptr('pointermove', { clientX: 100, pointerType: 'touch' }));
        expect(board.scrollLeft).toBe(100);

        target.dispatchEvent(ptr('pointerdown', { clientX: 300, button: 2 }));
        target.dispatchEvent(ptr('pointermove', { clientX: 100 }));
        expect(board.scrollLeft).toBe(100);

        document.getElementById('btn')!.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        document.getElementById('btn')!.dispatchEvent(ptr('pointermove', { clientX: 100 }));
        expect(board.scrollLeft).toBe(100);

        size(board, { scrollWidth: 500, clientWidth: 500 });
        target.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        target.dispatchEvent(ptr('pointermove', { clientX: 100 }));
        expect(board.scrollLeft).toBe(100);
        expect(board.classList.contains('is-panning')).toBe(false);
    });

    it('works with a pen and ignores moves and ends of another pointer or without a press', () => {
        const target = document.getElementById('empty')!;
        target.dispatchEvent(ptr('pointermove', { clientX: 100 }));
        target.dispatchEvent(ptr('pointerup', { clientX: 100 }));
        expect(board.scrollLeft).toBe(100);

        target.dispatchEvent(ptr('pointerdown', { clientX: 300, pointerType: 'pen' }));
        target.dispatchEvent(ptr('pointermove', { clientX: 100, pointerId: 9 }));
        expect(board.scrollLeft).toBe(100);
        target.dispatchEvent(ptr('pointerup', { clientX: 100, pointerId: 9 }));
        target.dispatchEvent(ptr('pointermove', { clientX: 250 }));
        expect(board.classList.contains('is-panning')).toBe(true);
    });

    it('survives a capture the browser refuses and one it already released', () => {
        board.setPointerCapture = vi.fn(() => {
            throw new Error('gone');
        });
        board.hasPointerCapture = vi.fn(() => {
            throw new Error('gone');
        });
        const target = document.getElementById('empty')!;
        target.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        target.dispatchEvent(ptr('pointermove', { clientX: 200 }));
        expect(board.scrollLeft).toBe(200);
        target.dispatchEvent(ptr('pointerup', { clientX: 200 }));
        expect(board.classList.contains('is-panning')).toBe(false);

        board.hasPointerCapture = vi.fn(() => false);
        target.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        target.dispatchEvent(ptr('pointermove', { clientX: 200 }));
        target.dispatchEvent(ptr('pointercancel', { clientX: 200 }));
        expect(board.releasePointerCapture).not.toHaveBeenCalled();
    });

    it('stops listening once detached', () => {
        pan.detach();
        const target = document.getElementById('empty')!;
        target.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        target.dispatchEvent(ptr('pointermove', { clientX: 100 }));
        expect(board.scrollLeft).toBe(100);
    });
});

describe('fit viewport (3.14.0, TB-FIT)', () => {
    let board: HTMLElement;

    beforeEach(() => {
        document.body.innerHTML = html();
        board = document.getElementById('board')!;
    });

    it('finds the nearest scrolling ancestor, or none', () => {
        expect(scrollContainer(board)).toBeNull();
        const scroller = document.getElementById('scroller')!;
        scroller.style.overflowY = 'auto';
        expect(scrollContainer(board)).toBe(scroller);
        scroller.style.overflowY = 'scroll';
        expect(scrollContainer(board)).toBe(scroller);
        scroller.style.overflowY = 'visible';
        expect(scrollContainer(board)).toBeNull();
    });

    it('measures the room in the document, in document coordinates: scrolling does not change it', () => {
        board.getBoundingClientRect = () => ({ top: 400, bottom: 900, left: 0, right: 0, width: 0, height: 500, x: 0, y: 400, toJSON: () => '' });
        size(document.documentElement, { scrollHeight: 1100, clientHeight: 800 });
        Object.defineProperty(window, 'scrollY', { configurable: true, value: 0 });
        // 200 px follow the board (1100 - 900): 800 - 400 - 200.
        expect(measureRoom(board, null)).toBe(200);

        // The page scrolled by 100: the board is 100 px higher in the viewport, the room is the same.
        board.getBoundingClientRect = () => ({ top: 300, bottom: 800, left: 0, right: 0, width: 0, height: 500, x: 0, y: 300, toJSON: () => '' });
        Object.defineProperty(window, 'scrollY', { configurable: true, value: 100 });
        expect(measureRoom(board, null)).toBe(200);

        Object.defineProperty(window, 'scrollY', { configurable: true, value: 0 });
        board.getBoundingClientRect = () => ({ top: 400, bottom: 900, left: 0, right: 0, width: 0, height: 500, x: 0, y: 400, toJSON: () => '' });
        size(document.documentElement, { scrollHeight: 900, clientHeight: 800 });
        expect(measureRoom(board, null)).toBe(400);

        // Content shorter than the board's bottom (negative following) counts as nothing following; never negative.
        size(document.documentElement, { scrollHeight: 100, clientHeight: 300 });
        expect(measureRoom(board, null)).toBe(0);
    });

    it('measures the room in a scroll container, whatever its scroll offset', () => {
        const scroller = document.getElementById('scroller')!;
        scroller.getBoundingClientRect = () => ({ top: 100, bottom: 700, left: 0, right: 0, width: 0, height: 600, x: 0, y: 100, toJSON: () => '' });
        size(scroller, { scrollHeight: 900, scrollTop: 50, clientHeight: 600 });
        board.getBoundingClientRect = () => ({ top: 150, bottom: 600, left: 0, right: 0, width: 0, height: 450, x: 0, y: 150, toJSON: () => '' });
        // Board top in the content: 150 - 100 + 50 = 100; bottom 550; following 900 - 550 = 350; room 600 - 100 - 350 = 150.
        expect(measureRoom(board, scroller)).toBe(150);

        // Scrolled by 20 more: the board is 20 px higher in the viewport, the room is the same.
        size(scroller, { scrollTop: 70 });
        board.getBoundingClientRect = () => ({ top: 130, bottom: 580, left: 0, right: 0, width: 0, height: 450, x: 0, y: 130, toJSON: () => '' });
        expect(measureRoom(board, scroller)).toBe(150);
    });

    it('sets the height variable, follows resizes and the observer, and cleans up', () => {
        const frames: FrameRequestCallback[] = [];
        vi.spyOn(window, 'requestAnimationFrame').mockImplementation((callback) => frames.push(callback));
        const cancel = vi.spyOn(window, 'cancelAnimationFrame').mockImplementation(() => undefined);
        let notify: () => void = () => undefined;
        const observed: Element[] = [];
        let disconnected = false;
        vi.stubGlobal(
            'ResizeObserver',
            class {
                constructor(callback: () => void) {
                    notify = callback;
                }

                observe(element: Element): void {
                    observed.push(element);
                }

                disconnect(): void {
                    disconnected = true;
                }
            },
        );
        let room = 300;
        board.getBoundingClientRect = () => ({ top: 0, bottom: 0, left: 0, right: 0, width: 0, height: 0, x: 0, y: 0, toJSON: () => '' });
        Object.defineProperty(window, 'scrollY', { configurable: true, value: 0 });
        size(document.documentElement, { scrollHeight: 0 });
        Object.defineProperty(document.documentElement, 'clientHeight', { configurable: true, get: () => room });

        const fit = new FitViewport(board);
        fit.attach();
        expect(board.style.getPropertyValue('--nowo-task-board-height')).toBe('300px');
        expect(observed.length).toBeGreaterThan(1);

        room = 420;
        window.dispatchEvent(new Event('resize'));
        window.dispatchEvent(new Event('resize'));
        expect(frames).toHaveLength(1);
        frames.shift()!(0);
        expect(board.style.getPropertyValue('--nowo-task-board-height')).toBe('420px');

        notify();
        frames.shift()!(0);
        const before = board.style.getPropertyValue('--nowo-task-board-height');
        fit.update();
        expect(board.style.getPropertyValue('--nowo-task-board-height')).toBe(before);

        window.dispatchEvent(new Event('resize'));
        fit.detach();
        expect(cancel).toHaveBeenCalled();
        expect(disconnected).toBe(true);
        expect(board.style.getPropertyValue('--nowo-task-board-height')).toBe('');
        fit.detach();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('works without ResizeObserver, observing a scroll container when there is one', () => {
        vi.stubGlobal('ResizeObserver', undefined);
        const fit = new FitViewport(board);
        fit.attach();
        expect(board.style.getPropertyValue('--nowo-task-board-height')).toMatch(/px$/);
        fit.detach();
        vi.unstubAllGlobals();

        const observed: Element[] = [];
        vi.stubGlobal(
            'ResizeObserver',
            class {
                observe(element: Element): void {
                    observed.push(element);
                }

                disconnect(): void {}
            },
        );
        const scroller = document.getElementById('scroller')!;
        scroller.style.overflowY = 'auto';
        const inScroller = new FitViewport(board);
        inScroller.attach();
        expect(observed[0]).toBe(scroller);
        inScroller.detach();
        vi.unstubAllGlobals();
    });
});

describe('column width storage (3.14.0, TB-WIDTH)', () => {
    beforeEach(() => window.localStorage.clear());

    it('clamps to the range', () => {
        expect(clampWidth(100)).toBe(MIN_COLUMN_WIDTH);
        expect(clampWidth(900)).toBe(MAX_COLUMN_WIDTH);
        expect(clampWidth(300.4)).toBe(300);
    });

    it('reads and writes a width, forgets it with null, and ignores bad values', () => {
        writeStoredWidth('k', 300, window.localStorage);
        expect(readStoredWidth('k', window.localStorage)).toBe(300);
        writeStoredWidth('k', null, window.localStorage);
        expect(readStoredWidth('k', window.localStorage)).toBeNull();
        window.localStorage.setItem('k', '5000');
        expect(readStoredWidth('k', window.localStorage)).toBeNull();
        window.localStorage.setItem('k', 'abc');
        expect(readStoredWidth('k', window.localStorage)).toBeNull();
        expect(readStoredWidth('k', null)).toBeNull();
        expect(readStoredWidth('k')).toBeNull();
        writeStoredWidth('k', 300, null);
        writeStoredWidth('k', null, null);
    });

    it('swallows storage failures', () => {
        const broken = {
            getItem: () => {
                throw new Error('blocked');
            },
            setItem: () => {
                throw new Error('full');
            },
            removeItem: () => {
                throw new Error('blocked');
            },
        } as unknown as Storage;
        expect(readStoredWidth('k', broken)).toBeNull();
        expect(() => writeStoredWidth('k', 300, broken)).not.toThrow();
        expect(() => writeStoredWidth('k', null, broken)).not.toThrow();
    });
});

describe('ColumnResize (3.14.0, TB-WIDTH)', () => {
    let board: HTMLElement;
    let handles: HTMLElement[];
    let events: { boardId: string; width: number | null }[];

    function make(options: { storageKey?: string; host?: boolean; storage?: Storage | null } = {}): ColumnResize {
        const resize = new ColumnResize(board, handles, { storageKey: options.storageKey ?? 'w:b1:u', host: options.host ?? false, storage: options.storage ?? window.localStorage });
        resize.attach();

        return resize;
    }

    beforeEach(() => {
        window.localStorage.clear();
        document.body.innerHTML = html();
        board = document.getElementById('board')!;
        handles = [document.getElementById('h1')!, document.getElementById('h2')!];
        events = [];
        document.addEventListener(WIDTH_EVENT, (event) => events.push((event as CustomEvent).detail));
        document.querySelector<HTMLElement>('section')!.getBoundingClientRect = () => ({ top: 0, bottom: 0, left: 0, right: 0, width: 300, height: 0, x: 0, y: 0, toJSON: () => '' });
    });

    it('shows the handles with aria-valuenow, and measures the column', () => {
        const resize = make();
        expect(handles.every((handle) => !handle.hidden)).toBe(true);
        expect(handles[0]!.getAttribute('aria-valuenow')).toBe('300');
        expect(resize.current()).toBe(300);
        resize.detach();
    });

    it('falls back to the minimum when the browser cannot measure', () => {
        board.innerHTML = '';
        expect(new ColumnResize(board, [], { storageKey: '', host: false }).current()).toBe(MIN_COLUMN_WIDTH);
    });

    it('moves by 16 px with the arrow keys, clamps, saves and fires the event', () => {
        make();
        handles[0]!.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true, cancelable: true }));
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe(`${300 + RESIZE_STEP}px`);
        expect(board.classList.contains('is-sized')).toBe(true);
        expect(handles[1]!.getAttribute('aria-valuenow')).toBe(String(300 + RESIZE_STEP));
        expect(window.localStorage.getItem('w:b1:u')).toBe(String(300 + RESIZE_STEP));
        expect(events.at(-1)).toEqual({ boardId: 'b1', width: 300 + RESIZE_STEP });

        handles[0]!.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true, cancelable: true }));
        handles[0]!.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true, cancelable: true }));
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe(`${300 - RESIZE_STEP}px`);

        for (let i = 0; i < 40; i++) {
            handles[0]!.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true, cancelable: true }));
        }
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe(`${MIN_COLUMN_WIDTH}px`);

        const other = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
        handles[0]!.dispatchEvent(other);
        expect(other.defaultPrevented).toBe(false);
    });

    it('drags the edge, saves on release and ignores other buttons and moves without a press', () => {
        board.setAttribute('dir', 'ltr');
        make();
        handles[0]!.setPointerCapture = vi.fn();
        handles[0]!.dispatchEvent(ptr('pointermove', { clientX: 50 }));
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('');
        handles[0]!.dispatchEvent(ptr('pointerup'));
        expect(events).toHaveLength(0);

        handles[0]!.dispatchEvent(ptr('pointerdown', { clientX: 100, button: 2 }));
        handles[0]!.dispatchEvent(ptr('pointermove', { clientX: 150 }));
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('');

        const down = ptr('pointerdown', { clientX: 100 });
        handles[0]!.dispatchEvent(down);
        expect(down.defaultPrevented).toBe(true);
        expect(handles[0]!.setPointerCapture).toHaveBeenCalledWith(1);
        handles[0]!.dispatchEvent(ptr('pointermove', { clientX: 160 }));
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('360px');
        handles[0]!.dispatchEvent(ptr('pointermove', { clientX: 2000 }));
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe(`${MAX_COLUMN_WIDTH}px`);
        handles[0]!.dispatchEvent(ptr('pointerup'));
        expect(window.localStorage.getItem('w:b1:u')).toBe(String(MAX_COLUMN_WIDTH));
        expect(events.at(-1)).toEqual({ boardId: 'b1', width: MAX_COLUMN_WIDTH });
    });

    it('drags the other way in a right-to-left page, and survives a refused capture', () => {
        const wrapper = document.createElement('div');
        wrapper.setAttribute('dir', 'rtl');
        board.parentElement!.insertBefore(wrapper, board);
        wrapper.appendChild(board);
        make();
        handles[0]!.setPointerCapture = vi.fn(() => {
            throw new Error('gone');
        });
        handles[0]!.dispatchEvent(ptr('pointerdown', { clientX: 100 }));
        handles[0]!.dispatchEvent(ptr('pointermove', { clientX: 140 }));
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('260px');
    });

    it('restores the saved width on attach, and a double click resets to the board setting', () => {
        window.localStorage.setItem('w:b1:u', '350');
        board.setAttribute('data-nowo-task-vars', JSON.stringify({ '--nowo-task-column-width': '19rem' }));
        make();
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('350px');
        expect(handles[0]!.getAttribute('aria-valuenow')).toBe('350');

        const dbl = new MouseEvent('dblclick', { bubbles: true, cancelable: true });
        handles[1]!.dispatchEvent(dbl);
        expect(dbl.defaultPrevented).toBe(true);
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('');
        expect(board.style.getPropertyValue('--nowo-task-column-width')).toBe('19rem');
        expect(board.classList.contains('is-sized')).toBe(false);
        expect(window.localStorage.getItem('w:b1:u')).toBeNull();
        expect(events.at(-1)).toEqual({ boardId: 'b1', width: null });
    });

    it('with a host preference port: no local storage, the event only', () => {
        window.localStorage.setItem('w:b1:u', '350');
        make({ host: true });
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('');
        handles[0]!.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true, cancelable: true }));
        expect(window.localStorage.getItem('w:b1:u')).toBe('350');
        expect(events.at(-1)).toEqual({ boardId: 'b1', width: 316 });
    });

    it('without a key (no signed-in person) nothing is stored; a board id missing reads as empty', () => {
        board.removeAttribute('data-board-id');
        make({ storageKey: '' });
        handles[0]!.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true, cancelable: true }));
        expect(window.localStorage.length).toBe(0);
        expect(events.at(-1)).toEqual({ boardId: '', width: 316 });
    });

    it('uses the browser storage by default and stops listening once detached', () => {
        const resize = new ColumnResize(board, handles, { storageKey: 'w:b1:u', host: false });
        resize.attach();
        handles[0]!.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true, cancelable: true }));
        expect(window.localStorage.getItem('w:b1:u')).toBe('316');
        resize.detach();
        handles[0]!.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true, cancelable: true }));
        expect(window.localStorage.getItem('w:b1:u')).toBe('316');
    });
});

describe('BoardPan stale presses (3.14.0, ZHD-M1)', () => {
    let board: HTMLElement;
    let pan: BoardPan;
    let seen: ReturnType<typeof vi.fn>;

    beforeEach(() => {
        vi.useFakeTimers();
        document.body.innerHTML = html();
        board = document.getElementById('board')!;
        size(board, { scrollWidth: 2000, clientWidth: 500 });
        board.setPointerCapture = vi.fn();
        board.releasePointerCapture = vi.fn();
        board.hasPointerCapture = vi.fn(() => true);
        pan = new BoardPan(board);
        pan.attach();
        seen = vi.fn();
        document.addEventListener('click', seen);
    });

    afterEach(() => {
        document.removeEventListener('click', seen);
        pan.detach();
        vi.useRealTimers();
    });

    it('a button released outside the board ends the pan without owing a click: the next card click goes through', () => {
        const empty = document.getElementById('empty')!;
        empty.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        empty.dispatchEvent(ptr('pointermove', { clientX: 200 }));
        expect(board.classList.contains('is-panning')).toBe(true);

        // The pointerup happened outside the window: the next move arrives with no button pressed.
        empty.dispatchEvent(ptr('pointermove', { clientX: 150, buttons: 0 }));
        expect(board.classList.contains('is-panning')).toBe(false);
        expect(board.releasePointerCapture).toHaveBeenCalled();

        document.getElementById('card')!.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        expect(seen).toHaveBeenCalledTimes(1);
    });

    it('a press that never became a pan is dropped when the button is already up', () => {
        const empty = document.getElementById('empty')!;
        empty.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        empty.dispatchEvent(ptr('pointermove', { clientX: 299, buttons: 0 }));
        empty.dispatchEvent(ptr('pointermove', { clientX: 100 }));
        expect(board.classList.contains('is-panning')).toBe(false);
        expect(board.scrollLeft).toBe(0);
    });

    it('a new press clears what an earlier one left, including a swallow flag', () => {
        const empty = document.getElementById('empty')!;
        empty.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        empty.dispatchEvent(ptr('pointermove', { clientX: 200 }));
        empty.dispatchEvent(ptr('pointerup', { clientX: 200 }));
        // No click followed; a new press arrives before the timer: the flag is gone.
        empty.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        document.getElementById('card')!.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        expect(seen).toHaveBeenCalledTimes(1);
    });

    it('losing the pointer capture ends the pan like a pointerup, and detach stops listening for it', () => {
        const empty = document.getElementById('empty')!;
        empty.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        empty.dispatchEvent(ptr('pointermove', { clientX: 200 }));
        board.dispatchEvent(ptr('lostpointercapture'));
        expect(board.classList.contains('is-panning')).toBe(false);

        pan.detach();
        empty.dispatchEvent(ptr('pointerdown', { clientX: 300 }));
        empty.dispatchEvent(ptr('pointermove', { clientX: 200 }));
        expect(board.classList.contains('is-panning')).toBe(false);
    });
});

describe('ColumnResize host mode, cancel and the handle (3.14.0, ZHD-M2, ZHD-M3)', () => {
    let board: HTMLElement;
    let handles: HTMLElement[];
    let events: { boardId: string; width: number | null }[];
    let listener: (event: Event) => void;

    function make(options: Partial<ConstructorParameters<typeof ColumnResize>[2]> = {}): ColumnResize {
        const resize = new ColumnResize(board, handles, { storageKey: 'w:b1:u', host: false, storage: window.localStorage, ...options });
        resize.attach();

        return resize;
    }

    beforeEach(() => {
        window.localStorage.clear();
        document.body.innerHTML = html();
        board = document.getElementById('board')!;
        handles = [document.getElementById('h1')!, document.getElementById('h2')!];
        events = [];
        listener = (event) => events.push((event as CustomEvent).detail);
        document.addEventListener(WIDTH_EVENT, listener);
        document.querySelector<HTMLElement>('section')!.getBoundingClientRect = () => ({ top: 0, bottom: 0, left: 0, right: 0, width: 300, height: 0, x: 0, y: 0, toJSON: () => '' });
        handles.forEach((handle) => {
            handle.setPointerCapture = vi.fn();
        });
    });

    afterEach(() => document.removeEventListener(WIDTH_EVENT, listener));

    it('applies the width the host stored as the person width, over the board setting', () => {
        board.setAttribute('data-nowo-task-vars', JSON.stringify({ '--nowo-task-column-width': '19rem' }));
        make({ host: true, userWidth: 340 });
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('340px');
        expect(board.classList.contains('is-sized')).toBe(true);
        expect(handles[0]!.getAttribute('aria-valuenow')).toBe('340');
    });

    it('ignores a host width that is missing or out of range', () => {
        make({ host: true, userWidth: 0 });
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('');
        make({ host: true, userWidth: 9000 });
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('');
        make({ host: true });
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('');
    });

    it('a click on the handle that moves nothing saves nothing and tells the host nothing', () => {
        make({ host: true, userWidth: 340 });
        handles[0]!.dispatchEvent(ptr('pointerdown', { clientX: 100 }));
        handles[0]!.dispatchEvent(ptr('pointerup'));
        expect(events).toHaveLength(0);
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('340px');

        make({ storageKey: 'w:b1:u' });
        handles[1]!.dispatchEvent(ptr('pointerdown', { clientX: 100 }));
        handles[1]!.dispatchEvent(ptr('pointerup'));
        expect(events).toHaveLength(0);
    });

    it('a drag that ends where it began saves nothing either', () => {
        make({ host: true, userWidth: 340 });
        handles[0]!.dispatchEvent(ptr('pointerdown', { clientX: 100 }));
        handles[0]!.dispatchEvent(ptr('pointermove', { clientX: 160 }));
        handles[0]!.dispatchEvent(ptr('pointermove', { clientX: 100 }));
        handles[0]!.dispatchEvent(ptr('pointerup'));
        expect(events).toHaveLength(0);
    });

    it('a double click falls back to the board width and tells the host; with no person width it does nothing', () => {
        board.setAttribute('data-nowo-task-vars', JSON.stringify({ '--nowo-task-column-width': '19rem' }));
        make({ host: true, userWidth: 340 });
        handles[0]!.dispatchEvent(new MouseEvent('dblclick', { bubbles: true, cancelable: true }));
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('');
        expect(board.style.getPropertyValue('--nowo-task-column-width')).toBe('19rem');
        expect(events).toEqual([{ boardId: 'b1', width: null }]);

        handles[0]!.dispatchEvent(new MouseEvent('dblclick', { bubbles: true, cancelable: true }));
        expect(events).toHaveLength(1);
    });

    it('a cancelled press restores the width of the press start and saves nothing', () => {
        make({ host: true, userWidth: 340 });
        handles[0]!.dispatchEvent(ptr('pointerdown', { clientX: 100 }));
        handles[0]!.dispatchEvent(ptr('pointermove', { clientX: 180 }));
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('420px');
        handles[0]!.dispatchEvent(ptr('pointercancel'));
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('340px');
        expect(events).toHaveLength(0);

        // From no person width at all: the board's own width comes back.
        const second = [document.getElementById('h2')!];
        board.style.removeProperty(USER_WIDTH_VAR);
        const bare = new ColumnResize(board, second, { storageKey: '', host: false });
        bare.attach();
        second[0]!.setPointerCapture = vi.fn();
        second[0]!.dispatchEvent(ptr('pointerdown', { clientX: 100 }));
        second[0]!.dispatchEvent(ptr('pointermove', { clientX: 150 }));
        expect(board.classList.contains('is-sized')).toBe(true);
        second[0]!.dispatchEvent(ptr('pointercancel'));
        expect(board.classList.contains('is-sized')).toBe(false);
        expect(board.style.getPropertyValue(USER_WIDTH_VAR)).toBe('');
        // A cancel without a press is nothing.
        second[0]!.dispatchEvent(ptr('pointercancel'));
        expect(events).toHaveLength(0);
    });

    it('does not save a key press that clamps to the same width', () => {
        make({ storageKey: '' });
        for (let i = 0; i < 40; i++) {
            handles[0]!.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true, cancelable: true }));
        }
        const count = events.length;
        handles[0]!.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true, cancelable: true }));
        expect(events).toHaveLength(count);
    });

    it('keeps one tab stop for the whole board', () => {
        make();
        expect(handles[0]!.tabIndex).toBe(0);
        expect(handles[1]!.tabIndex).toBe(-1);
    });

    it('reports a press in progress (resizing) from pointerdown to pointerup or pointercancel, so no column drag starts', () => {
        const resize = make();
        expect(resize.resizing).toBe(false);
        handles[0]!.dispatchEvent(new PointerEvent('pointerdown', { button: 0, clientX: 100, bubbles: true, cancelable: true }));
        expect(resize.resizing).toBe(true);
        handles[0]!.dispatchEvent(new PointerEvent('pointerup', { bubbles: true }));
        expect(resize.resizing).toBe(false);
        handles[0]!.dispatchEvent(new PointerEvent('pointerdown', { button: 0, clientX: 100, bubbles: true, cancelable: true }));
        expect(resize.resizing).toBe(true);
        handles[0]!.dispatchEvent(new PointerEvent('pointercancel', { bubbles: true }));
        expect(resize.resizing).toBe(false);
    });
});
