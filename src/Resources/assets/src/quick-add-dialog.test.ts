// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { Application } from '@hotwired/stimulus';
import QuickAddController from './quick-add-controller';

let app: Application | null = null;

/** Since 3.33.0 (TB-HEADER-FORM): the quick add of a column whose create requires fields opens the Add task dialog. */
async function mount(options: { dialog: boolean; shell: boolean }): Promise<{ form: HTMLFormElement; input: HTMLTextAreaElement; opener: HTMLButtonElement | null; hint: HTMLElement }> {
    const url = options.dialog ? ' data-q-dialog-url-value="/tools/task-board/board/b/task/new?column=c"' : '';
    document.body.innerHTML = `
        ${options.shell ? '<dialog id="nowo-task-board-add-task-modal"></dialog>' : ''}
        <form data-controller="q" data-action="submit->q#submit" data-q-column-value="c" data-q-count-label-value="Enter adds %count% tasks"${url}>
            <textarea data-q-target="input" data-action="keydown->q#keydown input->q#count"></textarea>
            <button type="submit">Add</button>
            <span data-q-target="hint">Hint</span>
            ${options.dialog ? '<button type="button" hidden data-q-target="dialogOpener" data-nowo-ui-dialog-open="nowo-task-board-add-task-modal" data-nowo-ui-dialog-src="/tools/task-board/board/b/task/new?column=c"></button>' : ''}
        </form>`;
    app = Application.start();
    app.register('q', QuickAddController);
    await new Promise((done) => setTimeout(done, 0));

    return {
        form: document.querySelector('form') as HTMLFormElement,
        input: document.querySelector('textarea') as HTMLTextAreaElement,
        opener: document.querySelector('[data-q-target="dialogOpener"]'),
        hint: document.querySelector('[data-q-target="hint"]') as HTMLElement,
    };
}

function enter(input: HTMLTextAreaElement): KeyboardEvent {
    const event = new KeyboardEvent('keydown', { key: 'Enter', cancelable: true, bubbles: true });
    input.dispatchEvent(event);

    return event;
}

describe('quick add into a column that requires fields', () => {
    afterEach(() => {
        app?.stop();
        app = null;
        vi.restoreAllMocks();
    });

    it('opens the dialog with the first line; the other lines stay in the box', async () => {
        const { form, input, opener, hint } = await mount({ dialog: true, shell: true });
        form.requestSubmit = vi.fn();
        const clicks = vi.fn();
        opener?.addEventListener('click', clicks);
        input.value = 'First task\nSecond\nThird';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        expect(hint.textContent).toBe('Hint');

        expect(enter(input).defaultPrevented).toBe(true);
        expect(form.requestSubmit).not.toHaveBeenCalled();
        expect(clicks).toHaveBeenCalledTimes(1);
        expect(opener?.getAttribute('data-nowo-ui-dialog-src')).toBe('/tools/task-board/board/b/task/new?column=c&taskTitle=First+task');
        expect(input.value).toBe('Second\nThird');
    });

    it('opens the dialog from the button instead of posting', async () => {
        const { form, input, opener } = await mount({ dialog: true, shell: true });
        const clicks = vi.fn();
        opener?.addEventListener('click', clicks);
        input.value = 'Only';
        const submit = new Event('submit', { cancelable: true, bubbles: true });
        form.dispatchEvent(submit);
        expect(submit.defaultPrevented).toBe(true);
        expect(clicks).toHaveBeenCalledTimes(1);
        expect(input.value).toBe('');
    });

    it('goes to the full Add task page where the page has no dialog shell (the list)', async () => {
        const assign = vi.fn();
        vi.spyOn(window, 'location', 'get').mockReturnValue({ ...window.location, origin: 'http://localhost', assign } as Location);
        const { input } = await mount({ dialog: true, shell: false });
        input.value = 'Task';
        enter(input);
        expect(assign).toHaveBeenCalledWith('/tools/task-board/board/b/task/new?column=c&taskTitle=Task');
    });

    it('keeps the 3.32 behaviour in a column without requirements', async () => {
        const { form, input, hint } = await mount({ dialog: false, shell: true });
        form.requestSubmit = vi.fn();
        input.value = 'One\nTwo';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        expect(hint.textContent).toBe('Enter adds 2 tasks');
        enter(input);
        expect(form.requestSubmit).toHaveBeenCalledTimes(1);
        const submit = new Event('submit', { cancelable: true, bubbles: true });
        form.dispatchEvent(submit);
        expect(submit.defaultPrevented).toBe(false);
    });

    it('sends nothing for an empty box', async () => {
        const { input, opener } = await mount({ dialog: true, shell: true });
        const clicks = vi.fn();
        opener?.addEventListener('click', clicks);
        input.value = '   ';
        enter(input);
        expect(clicks).not.toHaveBeenCalled();
    });
});
