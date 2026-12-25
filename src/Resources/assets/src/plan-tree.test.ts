import { afterEach, describe, expect, it, vi } from 'vitest';
import { FRAGMENT_HEADER, countTicked, fetchLevel, groupOf, setAll, summaryText, toggleLevel, withOpened, type Fetcher } from './plan-tree';

function level(body: string, status = 200, marked = true): Response {
    return new Response(body, { status, headers: marked ? { [FRAGMENT_HEADER]: 'level' } : {} });
}

const forms = {
    space: { one: '%count% space', other: '%count% spaces' },
    folder: { one: '%count% folder', other: '%count% folders' },
    list: { one: '%count% list', other: '%count% lists' },
};
const texts = { loading: 'Loading…', loaded: 'Loaded: %name%.' };

function page(loaded = '0', expanded = 'false'): { form: HTMLFormElement; button: HTMLButtonElement; group: HTMLElement; opened: HTMLInputElement; status: HTMLElement } {
    document.body.innerHTML = `
        <form action="/plan/step/tree" method="post">
            <input type="hidden" name="task_board_import_plan[opened]" value="s:1">
            <button type="submit" name="open" value="f:7" aria-controls="g-f-7" aria-expanded="${expanded}" data-label="Folder 7">›</button>
            <input type="checkbox" class="nowo-task-plan-tree__check" data-type="folder" name="task_board_import_plan[containers][c_f_7]" value="f:7" checked>
            <input type="checkbox" class="nowo-task-plan-tree__check" data-type="list" value="L1">
            <input type="checkbox" class="nowo-task-plan-tree__check" data-type="list" value="L2" disabled>
            <input type="checkbox" class="nowo-task-plan-tree__check" data-type="other" value="x" checked>
            <input type="checkbox" class="nowo-task-plan-tree__check" value="y" checked>
            <div id="g-f-7" data-loaded="${loaded}" aria-busy="false" hidden><p>old</p></div>
            <p role="status"></p>
        </form>`;
    const form = document.querySelector('form') as HTMLFormElement;

    return {
        form,
        button: form.querySelector('button') as HTMLButtonElement,
        group: document.getElementById('g-f-7') as HTMLElement,
        opened: form.querySelector('input[type="hidden"]') as HTMLInputElement,
        status: form.querySelector('[role="status"]') as HTMLElement,
    };
}

afterEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

describe('plan tree: the summary', () => {
    it('counts the ticked boxes per known type', () => {
        const { form } = page();
        expect(countTicked(form)).toEqual({ space: 0, folder: 1, list: 0 });
    });

    it('says nothing yet, or the plural forms of the page language', () => {
        expect(summaryText({ space: 0, folder: 0, list: 0 }, { none: 'None.', selected: 'Selected: %items%', forms })).toBe('None.');
        expect(summaryText({ space: 1, folder: 2, list: 0 }, { none: 'None.', selected: 'Selected: %items%', forms, locale: 'en' })).toBe('Selected: 1 space, 2 folders');
    });
});

describe('plan tree: the opened list', () => {
    it('adds once and removes, keeping the order', () => {
        expect(withOpened('', 'a', true)).toBe('a');
        expect(withOpened('a,b', 'a', true)).toBe('b,a');
        expect(withOpened('a,b', 'a', false)).toBe('b');
    });
});

describe('plan tree: select all / none', () => {
    it('changes the enabled boxes only', () => {
        const { form } = page();
        expect(setAll(form, true)).toBe(1);
        expect(setAll(form, false)).toBe(4);
        expect(setAll(form, false)).toBe(0);
    });
});

describe('plan tree: a level', () => {
    it('finds the group the chevron controls', () => {
        const { button, group } = page();
        expect(groupOf(button)).toBe(group);
        button.removeAttribute('aria-controls');
        expect(groupOf(button)).toBeNull();
    });

    it('posts the step with the chevron and the marker', async () => {
        const { form, button } = page();
        const fetcher = vi.fn<Fetcher>(async () => level('<ul></ul>'));
        await expect(fetchLevel(form, button, fetcher)).resolves.toBe('<ul></ul>');
        const [url, init] = fetcher.mock.calls[0];
        expect(url).toContain('/plan/step/tree');
        const body = init.body as FormData;
        expect(body.get('open')).toBe('f:7');
        expect(body.get('fragment')).toBe('level');
        expect(body.get('task_board_import_plan[opened]')).toBe('s:1');
        await expect(fetchLevel(form, button, async () => level('', 422))).rejects.toThrow('level 422');
    });

    it('loads a new level into its group, then only shows and hides it', async () => {
        const { form, button, group, opened, status } = page();
        const fetcher = vi.fn<Fetcher>(async () => level('<ul class="child"><li>L9</li></ul><script>window.bad = 1</script>'));
        await toggleLevel(form, button, opened, status, texts, fetcher);
        expect(group.hidden).toBe(false);
        expect(group.querySelector('.child')?.textContent).toBe('L9');
        expect(group.dataset.loaded).toBe('1');
        expect(group.getAttribute('aria-busy')).toBe('false');
        expect(button.getAttribute('aria-expanded')).toBe('true');
        expect(opened.value).toBe('s:1,f:7');
        expect(status.textContent).toBe('Loaded: Folder 7.');
        expect((window as unknown as { bad?: number }).bad).toBeUndefined();

        await toggleLevel(form, button, opened, status, texts, fetcher);
        expect(group.hidden).toBe(true);
        expect(button.getAttribute('aria-expanded')).toBe('false');
        expect(opened.value, 'a level read once stays in opened when closed (its ticks are kept)').toBe('s:1,f:7');

        await toggleLevel(form, button, opened, null, texts, fetcher);
        expect(group.hidden).toBe(false);
        expect(opened.value).toBe('s:1,f:7');
        expect(fetcher).toHaveBeenCalledTimes(1);
    });

    it('works without the opened field, the status or a label', async () => {
        const { form, button, group } = page();
        delete button.dataset.label;
        await toggleLevel(form, button, null, null, texts, async () => level('<p>x</p>'));
        expect(group.hidden).toBe(false);
        const status = document.createElement('p');
        const again = page();
        delete again.button.dataset.label;
        await toggleLevel(again.form, again.button, null, status, texts, async () => level('<p>x</p>'));
        expect(status.textContent).toBe('Loaded: .');
    });

    it('says the name as it is, even with replacement patterns', async () => {
        const { form, button, status } = page();
        button.dataset.label = 'A $& B $1';
        await toggleLevel(form, button, null, status, texts, async () => level('<p>x</p>'));
        expect(status.textContent).toBe('Loaded: A $& B $1.');
    });

    it('takes a redirect or an unmarked answer for a failure (an expired session sends the login page)', async () => {
        const { form, button, group } = page();
        const submit = vi.spyOn(form, 'requestSubmit').mockImplementation(() => undefined);
        await toggleLevel(form, button, null, null, texts, async () => level('<form>login</form>', 200, false));
        expect(submit).toHaveBeenCalledTimes(1);
        const redirected = level('<form>login</form>');
        Object.defineProperty(redirected, 'redirected', { value: true });
        await toggleLevel(form, button, null, null, texts, async () => redirected);
        expect(submit).toHaveBeenCalledTimes(2);
        expect(group.querySelector('form')).toBeNull();
    });

    it('falls back to the plain submit when the level cannot be read or has no group', async () => {
        const { form, button, group, status } = page();
        const submit = vi.spyOn(form, 'requestSubmit').mockImplementation(() => undefined);
        await toggleLevel(form, button, null, status, texts, async () => level('', 500));
        expect(submit).toHaveBeenCalledWith(button);
        expect(group.hidden).toBe(true);
        expect(status.textContent).toBe('');
        expect(group.getAttribute('aria-busy')).toBe('false');

        await toggleLevel(form, button, null, null, texts, async () => {
            throw new Error('offline');
        });
        expect(submit).toHaveBeenCalledTimes(2);

        button.removeAttribute('aria-controls');
        await toggleLevel(form, button, null, null, texts, async () => level(''));
        expect(submit).toHaveBeenCalledTimes(3);
    });
});
