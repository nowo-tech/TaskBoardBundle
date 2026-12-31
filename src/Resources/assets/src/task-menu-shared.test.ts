import { beforeEach, describe, expect, it } from 'vitest';
import { buildLazyMenu, fillSharedMenus, installSharedMenus, openPopoverPanel } from './task-menu-shared';

const TEMPLATE = `<template id="nowo-task-menu-shared">
<li><details data-nowo-task-menu="status"><summary>Status</summary><ul>
<li><button value="__TASK__|status:c1" data-nowo-column="c1">To do</button></li>
<li><button value="__TASK__|status:c2" data-nowo-column="c2">Doing</button></li></ul></details></li>
<li><details data-nowo-task-menu="priority"><summary>Priority</summary><ul>
<li><button value="__TASK__|priority:low" data-nowo-priority="low">Low</button></li>
<li><button value="__TASK__|priority:normal" data-nowo-priority="normal">Normal</button></li></ul></details></li>
<li><button value="other">Other</button></li>
<button value="__TASK__|priority:high" data-nowo-priority="high">High</button>
</template>`;

function card(id: string, column: string | null = 'c1', priority: string | null = 'normal'): string {
    const attrs = (column !== null ? ` data-column="${column}"` : '') + (priority !== null ? ` data-priority="${priority}"` : '');
    return `<li class="card" data-nowo-ui-context-menu-scope tabindex="0"><span class="title">T</span><details class="nowo-task-menu"><summary>⋮</summary><ul>
        <li hidden data-nowo-task-menu-shared="${id}"${attrs}></li></ul></details></li>`;
}

describe('shared task menus (2.22.0)', () => {
    beforeEach(() => {
        document.body.innerHTML = `${TEMPLATE}<ul>${card('t1')}${card('t2', null, null)}</ul>`;
    });

    it('fills a slot with the task id, without its own column and priority', () => {
        const first = document.querySelector('.card')!;
        expect(fillSharedMenus(first, document)).toBe(1);
        expect([...first.querySelectorAll('button')].map((b) => b.getAttribute('value'))).toEqual(['t1|status:c2', 't1|priority:low', 'other', 't1|priority:high']);
        expect(first.querySelector('[data-nowo-task-menu-shared]')).toBeNull();
        expect(fillSharedMenus(first, document)).toBe(0);
        const second = document.querySelectorAll('.card')[1];
        fillSharedMenus(second, document);
        expect(second.querySelectorAll('button').length).toBe(6);
    });

    it('fills the card a pointer, key or focus reaches, before the context menu reads it', () => {
        installSharedMenus(document);
        const [first, second] = [...document.querySelectorAll<HTMLElement>('.card')];
        first.querySelector('.title')!.dispatchEvent(new Event('contextmenu', { bubbles: true }));
        expect(first.querySelectorAll('button').length).toBe(4);
        expect(second.querySelector('[data-nowo-task-menu-shared]')).not.toBeNull();
        second.dispatchEvent(new Event('focusin', { bubbles: true }));
        expect(second.querySelector('[data-nowo-task-menu-shared]')).toBeNull();
        document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }));
        document.dispatchEvent(new Event('keydown'));
    });

    it('fills a kebab outside a card scope, and a slot without an id', () => {
        document.body.innerHTML = `${TEMPLATE}<div><details class="nowo-task-menu"><summary>⋮</summary><ul><li hidden data-nowo-task-menu-shared data-priority="high"></li></ul></details></div>`;
        installSharedMenus(document);
        document.querySelector('summary')!.dispatchEvent(new Event('pointerover', { bubbles: true }));
        expect([...document.querySelectorAll('button')].map((b) => b.getAttribute('value'))).toEqual(['|status:c1', '|status:c2', '|priority:low', '|priority:normal', 'other', '|priority:high']);
    });

    it('does nothing without the template', () => {
        document.body.innerHTML = card('t3');
        expect(fillSharedMenus(document, document)).toBe(0);
        expect(document.querySelector('[data-nowo-task-menu-shared]')).not.toBeNull();
    });
});

// Since 3.34.0 (board.cards.menu: shared): the card prints only a lazy toggle, the page the whole menu once.
const ITEMS = `<template id="nowo-task-menu-items"><details class="nowo-ui-menu nowo-task-menu" data-nowo-ui-menu data-nowo-ui-context-menu-source><summary class="nowo-task-menu__toggle" aria-label="Menu of __TITLE__">⋮</summary>
<ul class="nowo-ui-menu__panel nowo-task-menu__panel">
<li><a href="/task/__TASK__" data-nowo-task-menu="open">Open</a></li>
<li data-nowo-task-menu-flag="e"><a href="/task/__TASK__#edit" data-nowo-task-menu="edit">Edit</a></li>
<li data-nowo-task-menu-flag="am um ao"><details data-nowo-task-menu="assign"><summary>Assign</summary><ul>
<li data-nowo-task-menu-flag="am"><button value="__TASK__|assign_me">Me</button></li>
<li data-nowo-task-menu-flag="um"><button value="__TASK__|unassign_me">Not me</button></li>
<li data-nowo-task-menu-flag="ao"><a href="/task/__TASK__#members">Others</a></li></ul></details></li>
<li hidden data-nowo-task-menu-shared="__TASK__" data-column="" data-priority="" data-nowo-task-menu-flag="s"></li>
<li><button type="button" data-nowo-task-menu="copy-link" data-nowo-ui-clipboard-text="https://x.test/task/__TASK__">Copy</button></li>
<li data-nowo-task-menu-flag="c"><a href="/task/__TASK__/move" data-nowo-task-menu="move">Move</a></li>
<li data-nowo-task-menu-flag="ar d" role="separator"></li>
<li data-nowo-task-menu-flag="d"><button value="__TASK__|delete" formaction="/x/__TASK__" data-nowo-task-menu="delete" data-confirm="Delete «__TITLE__»?">Delete</button></li>
</ul></details></template>`;

function lazyCard(id: string, flags: string, title = 'Write <b>"notes"</b>', extra = ' data-column="c1" data-priority="normal"'): string {
    return `<li class="card" data-nowo-ui-context-menu-scope tabindex="0" data-task-id="${id}" data-nowo-task-title='${title}'><span class="title">T</span><div class="nowo-task-menu" data-nowo-task-menu-lazy="${id}" data-nowo-task-menu-flags="${flags}"${extra}><a class="nowo-task-menu__toggle" href="/task/${id}" aria-label="Menu">⋮</a></div></li>`;
}

function entries(root: ParentNode): string[] {
    return [...root.querySelectorAll('[data-nowo-task-menu]')].map((el) => el.getAttribute('data-nowo-task-menu') as string);
}

describe('shared card menus (3.34.0)', () => {
    beforeEach(() => {
        document.body.innerHTML = `${TEMPLATE}${ITEMS}<ul>${lazyCard('t 1', 'e,am,s,c,d')}${lazyCard('t2', '', 'Read', '')}</ul>`;
    });

    it('keeps only the entries of the card flags', () => {
        const [first, second] = [...document.querySelectorAll<HTMLElement>('.card')];
        buildLazyMenu(first.querySelector<HTMLElement>('[data-nowo-task-menu-lazy]')!, document);
        expect(entries(first)).toEqual(['open', 'edit', 'assign', 'status', 'priority', 'copy-link', 'move', 'delete']);
        expect(first.querySelectorAll('[data-nowo-task-menu="assign"] li').length).toBe(1);
        expect(first.querySelector('[role="separator"]')).not.toBeNull();
        expect(first.querySelector('[data-nowo-task-menu-flag]')).toBeNull();
        buildLazyMenu(second.querySelector<HTMLElement>('[data-nowo-task-menu-lazy]')!, document);
        expect(entries(second)).toEqual(['open', 'copy-link']);
        expect(second.querySelector('[role="separator"]')).toBeNull();
    });

    it('puts the task id in every link, value and copied URL, and the title in the name and the Delete confirm text', () => {
        const card = document.querySelector<HTMLElement>('.card')!;
        const root = buildLazyMenu(card.querySelector<HTMLElement>('[data-nowo-task-menu-lazy]')!, document)!;
        expect(card.innerHTML).not.toContain('__TASK__');
        expect(card.innerHTML).not.toContain('__TITLE__');
        expect(card.querySelector('[data-nowo-task-menu="open"]')!.getAttribute('href')).toBe('/task/t%201');
        expect(card.querySelector('[data-nowo-task-menu="copy-link"]')!.getAttribute('data-nowo-ui-clipboard-text')).toBe('https://x.test/task/t%201');
        const del = card.querySelector('[data-nowo-task-menu="delete"]')!;
        expect([del.getAttribute('value'), del.getAttribute('formaction')]).toEqual(['t 1|delete', '/x/t%201']);
        expect(del.getAttribute('data-confirm')).toBe('Delete «Write <b>"notes"</b>»?');
        expect(del.querySelector('b')).toBeNull();
        expect(root.querySelector('summary')!.getAttribute('aria-label')).toBe('Menu of Write <b>"notes"</b>');
        // The Status / Priority / Due slot was filled with the card's own column and priority left out.
        expect([...card.querySelectorAll('button[value*="status"], button[value*="priority"]')].map((b) => b.getAttribute('value'))).toEqual(['t 1|status:c2', 't 1|priority:low', 't 1|priority:high']);
    });

    it('builds the menu before the context menu reads it, once, and reuses the node', () => {
        installSharedMenus(document);
        const card = document.querySelector<HTMLElement>('.card')!;
        card.querySelector('.title')!.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true }));
        const root = card.querySelector('details.nowo-task-menu');
        expect(root).not.toBeNull();
        expect(root!.hasAttribute('data-nowo-ui-context-menu-source')).toBe(true);
        expect(card.querySelector('[data-nowo-task-menu-lazy]')).toBeNull();
        card.dispatchEvent(new Event('pointerover', { bubbles: true }));
        card.dispatchEvent(new KeyboardEvent('keydown', { key: 'F10', shiftKey: true, bubbles: true }));
        expect(card.querySelector('details.nowo-task-menu')).toBe(root);
        expect(card.querySelectorAll('details.nowo-task-menu').length).toBe(1);
    });

    it('opens from the keyboard on the toggle and focuses the first entry', () => {
        installSharedMenus(document);
        const card = document.querySelector<HTMLElement>('.card')!;
        const toggle = card.querySelector<HTMLElement>('.nowo-task-menu__toggle')!;
        const key = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
        toggle.dispatchEvent(key);
        expect(key.defaultPrevented).toBe(true);
        const root = card.querySelector<HTMLDetailsElement>('details.nowo-task-menu')!;
        expect(root.open).toBe(true);
        expect(document.activeElement).toBe(card.querySelector('[data-nowo-task-menu="open"]'));
    });

    it('moves the focus to the built toggle, and opens on a click no pointer announced', () => {
        installSharedMenus(document);
        const [first, second] = [...document.querySelectorAll<HTMLElement>('.card')];
        first.querySelector('.nowo-task-menu__toggle')!.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
        expect(document.activeElement).toBe(first.querySelector('summary'));
        expect(first.querySelector<HTMLDetailsElement>('details.nowo-task-menu')!.open).toBe(false);
        const click = new MouseEvent('click', { bubbles: true, cancelable: true });
        second.querySelector('.nowo-task-menu__toggle')!.dispatchEvent(click);
        expect(click.defaultPrevented).toBe(true);
        expect(second.querySelector<HTMLDetailsElement>('details.nowo-task-menu')!.open).toBe(true);
        expect(document.activeElement).toBe(second.querySelector('summary'));
        // Another key on the toggle of a third card builds its menu without opening it.
        document.querySelector('ul')!.insertAdjacentHTML('beforeend', lazyCard('t3', 'e,s', 'T3', ''));
        const third = document.querySelectorAll<HTMLElement>('.card')[2];
        const tab = new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true });
        third.querySelector('.nowo-task-menu__toggle')!.dispatchEvent(tab);
        expect(tab.defaultPrevented).toBe(false);
        expect(third.querySelector<HTMLDetailsElement>('details.nowo-task-menu')!.open).toBe(false);
        expect(third.querySelectorAll('button[value^="t3|status:"]').length).toBe(2);
    });

    it('upgrades a lone toggle root and a popover menu, and leaves the link without the template', () => {
        document.body.innerHTML = `<template id="nowo-task-menu-items"><div data-nowo-ui-popover-menu><button data-nowo-ui-popover-trigger>⋮</button><ul class="nowo-task-menu__panel"><li><a href="/task/__TASK__">Open</a></li></ul></div></template>
            <div class="nowo-task-menu" data-nowo-task-menu-lazy="t9"><a class="nowo-task-menu__toggle" href="/task/t9">⋮</a></div>`;
        installSharedMenus(document);
        const click = new MouseEvent('click', { bubbles: true, cancelable: true });
        document.querySelector('.nowo-task-menu__toggle')!.dispatchEvent(click);
        expect(document.querySelector('[data-nowo-ui-popover-menu] a')!.getAttribute('href')).toBe('/task/t9');
        expect(document.activeElement).toBe(document.querySelector('[data-nowo-ui-popover-trigger]'));

        // A pointer over the root (not its toggle) builds without focusing; a template without toggle or entries still opens.
        document.body.innerHTML = `<template id="nowo-task-menu-items"><div class="bare"><ul class="nowo-task-menu__panel"></ul></div></template>
            <div class="nowo-task-menu" data-nowo-task-menu-lazy="t7"><a class="nowo-task-menu__toggle" href="/task/t7">⋮</a></div>
            <div class="nowo-task-menu" data-nowo-task-menu-lazy="t8"><span class="pad">.</span><a class="nowo-task-menu__toggle" href="/task/t8">⋮</a></div>`;
        document.querySelector('[data-nowo-task-menu-lazy="t8"] .pad')!.dispatchEvent(new Event('pointerover', { bubbles: true }));
        document.querySelector('[data-nowo-task-menu-lazy="t7"] a')!.dispatchEvent(new Event('pointerover', { bubbles: true }));
        expect(document.querySelectorAll('.bare').length).toBe(2);
        document.body.insertAdjacentHTML('beforeend', '<div class="nowo-task-menu" data-nowo-task-menu-lazy="t6"><a class="nowo-task-menu__toggle" href="/task/t6">⋮</a></div>');
        const enter = new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true, cancelable: true });
        document.querySelector('[data-nowo-task-menu-lazy="t6"] a')!.dispatchEvent(enter);
        expect(enter.defaultPrevented).toBe(true);
        expect(document.querySelectorAll('.bare').length).toBe(3);

        document.body.innerHTML = `<template id="nowo-task-menu-items"></template>${lazyCard('t4', 'e')}`;
        document.querySelector('.card')!.dispatchEvent(new Event('pointerover', { bubbles: true }));
        expect(document.querySelector('[data-nowo-task-menu-lazy]')).not.toBeNull();
        document.body.innerHTML = lazyCard('t5', 'e');
        expect(buildLazyMenu(document.querySelector<HTMLElement>('[data-nowo-task-menu-lazy]')!, document)).toBeNull();
        expect(document.querySelector('a.nowo-task-menu__toggle')!.getAttribute('href')).toBe('/task/t5');
    });

    it('gives each copy its own top-layer panel and opens it (TB-ROW-MENU-TOP-LAYER, 3.35.0)', () => {
        document.body.innerHTML = `<template id="nowo-task-menu-items"><div class="nowo-ui-menu nowo-ui-menu--popover nowo-task-menu" data-nowo-ui-popover-menu id="nowo-task-menu-__TASK__"><button type="button" class="nowo-task-menu__toggle" popovertarget="nowo-task-menu-__TASK__-panel" data-nowo-ui-popover-trigger>⋮</button><div class="nowo-ui-popover" id="nowo-task-menu-__TASK__-panel" popover data-nowo-ui-popover-panel><ul class="nowo-task-menu__panel"><li><a href="/task/__TASK__">Open</a></li></ul></div></div></template>
            <div class="nowo-task-menu" data-nowo-task-menu-lazy="a1"><a class="nowo-task-menu__toggle" href="/task/a1">⋮</a></div>
            <div class="nowo-task-menu" data-nowo-task-menu-lazy="a2"><a class="nowo-task-menu__toggle" href="/task/a2">⋮</a></div>`;
        const shown: string[] = [];
        const proto = HTMLElement.prototype as unknown as { showPopover?: () => void };
        const before = proto.showPopover;
        proto.showPopover = function (this: HTMLElement): void {
            shown.push(this.id);
        };
        try {
            installSharedMenus(document);
            document.querySelector('[data-nowo-task-menu-lazy="a2"] .nowo-task-menu__toggle')!.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
            document.querySelector('[data-nowo-task-menu-lazy="a1"] .nowo-task-menu__toggle')!.dispatchEvent(new Event('pointerover', { bubbles: true }));
        } finally {
            proto.showPopover = before;
        }
        // The panel is a [popover] (the browser top layer, never clipped by the table scroller), one id per task.
        const panels = [...document.querySelectorAll<HTMLElement>('[data-nowo-ui-popover-panel]')];
        expect(panels.map((panel) => panel.id)).toEqual(['nowo-task-menu-a1-panel', 'nowo-task-menu-a2-panel']);
        expect(panels.every((panel) => panel.hasAttribute('popover'))).toBe(true);
        expect(document.querySelector('#nowo-task-menu-a2 [data-nowo-ui-popover-trigger]')!.getAttribute('popovertarget')).toBe('nowo-task-menu-a2-panel');
        expect([...new Set(shown)]).toEqual(['nowo-task-menu-a2-panel']);
    });

    it('opens a popover panel only when it can and it is closed', () => {
        document.body.innerHTML = '<div id="m"><div data-nowo-ui-popover-panel popover></div></div><details id="d"></details>';
        expect(openPopoverPanel(document.getElementById('d')!)).toBe(false);
        const panel = document.querySelector<HTMLElement>('[data-nowo-ui-popover-panel]')!;
        expect(openPopoverPanel(document.getElementById('m')!)).toBe(false); // no Popover API (jsdom)
        const calls: string[] = [];
        Object.assign(panel, { showPopover: (): void => { calls.push('show'); } });
        expect(openPopoverPanel(document.getElementById('m')!)).toBe(true);
        Object.assign(panel, { matches: (selector: string): boolean => selector === ':popover-open' });
        expect(openPopoverPanel(document.getElementById('m')!)).toBe(false);
        expect(calls).toEqual(['show']);
    });
});
