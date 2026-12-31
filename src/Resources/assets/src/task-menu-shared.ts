/**
 * Since 2.22.0: the Status, Priority and Due date submenus of the task menus are printed once per page, in
 * `<template id="nowo-task-menu-shared">`, and each card or row menu holds a hidden slot
 * (`data-nowo-task-menu-shared="<task id>"`, `data-column`, `data-priority`). Before a menu or its context menu can be read
 * (pointer, touch, key or focus on the card or row, in the capture phase, so before UiKit's context menu reads the kebab),
 * the slot is replaced by a copy of the lists with the task's id in each entry's `action` and without the task's own column
 * and priority. The server checks every write again; this only spares the page a copy of the lists per card.
 *
 * Since 3.34.0 (board.cards.menu: shared): a board card prints only a lazy toggle root
 * (`[data-nowo-task-menu-lazy="<task id>"]`, data-nowo-task-menu-flags, a link to the task page without JavaScript) and the
 * page one `<template id="nowo-task-menu-items">` with the whole UiKit menu. On the same events, before the slot is filled
 * and before UiKit's context menu or dialog runtime reads the kebab, the toggle root is replaced by a copy of that menu:
 * `__TASK__` becomes the task's id (URL-encoded in links and the copied URL), `__TITLE__` the card's
 * data-nowo-task-title (the toggle's name, the Delete confirm text), and the entries whose data-nowo-task-menu-flag names
 * no flag of the card are dropped. Built once per card: the node is then reused as an inline menu.
 */
export const TEMPLATE_ID = 'nowo-task-menu-shared';

/** Since 3.34.0: the whole card menu, printed once. */
export const ITEMS_TEMPLATE_ID = 'nowo-task-menu-items';

const LAZY = '[data-nowo-task-menu-lazy]';

const TASK = '__TASK__';

const TITLE = '__TITLE__';

/** Attributes that hold a URL: the task id is URL-encoded there. */
const URL_ATTRS = new Set(['href', 'formaction', 'action', 'data-nowo-ui-clipboard-text', 'data-nowo-ui-dialog-src']);

/** Keys that open a menu from its toggle. */
const OPEN_KEYS = new Set(['Enter', ' ', 'ArrowDown']);

const PLACEHOLDER = '__TASK__|';

const SCOPES = '[data-nowo-ui-context-menu-scope], tr, .nowo-task-menu';

function substitute(root: Element, taskId: string, title: string): void {
    for (const el of [root, ...root.querySelectorAll('*')]) {
        for (const attr of [...el.attributes]) {
            if (!attr.value.includes(TASK) && !attr.value.includes(TITLE)) {
                continue;
            }
            const id = URL_ATTRS.has(attr.name) ? encodeURIComponent(taskId) : taskId;
            el.setAttribute(attr.name, attr.value.split(TASK).join(id).split(TITLE).join(title));
        }
    }
}

/**
 * Since 3.34.0: replaces a card's lazy toggle root with the menu built from the page's template; returns the menu root,
 * or null without the template (the toggle stays a link to the task page).
 */
export function buildLazyMenu(lazy: HTMLElement, doc: Document): HTMLElement | null {
    const template = doc.getElementById(ITEMS_TEMPLATE_ID);
    const source = template instanceof HTMLTemplateElement ? template.content.firstElementChild : null;
    if (source === null) {
        return null;
    }
    const root = source.cloneNode(true) as HTMLElement;
    const taskId = lazy.getAttribute('data-nowo-task-menu-lazy') as string;
    const flags = new Set((lazy.getAttribute('data-nowo-task-menu-flags') ?? '').split(',').filter((flag) => flag !== ''));
    root.querySelectorAll<HTMLElement>('[data-nowo-task-menu-flag]').forEach((entry) => {
        const any = (entry.getAttribute('data-nowo-task-menu-flag') as string).split(' ');
        if (any.some((flag) => flags.has(flag))) {
            entry.removeAttribute('data-nowo-task-menu-flag');
        } else {
            entry.remove();
        }
    });
    const slot = root.querySelector('[data-nowo-task-menu-shared]');
    if (slot !== null) {
        slot.setAttribute('data-column', lazy.getAttribute('data-column') ?? '');
        slot.setAttribute('data-priority', lazy.getAttribute('data-priority') ?? '');
    }
    substitute(root, taskId, lazy.closest('[data-nowo-task-title]')?.getAttribute('data-nowo-task-title') ?? '');
    lazy.replaceWith(root);
    fillSharedMenus(root, doc);

    return root;
}

/**
 * Since 3.34.0: builds the menus of the card (or row, or lone toggle root) `event` reached. When the event reached the lazy
 * toggle itself, its menu's toggle takes the focus (focusin), and a click or Enter / Space / ArrowDown opens the menu (a
 * key also focuses its first entry, as a keyboard-opened menu should).
 */
function upgrade(event: Event, doc: Document): void {
    const target = event.target instanceof Element ? event.target : null;
    const own = target?.closest<HTMLElement>(LAZY) ?? null;
    const scope = target?.closest('[data-nowo-ui-context-menu-scope], tr') ?? own;
    if (scope === null) {
        return;
    }
    const fromToggle = own !== null && target?.closest('.nowo-task-menu__toggle') != null;
    let opened: HTMLElement | null = null;
    for (const lazy of scope === own ? [own] : [...scope.querySelectorAll<HTMLElement>(LAZY)]) {
        const root = buildLazyMenu(lazy, doc);
        opened = lazy === own ? root : opened;
    }
    if (opened === null || !fromToggle) {
        return;
    }
    const opens = event.type === 'click' || (event instanceof KeyboardEvent && OPEN_KEYS.has(event.key));
    if (opens) {
        event.preventDefault();
        if (opened instanceof HTMLDetailsElement) {
            opened.open = true;
        }
        // Since 3.35.0 (TB-ROW-MENU-TOP-LAYER): a popover menu opens its panel in the top layer (UiKit places it on toggle).
        openPopoverPanel(opened);
    }
    if (opens || event.type === 'focusin') {
        (opened.querySelector<HTMLElement>('summary, [data-nowo-ui-popover-trigger]') ?? opened).focus();
    }
    if (opens && event.type !== 'click') {
        opened.querySelector<HTMLElement>('.nowo-task-menu__panel a[href], .nowo-task-menu__panel button')?.focus();
    }
}

/**
 * Since 3.35.0 (TB-ROW-MENU-TOP-LAYER): shows the [popover] panel of a UiKit popover menu root; returns whether it did (a
 * <details> menu, a browser without the Popover API or a panel already open: false).
 */
export function openPopoverPanel(root: Element): boolean {
    const panel = root.querySelector<HTMLElement>('[data-nowo-ui-popover-panel]');
    if (panel === null || typeof panel.showPopover !== 'function' || panel.matches(':popover-open')) {
        return false;
    }
    panel.showPopover();

    return true;
}

/** Fills the slots under `scope`; returns how many were filled. */
export function fillSharedMenus(scope: ParentNode, doc: Document): number {
    const template = doc.getElementById(TEMPLATE_ID);
    if (!(template instanceof HTMLTemplateElement)) {
        return 0;
    }
    let filled = 0;
    scope.querySelectorAll<HTMLElement>('[data-nowo-task-menu-shared]').forEach((slot) => {
        const taskId = slot.getAttribute('data-nowo-task-menu-shared') as string;
        const column = slot.getAttribute('data-column') ?? '';
        const priority = slot.getAttribute('data-priority') ?? '';
        const copy = template.content.cloneNode(true) as DocumentFragment;
        copy.querySelectorAll('button[value]').forEach((button) => {
            const value = button.getAttribute('value') as string;
            if (value.startsWith(PLACEHOLDER)) {
                button.setAttribute('value', `${taskId}|${value.slice(PLACEHOLDER.length)}`);
            }
            const own = (column !== '' && button.getAttribute('data-nowo-column') === column) || (priority !== '' && button.getAttribute('data-nowo-priority') === priority);
            if (own) {
                button.closest('li')?.remove();
            }
        });
        slot.replaceWith(copy);
        filled += 1;
    });

    return filled;
}

/** One delegated listener per event type, in the capture phase. */
export function installSharedMenus(root: Document): void {
    const fill = (event: Event): void => {
        upgrade(event, root);
        const scope = event.target instanceof Element ? event.target.closest(SCOPES) : null;
        if (scope !== null) {
            fillSharedMenus(scope.closest('[data-nowo-ui-context-menu-scope], tr') ?? scope, root);
        }
    };
    // Since 3.34.0: click too, for a lazy toggle no pointer reached before (a click from script, a screen reader).
    for (const type of ['pointerdown', 'pointerover', 'contextmenu', 'keydown', 'focusin', 'click']) {
        root.addEventListener(type, fill, true);
    }
}
