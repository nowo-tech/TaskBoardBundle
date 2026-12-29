import { describe, expect, it } from 'vitest';
import { moveUrlOf } from './move-url';

describe('move URL (3.34.0)', () => {
    const board = document.createElement('div');
    board.setAttribute('data-nowo-task-board-move-url-template', '/task/__TASK__/move');

    function card(attrs: Record<string, string>): HTMLElement {
        const el = document.createElement('li');
        Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
        return el;
    }

    it('fills the board template with the card id', () => {
        expect(moveUrlOf(card({ 'data-task-id': 'a b' }), board)).toBe('/task/a%20b/move');
    });

    it('keeps a card data-move-url (a host card template)', () => {
        expect(moveUrlOf(card({ 'data-task-id': '1', 'data-move-url': '/own' }), board)).toBe('/own');
    });

    it('is empty without a template or a card id', () => {
        expect(moveUrlOf(card({ 'data-task-id': '1' }), document.createElement('div'))).toBe('');
        expect(moveUrlOf(card({}), board)).toBe('');
    });
});
