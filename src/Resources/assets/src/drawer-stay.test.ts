import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    REFRESHED_EVENT,
    REOPEN_EVENT,
    SAVED_EVENT,
    announceReopen,
    drawerStayEnabled,
    drawerNavigation,
    installDrawerStay,
    openSection,
    parsePanel,
    refreshPanel,
    sameOriginUrl,
    sectionOf,
    shouldStay,
    stayPanel,
    withoutDrawerParams,
} from './drawer-stay';

const BASE = 'http://localhost/tools/task-board/board/b1/list';

function panelHtml(taskId: string, body = '', extra = 'data-nowo-task-drawer-stay data-nowo-task-panel-url="/tools/task-board/task/t1/panel?_target_path=/tools/task-board/board/b1/list&amp;_drawer=1"'): string {
    return `<div class="nowo-task-panel-fragment" data-nowo-task-panel data-task-id="${taskId}" data-panel-target-path="/tools/task-board/board/b1/list" ${extra}>${body}</div>`;
}

const SECTIONS_HTML = `
    <div data-nowo-task-section="people"><dt>People</dt><a href="/member" id="members-open">Manage</a></div>
    <details data-nowo-task-section="dependencies"><summary>Dependencies</summary><a href="/dependency" id="dependency-open">Add</a></details>
    <section data-nowo-task-section="time"><h2>Time</h2></section>
    <section data-nowo-task-section="links"></section>
    <dialog id="task-dialog"></dialog>`;

function mount(html: string): HTMLElement {
    document.body.innerHTML = html;

    return document.querySelector<HTMLElement>('[data-nowo-task-panel]') as HTMLElement;
}

function answer(html: string, ok = true): typeof fetch {
    return vi.fn(async () => ({ ok, text: async () => html }) as Response) as unknown as typeof fetch;
}

beforeEach(() => {
    window.history.replaceState(null, '', '/tools/task-board/board/b1/list');
});

let uninstall: (() => void) | null = null;

afterEach(() => {
    uninstall?.();
    uninstall = null;
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

describe('drawer stay: which saves stay', () => {
    it('finds the drawer-stay panel with its URL only', () => {
        const panel = mount(panelHtml('t1', SECTIONS_HTML));
        expect(stayPanel(document.getElementById('task-dialog'))).toBe(panel);
        expect(stayPanel(null)).toBeNull();
        mount(panelHtml('t1', '<span id="x"></span>', 'data-nowo-task-drawer-stay'));
        expect(stayPanel(document.getElementById('x'))).toBeNull();
        mount(panelHtml('t1', '<span id="x"></span>', ''));
        expect(stayPanel(document.getElementById('x'))).toBeNull();
    });

    it('reads same-origin URLs only', () => {
        expect(sameOriginUrl('/a?b=1', BASE)?.pathname).toBe('/a');
        expect(sameOriginUrl('https://evil.example/a', BASE)).toBeNull();
        expect(sameOriginUrl('', BASE)).toBeNull();
        expect(sameOriginUrl(null, BASE)).toBeNull();
        expect(sameOriginUrl(undefined, BASE)).toBeNull();
        expect(sameOriginUrl('/a', 'not a url')).toBeNull();
    });

    it('stays for a reload, this task or the page behind; follows anything else', () => {
        const panel = mount(panelHtml('t1'));
        expect(shouldStay(panel, null, BASE)).toBe(true);
        expect(shouldStay(panel, '/tools/task-board/board/b1/list?nowo_task=t1&nowo_task_section=dependencies', BASE)).toBe(true);
        expect(shouldStay(panel, '/tools/task-board/board/b1/list?nowo_task=t2', BASE)).toBe(false);
        expect(shouldStay(panel, '/tools/task-board/board/b1/list', BASE)).toBe(true);
        expect(shouldStay(panel, '/tools/task-board/task/t9', BASE)).toBe(false);
        expect(shouldStay(panel, 'https://evil.example/tools/task-board/board/b1/list', BASE)).toBe(false);
        panel.removeAttribute('data-panel-target-path');
        expect(shouldStay(panel, '/tools/task-board/board/b1/list', BASE)).toBe(false);
    });

    it('reads the section of a save, known sections only', () => {
        expect(sectionOf('/l?nowo_task=t1&nowo_task_section=time', BASE)).toBe('time');
        expect(sectionOf('/l?nowo_task_section=evil', BASE)).toBeNull();
        expect(sectionOf('/l', BASE, 'links')).toBe('links');
        expect(sectionOf(null, BASE, 'nope')).toBeNull();
        expect(sectionOf(null, BASE)).toBeNull();
    });
});

describe('drawer stay: the refreshed panel', () => {
    it('opens a section and moves the focus to its heading', () => {
        const panel = mount(panelHtml('t1', SECTIONS_HTML));
        const scroll = vi.fn();
        Element.prototype.scrollIntoView = scroll;
        const details = openSection(panel, 'dependencies') as HTMLDetailsElement;
        expect(details.open).toBe(true);
        expect(document.activeElement?.tagName).toBe('SUMMARY');
        expect(details.querySelector('summary')?.hasAttribute('tabindex')).toBe(false);
        openSection(panel, 'time');
        expect(document.activeElement?.tagName).toBe('H2');
        expect(document.activeElement?.getAttribute('tabindex')).toBe('-1');
        openSection(panel, 'time');
        expect(document.activeElement?.getAttribute('tabindex')).toBe('-1');
        openSection(panel, 'people');
        expect(document.activeElement?.tagName).toBe('DT');
        openSection(panel, 'links');
        expect(document.activeElement?.getAttribute('data-nowo-task-section')).toBe('links');
        expect(scroll).toHaveBeenCalled();
        expect(openSection(panel, 'questions')).toBeNull();
        expect(openSection(panel, 'evil')).toBeNull();
        expect(openSection(panel, null)).toBeNull();
    });

    it('parses the panel of an answer', () => {
        expect(parsePanel(panelHtml('t2'))?.dataset.taskId).toBe('t2');
        expect(parsePanel('<p>nothing</p>')).toBeNull();
    });

    it('swaps the panel in place, opens the section and announces it', async () => {
        Element.prototype.scrollIntoView = vi.fn();
        const panel = mount(panelHtml('t1', SECTIONS_HTML));
        const fetcher = answer(panelHtml('t1', SECTIONS_HTML + '<p id="fresh">new row</p>'));
        const announced = vi.fn();
        document.addEventListener(REFRESHED_EVENT, announced);
        const next = await refreshPanel(panel, 'dependencies', fetcher);
        document.removeEventListener(REFRESHED_EVENT, announced);
        expect(next).not.toBeNull();
        expect(panel.isConnected).toBe(false);
        expect(document.getElementById('fresh')).not.toBeNull();
        expect((document.querySelector('[data-nowo-task-section="dependencies"]') as HTMLDetailsElement).open).toBe(true);
        expect(fetcher).toHaveBeenCalledWith('/tools/task-board/task/t1/panel?_target_path=/tools/task-board/board/b1/list&_drawer=1', expect.objectContaining({ credentials: 'same-origin', mode: 'same-origin' }));
        expect(announced.mock.calls[0][0].detail).toEqual({ taskId: 't1', section: 'dependencies' });
    });

    it('announces a panel without a task id with an empty one', async () => {
        const panel = mount(panelHtml('t1'));
        const announced = vi.fn();
        document.addEventListener(REFRESHED_EVENT, announced);
        await refreshPanel(panel, null, answer('<div data-nowo-task-panel></div>'));
        document.removeEventListener(REFRESHED_EVENT, announced);
        expect(announced.mock.calls[0][0].detail).toEqual({ taskId: '', section: null });
    });

    it('gives up on an error, a failure, an answer without a panel or a panel that went away', async () => {
        let panel = mount(panelHtml('t1'));
        expect(await refreshPanel(panel, null, answer('', false))).toBeNull();
        expect(await refreshPanel(panel, null, vi.fn(async () => {
            throw new Error('offline');
        }) as unknown as typeof fetch)).toBeNull();
        expect(await refreshPanel(panel, null, answer('<p>login</p>'))).toBeNull();
        panel = mount(panelHtml('t1'));
        panel.remove();
        expect(await refreshPanel(panel, null, answer(panelHtml('t1')))).toBeNull();
        panel.removeAttribute('data-nowo-task-panel-url');
        const fetcher = answer('', false);
        expect(await refreshPanel(panel, null, fetcher)).toBeNull();
        expect(fetcher).toHaveBeenCalledWith('', expect.anything());
    });
});

describe('drawer stay: the page', () => {
    it('strips the drawer parameters', () => {
        expect(withoutDrawerParams('http://localhost/l?a=1&nowo_task=t1&nowo_task_section=time#x')).toBe('/l?a=1#x');
        expect(withoutDrawerParams('http://localhost/l?nowo_task_section=time')).toBe('/l');
        expect(withoutDrawerParams('http://localhost/l?a=1')).toBeNull();
    });

    it('announces a task to reopen with its panel URL, and cleans the URL', () => {
        document.body.innerHTML = '<script data-nowo-task-drawer-stay></script><div data-task-id="t0" data-task-panel-url="/p0"></div><div data-task-id="t1" data-task-panel-url="/p1"></div>';
        window.history.replaceState(null, '', '/l?nowo_task=t1&nowo_task_section=links');
        const reopen = vi.fn();
        document.addEventListener(REOPEN_EVENT, reopen);
        announceReopen(document);
        expect(window.location.search).toBe('');
        expect(reopen.mock.calls[0][0].detail).toEqual({ taskId: 't1', section: 'links', panelUrl: '/p1' });

        window.history.replaceState(null, '', '/l?nowo_task=t9');
        announceReopen(document);
        expect(reopen.mock.calls[1][0].detail).toEqual({ taskId: 't9', section: null, panelUrl: null });

        window.history.replaceState(null, '', '/l?nowo_task_section=links');
        announceReopen(document);
        expect(reopen).toHaveBeenCalledTimes(2);
        expect(window.location.search).toBe('');

        announceReopen(document);
        expect(reopen).toHaveBeenCalledTimes(2);
        document.removeEventListener(REOPEN_EVENT, reopen);
    });

    it('leaves the page alone with the option off (ZHU-L1: no marker, 3.15 behaviour)', () => {
        document.body.innerHTML = '<div data-task-id="t1" data-task-panel-url="/p1"></div>';
        expect(drawerStayEnabled(document)).toBe(false);
        window.history.replaceState(null, '', '/l?nowo_task=t1&nowo_task_section=links');
        const reopen = vi.fn();
        document.addEventListener(REOPEN_EVENT, reopen);
        uninstall = installDrawerStay(document, answer(''));
        expect(window.location.search).toBe('?nowo_task=t1&nowo_task_section=links');
        expect(reopen).not.toHaveBeenCalled();
        document.removeEventListener(REOPEN_EVENT, reopen);

        // A panel rendered without the option is never kept: the dialog goes on as in 3.15.
        mount(panelHtml('t1', SECTIONS_HTML, 'data-nowo-task-panel-url="/p1"'));
        (document.getElementById('dependency-open') as HTMLElement).click();
        const event = new CustomEvent(SAVED_EVENT, { bubbles: true, cancelable: true, detail: { redirect: null, status: 204 } });
        (document.getElementById('task-dialog') as HTMLElement).dispatchEvent(event);
        expect(event.defaultPrevented).toBe(false);
    });

    it('does nothing for a document without a window', () => {
        const doc = document.implementation.createHTMLDocument('x');
        doc.body.innerHTML = '<script data-nowo-task-drawer-stay></script>';
        expect(() => announceReopen(doc)).not.toThrow();
    });
});

describe('drawer stay: the listeners', () => {
    function save(target: Element, redirect: unknown): CustomEvent {
        const event = new CustomEvent(SAVED_EVENT, { bubbles: true, cancelable: true, detail: { redirect, status: 204 } });
        target.dispatchEvent(event);

        return event;
    }

    it('keeps a save from the panel in the panel, with the section of its opener', async () => {
        Element.prototype.scrollIntoView = vi.fn();
        const fetcher = answer(panelHtml('t1', SECTIONS_HTML));
        uninstall = installDrawerStay(document, fetcher);
        mount(panelHtml('t1', SECTIONS_HTML));
        (document.getElementById('dependency-open') as HTMLElement).click();
        const event = save(document.getElementById('task-dialog') as HTMLElement, null);
        expect(event.defaultPrevented).toBe(true);
        await vi.waitFor(() => expect((document.querySelector('[data-nowo-task-section="dependencies"]') as HTMLDetailsElement).open).toBe(true));
    });

    it('follows a save that goes elsewhere, and a save outside any panel', () => {
        uninstall = installDrawerStay(document, answer(''));
        mount(panelHtml('t1', SECTIONS_HTML));
        expect(save(document.getElementById('task-dialog') as HTMLElement, '/tools/task-board/task/t9').defaultPrevented).toBe(false);
        document.body.insertAdjacentHTML('beforeend', '<dialog id="other"></dialog>');
        document.body.click();
        expect(save(document.getElementById('other') as HTMLElement, '/x').defaultPrevented).toBe(false);
    });

    it('uses the last panel an opener was clicked in when the dialog lives outside it', async () => {
        const assign = vi.spyOn(drawerNavigation, 'assign').mockImplementation(() => undefined);
        uninstall = installDrawerStay(document, answer('', false));
        mount(panelHtml('t1', SECTIONS_HTML));
        document.body.insertAdjacentHTML('beforeend', '<dialog id="outside"></dialog>');
        (document.getElementById('members-open') as HTMLElement).click();
        const redirect = '/tools/task-board/board/b1/list?nowo_task=t1&nowo_task_section=people';
        expect(save(document.getElementById('outside') as HTMLElement, redirect).defaultPrevented).toBe(true);
        // The refresh failed: the page goes where the dialog would have gone.
        await vi.waitFor(() => expect(assign).toHaveBeenCalledWith(redirect));
    });

    it('reloads when a refresh without a redirect fails; ignores odd details', async () => {
        const reload = vi.spyOn(drawerNavigation, 'reload').mockImplementation(() => undefined);
        uninstall = installDrawerStay(document, answer('', false));
        mount(panelHtml('t1', SECTIONS_HTML));
        const dialog = document.getElementById('task-dialog') as HTMLElement;
        dialog.dispatchEvent(new CustomEvent(SAVED_EVENT, { bubbles: true, cancelable: true }));
        await vi.waitFor(() => expect(reload).toHaveBeenCalled());
        expect(save(dialog, 42).defaultPrevented).toBe(true);
        document.dispatchEvent(new CustomEvent(SAVED_EVENT, { cancelable: true }));
        document.dispatchEvent(new Event('click'));
    });

    it('navigates with the real location by default', () => {
        const assign = vi.fn();
        const reload = vi.fn();
        vi.stubGlobal('location', { ...window.location, assign, reload });
        drawerNavigation.assign('/x');
        drawerNavigation.reload();
        vi.unstubAllGlobals();
        expect(assign).toHaveBeenCalledWith('/x');
        expect(reload).toHaveBeenCalled();
    });
});
