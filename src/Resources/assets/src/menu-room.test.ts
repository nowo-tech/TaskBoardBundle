// @vitest-environment jsdom
import { afterEach, beforeAll, describe, expect, it } from 'vitest';
import { MENU_ROOM, installMenuRoom, menuRoom } from './menu-room';

function open(panel: Element, newState = 'open'): void {
    panel.dispatchEvent(Object.assign(new Event('beforetoggle'), { newState }));
}

function room(selector: string): string {
    return (document.querySelector(selector) as HTMLElement).style.getPropertyValue(MENU_ROOM);
}

describe('the room of a menu (TB-ROW-MENU-TOP-LAYER)', () => {
    beforeAll(() => {
        installMenuRoom(document);
        window.innerHeight = 720;
    });
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('is the larger side of the button', () => {
        expect(menuRoom({ top: 374.2, bottom: 405.2 }, 720)).toBe(362);
        expect(menuRoom({ top: 100, bottom: 131 }, 720)).toBe(577);
        expect(menuRoom({ top: 680, bottom: 711 }, 720)).toBe(668);
    });

    it('is set on the panel before it opens', () => {
        document.body.innerHTML = '<div class="nowo-task-menu"><button data-nowo-ui-popover-trigger></button><div id="p" data-nowo-ui-popover-panel></div></div>';
        (document.querySelector('button') as HTMLElement).getBoundingClientRect = () => ({ top: 374, bottom: 405 }) as DOMRect;
        const panel = document.querySelector('#p') as HTMLElement;
        open(panel, 'closed');
        expect(room('#p')).toBe('');
        open(panel);
        expect(room('#p')).toBe('362px');
    });

    it('leaves other popovers, and a panel without its button, alone', () => {
        document.body.innerHTML = '<div><button data-nowo-ui-popover-trigger></button><div id="other" data-nowo-ui-popover-panel></div></div><div class="nowo-task-menu"><div id="alone" data-nowo-ui-popover-panel></div></div>';
        open(document.querySelector('#other') as Element);
        open(document.querySelector('#alone') as Element);
        document.dispatchEvent(Object.assign(new Event('beforetoggle'), { newState: 'open' }));
        expect(room('#other')).toBe('');
        expect(room('#alone')).toBe('');
    });
});
