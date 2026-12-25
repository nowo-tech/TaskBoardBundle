import { afterEach, describe, expect, it, vi } from 'vitest';
import { TRANSITION_DIALOG_ID, openTransitionDialog, transitionDialogUrl } from './transition-dialog';

const BASE = 'http://localhost/tools/task-board/board/b1';

describe('transitionDialogUrl', () => {
    it('keeps a same-origin URL as path and query', () => {
        expect(transitionDialogUrl({ dialogUrl: '/tools/task-board/task/t1/transition?columnId=c2&position=0' }, BASE)).toBe('/tools/task-board/task/t1/transition?columnId=c2&position=0');
        expect(transitionDialogUrl({ dialogUrl: 'http://localhost/x?y=1' }, BASE)).toBe('/x?y=1');
    });

    it('refuses another origin, a non-string, an empty or a malformed URL', () => {
        expect(transitionDialogUrl({ dialogUrl: 'https://evil.example/x' }, BASE)).toBeNull();
        expect(transitionDialogUrl({ dialogUrl: '//evil.example/x' }, BASE)).toBeNull();
        expect(transitionDialogUrl({ dialogUrl: 'javascript:alert(1)' }, BASE)).toBeNull();
        expect(transitionDialogUrl({ dialogUrl: '' }, BASE)).toBeNull();
        expect(transitionDialogUrl({ dialogUrl: 5 }, BASE)).toBeNull();
        expect(transitionDialogUrl({}, BASE)).toBeNull();
        expect(transitionDialogUrl(null, BASE)).toBeNull();
        expect(transitionDialogUrl('x', BASE)).toBeNull();
        expect(transitionDialogUrl({ dialogUrl: 'http://[' }, BASE)).toBeNull();
    });
});

describe('openTransitionDialog', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('opens the dialog through a temporary UiKit opener', () => {
        document.body.innerHTML = `<dialog id="${TRANSITION_DIALOG_ID}"></dialog>`;
        const clicked: HTMLElement[] = [];
        document.addEventListener('click', (event) => {
            clicked.push(event.target as HTMLElement);
            event.preventDefault();
        });
        const navigate = vi.fn();

        expect(openTransitionDialog(document, { dialogUrl: '/t/1/transition?columnId=c' }, navigate)).toBe(true);
        expect(navigate).not.toHaveBeenCalled();
        expect(clicked).toHaveLength(1);
        expect(clicked[0].getAttribute('data-nowo-ui-dialog-open')).toBe(TRANSITION_DIALOG_ID);
        expect(clicked[0].getAttribute('data-nowo-ui-dialog-src')).toBe('/t/1/transition?columnId=c');
        expect(clicked[0].hasAttribute('data-nowo-ui-dialog-form')).toBe(true);
        expect(document.querySelector('[data-nowo-ui-dialog-open]')).toBeNull();
    });

    it('goes to the page of the form without the dialog shell', () => {
        const navigate = vi.fn();

        expect(openTransitionDialog(document, { dialogUrl: '/t/1/transition?columnId=c' }, navigate)).toBe(true);
        expect(navigate).toHaveBeenCalledWith('/t/1/transition?columnId=c');
    });

    it('opens nothing for another origin', () => {
        const navigate = vi.fn();

        expect(openTransitionDialog(document, { dialogUrl: 'https://evil.example/' }, navigate)).toBe(false);
        expect(navigate).not.toHaveBeenCalled();
    });
});
