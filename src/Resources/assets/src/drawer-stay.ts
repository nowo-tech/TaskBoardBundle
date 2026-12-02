/**
 * Since 3.16.0 (TB-DRAWER-STAY, `web_ui.drawer_stay`): a dialog saved from the task panel keeps the panel open on the
 * task. The panel (`[data-nowo-task-panel][data-nowo-task-drawer-stay]`, its own URL in `data-nowo-task-panel-url`)
 * is refreshed in place with the changed section open and in view, instead of the page behind loading (UiKit's
 * cancelable `nowo-ui:remote-form:saved`). A 422 never reaches here: the dialog shows it in place. When the refresh
 * fails, the page goes where the dialog would have gone. A page loaded with `nowo_task` / `nowo_task_section` (a write
 * from the panel without JavaScript) announces `nowo-task-board:drawer-reopen` so a host drawer can open the task again.
 */

/** UiKit's cancelable event after a dialog save (detail: redirect, status). */
export const SAVED_EVENT = 'nowo-ui:remote-form:saved';

/** Dispatched by the new panel after a refresh (detail: taskId, section); a host may mark its page stale. */
export const REFRESHED_EVENT = 'nowo-task-board:drawer-refreshed';

/** Dispatched on the document when a page loads with `nowo_task` (detail: taskId, section, panelUrl). */
export const REOPEN_EVENT = 'nowo-task-board:drawer-reopen';

export const TASK_PARAM = 'nowo_task';

export const SECTION_PARAM = 'nowo_task_section';

/** The panel sections a dialog writes to (`data-nowo-task-section`). */
export const SECTIONS = ['people', 'priority', 'subtasks', 'time', 'links', 'dependencies', 'questions'];

const PANEL = '[data-nowo-task-panel][data-nowo-task-drawer-stay]';

/** Page navigation (an object so tests can observe it). */
export const drawerNavigation = {
    assign(url: string): void {
        globalThis.location.assign(url);
    },
    reload(): void {
        globalThis.location.reload();
    },
};

/** The drawer-stay panel around an element, when it has its own URL. */
export function stayPanel(element: Element | null): HTMLElement | null {
    const panel = element?.closest<HTMLElement>(PANEL) ?? null;

    return panel !== null && (panel.dataset.nowoTaskPanelUrl ?? '') !== '' ? panel : null;
}

/** A same-origin URL of `value` (resolved against `base`), else null. */
export function sameOriginUrl(value: string | null | undefined, base: string): URL | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }
    try {
        const url = new URL(value, base);

        return url.origin === new URL(base).origin ? url : null;
    } catch {
        return null;
    }
}

/**
 * Whether a save should keep the panel: no redirect (a reload), a redirect that names this task (`nowo_task`), or a
 * redirect to the page behind the panel (its `_target_path`). Anywhere else (another task, another page) is followed.
 */
export function shouldStay(panel: HTMLElement, redirect: string | null, base: string): boolean {
    if (redirect === null) {
        return true;
    }
    const url = sameOriginUrl(redirect, base);
    if (url === null) {
        return false;
    }
    const named = url.searchParams.get(TASK_PARAM);
    if (named !== null) {
        return named === panel.dataset.taskId;
    }
    const behind = sameOriginUrl(panel.dataset.panelTargetPath, base);

    return behind !== null && behind.pathname === url.pathname;
}

/** The section a save names (`nowo_task_section` of its redirect), else `fallback`; only a known section. */
export function sectionOf(redirect: string | null, base: string, fallback: string | null = null): string | null {
    const named = sameOriginUrl(redirect, base)?.searchParams.get(SECTION_PARAM) ?? fallback;

    return named !== null && SECTIONS.includes(named) ? named : null;
}

/** Opens and shows a section of the panel and moves the focus to its heading (or summary). */
export function openSection(panel: HTMLElement, section: string | null): HTMLElement | null {
    if (section === null || !SECTIONS.includes(section)) {
        return null;
    }
    const element = panel.querySelector<HTMLElement>(`[data-nowo-task-section="${section}"]`);
    if (element === null) {
        return null;
    }
    if (element instanceof HTMLDetailsElement) {
        element.open = true;
    }
    const heading = element instanceof HTMLDetailsElement
        ? element.querySelector<HTMLElement>('summary')
        : element.querySelector<HTMLElement>('h2, h3, dt') ?? element;
    if (heading !== null && heading.tagName !== 'SUMMARY' && !heading.hasAttribute('tabindex')) {
        // A programmatic focus target only (never in the tab order).
        heading.setAttribute('tabindex', '-1');
    }
    heading?.focus({ preventScroll: true });
    element.scrollIntoView({ block: 'nearest', inline: 'nearest' });

    return element;
}

/** The first panel of an HTML answer (the panel route's fragment). */
export function parsePanel(html: string, doc: Document = document): HTMLElement | null {
    const template = doc.createElement('template');
    template.innerHTML = html;

    return template.content.querySelector<HTMLElement>('[data-nowo-task-panel]');
}

/**
 * Loads the panel again from its URL, swaps it in, opens `section` and announces the refresh. Null when it could not
 * (an error answer, a network failure, an answer without a panel): the caller then goes on as the dialog would have.
 */
export async function refreshPanel(panel: HTMLElement, section: string | null, fetcher: typeof fetch = fetch): Promise<HTMLElement | null> {
    const url = panel.dataset.nowoTaskPanelUrl ?? '';
    let next: HTMLElement | null = null;
    try {
        const response = await fetcher(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
            credentials: 'same-origin',
            mode: 'same-origin',
        });
        next = response.ok ? parsePanel(await response.text(), panel.ownerDocument) : null;
    } catch {
        next = null;
    }
    if (next === null || !panel.isConnected) {
        return null;
    }
    panel.replaceWith(next);
    openSection(next, section);
    next.dispatchEvent(new CustomEvent(REFRESHED_EVENT, { bubbles: true, detail: { taskId: next.dataset.taskId ?? '', section } }));

    return next;
}

/** Strips `nowo_task` / `nowo_task_section` from a URL (path, query and hash), null when it has none. */
export function withoutDrawerParams(href: string): string | null {
    const url = new URL(href);
    if (!url.searchParams.has(TASK_PARAM) && !url.searchParams.has(SECTION_PARAM)) {
        return null;
    }
    url.searchParams.delete(TASK_PARAM);
    url.searchParams.delete(SECTION_PARAM);

    return `${url.pathname}${url.search}${url.hash}`;
}

/**
 * Whether the server turned the option on for this page: a `data-nowo-task-drawer-stay` marker (the bundle's
 * `task-board.js` script tag, a panel, or any element a host layout renders). Without it nothing here changes the page.
 */
export function drawerStayEnabled(doc: Document = document): boolean {
    return doc.querySelector('[data-nowo-task-drawer-stay]') !== null;
}

/** On a page loaded with `nowo_task` (and the option on): announces the task (and its panel URL on the page, if any) and cleans the URL. */
export function announceReopen(doc: Document = document): void {
    if (!drawerStayEnabled(doc)) {
        return;
    }
    const href = doc.defaultView?.location.href ?? '';
    const clean = href === '' ? null : withoutDrawerParams(href);
    if (clean === null) {
        return;
    }
    const params = new URL(href).searchParams;
    const taskId = params.get(TASK_PARAM) ?? '';
    const holder = taskId === '' ? null : Array.from(doc.querySelectorAll<HTMLElement>('[data-task-panel-url][data-task-id]')).find((element) => element.dataset.taskId === taskId) ?? null;
    doc.defaultView?.history.replaceState(doc.defaultView.history.state, '', clean);
    if (taskId !== '') {
        doc.dispatchEvent(new CustomEvent(REOPEN_EVENT, { detail: { taskId, section: sectionOf(href, href), panelUrl: holder?.dataset.taskPanelUrl ?? null } }));
    }
}

/**
 * Installs the listeners on a document (once, from task-board.ts): the section an opener sits in, and the saves to keep
 * in the panel. Returns the function that removes them. With the option off (no marker on the page or the panel) the
 * listeners never act: a save keeps only a panel marked `data-nowo-task-drawer-stay`, and the URL is left as it is.
 */
export function installDrawerStay(doc: Document = document, fetcher: typeof fetch = fetch): () => void {
    let lastPanel: HTMLElement | null = null;
    const onClick = (event: Event): void => {
        const target = event.target instanceof Element ? event.target : null;
        const panel = stayPanel(target);
        if (panel === null || target === null) {
            return;
        }
        lastPanel = panel;
        const section = target.closest<HTMLElement>('[data-nowo-task-section]')?.dataset.nowoTaskSection;
        if (section !== undefined) {
            panel.dataset.nowoTaskLastSection = section;
        }
    };
    const onSaved = (event: Event): void => {
        const target = event.target instanceof Element ? event.target : null;
        const panel = stayPanel(target) ?? (lastPanel?.isConnected === true ? lastPanel : null);
        const detail = (event as CustomEvent<{ redirect?: string | null }>).detail ?? {};
        const redirect = typeof detail.redirect === 'string' ? detail.redirect : null;
        const base = doc.URL;
        if (panel === null || !shouldStay(panel, redirect, base)) {
            return;
        }
        event.preventDefault();
        const section = sectionOf(redirect, base, panel.dataset.nowoTaskLastSection ?? null);
        void refreshPanel(panel, section, fetcher).then((next) => {
            if (next !== null) {
                return;
            }
            if (redirect !== null) {
                drawerNavigation.assign(redirect);
            } else {
                drawerNavigation.reload();
            }
        });
    };
    doc.addEventListener('click', onClick, true);
    doc.addEventListener(SAVED_EVENT, onSaved);
    announceReopen(doc);

    return (): void => {
        doc.removeEventListener('click', onClick, true);
        doc.removeEventListener(SAVED_EVENT, onSaved);
    };
}
