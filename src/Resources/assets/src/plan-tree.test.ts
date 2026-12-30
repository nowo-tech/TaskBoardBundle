import { afterEach, describe, expect, it, vi } from 'vitest';
import { FRAGMENT_HEADER, MAX_OPEN, ancestorsOf, countTicked, cover, fetchLevel, groupOf, hasRoom, setAll, summaryText, toggleLevel, trimOpened, withOpened, type Fetcher } from './plan-tree';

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
        expect(withOpened('a,b', 'a', true), 'an id already there keeps its place').toBe('a,b');
        expect(withOpened('a,b', 'c', true)).toBe('a,b,c');
        expect(withOpened('a,b', 'a', false)).toBe('b');
    });
});

/** A space s:1 holding folders f:1..f:n (each a chevron and a group), and a second space s:2 closed. */
function deep(count: number): { form: HTMLFormElement; opened: HTMLInputElement; chevron: (id: string) => HTMLButtonElement; group: (id: string) => HTMLElement } {
    const folders = Array.from({ length: count }, (_, i) => {
        const id = `f:${i + 1}`;

        return `<li><button type="submit" name="open" value="${id}" aria-controls="g-${i + 1}" aria-expanded="true">›</button>
            <ul id="g-${i + 1}" data-loaded="1"><li><input type="checkbox" class="nowo-task-plan-tree__check" value="L${i + 1}"></li></ul></li>`;
    }).join('');
    document.body.innerHTML = `
        <form action="/plan/step/tree" method="post">
            <input type="hidden" value="s:1,${Array.from({ length: count }, (_, i) => `f:${i + 1}`).join(',')}">
            <button type="submit" name="open" value="s:1" aria-controls="g-s1" aria-expanded="true">›</button>
            <ul id="g-s1" data-loaded="1">${folders}</ul>
        </form>`;
    const form = document.querySelector('form') as HTMLFormElement;
    const chevron = (id: string): HTMLButtonElement => Array.from(form.querySelectorAll<HTMLButtonElement>('button')).find((b) => b.value === id) as HTMLButtonElement;

    return { form, opened: form.querySelector('input[type="hidden"]') as HTMLInputElement, chevron, group: (id: string) => groupOf(chevron(id)) as HTMLElement };
}

describe('plan tree: the bound on read levels (audit ZPY-v L1)', () => {
    it('keeps the space above every kept folder and drops a closed, unticked folder first', () => {
        const { form, opened, chevron, group } = deep(MAX_OPEN);
        expect(opened.value.split(',')).toHaveLength(MAX_OPEN + 1);
        group('f:2').hidden = true;
        (group('f:1').querySelector('input') as HTMLInputElement).checked = true;
        expect(trimOpened(form, opened, chevron(`f:${MAX_OPEN}`))).toEqual(['f:2']);
        expect(opened.value.startsWith('s:1,f:1,f:3')).toBe(true);
        expect(group('f:2').dataset.loaded).toBeUndefined();
        expect(group('f:2').children).toHaveLength(0);
        expect(chevron('f:2').getAttribute('aria-expanded')).toBe('false');
        expect(trimOpened(form, opened, chevron('f:3'))).toEqual([]);
    });

    it('then the oldest unticked folder, never a ticked one nor an ancestor; an id without chevron goes first', () => {
        const { form, opened, chevron, group } = deep(3);
        (group('f:1').querySelector('input') as HTMLInputElement).checked = true;
        expect(trimOpened(form, opened, chevron('f:3'), 3)).toEqual(['f:2']);
        expect(opened.value).toBe('s:1,f:1,f:3');
        (group('f:3').querySelector('input') as HTMLInputElement).checked = true;
        expect(trimOpened(form, opened, chevron('f:3'), 2), 'audit ZPY-v2 L2: f:1 holds a tick').toEqual([]);
        expect(opened.value).toBe('s:1,f:1,f:3');
        expect(trimOpened(form, opened, chevron('f:3'), 1), 'the space holds the kept folder').toEqual([]);
        opened.value = 'gone,s:1,f:3';
        expect(trimOpened(form, opened, chevron('f:3'), 2)).toEqual(['gone']);
    });
});

describe('plan tree: no room without dropping a tick (audit ZPY-v2 L2)', () => {
    it('has room below the bound, or when an unticked level may go', () => {
        const { form, opened, chevron, group } = deep(3);
        opened.value = 's:1,f:1,f:2';
        expect(hasRoom(form, opened, chevron('f:3'), 4)).toBe(true);
        expect(hasRoom(form, opened, chevron('f:3'), 3), 'f:1 or f:2 may go').toBe(true);
        (group('f:1').querySelector('input') as HTMLInputElement).checked = true;
        (group('f:2').querySelector('input') as HTMLInputElement).checked = true;
        expect(hasRoom(form, opened, chevron('f:3'), 3)).toBe(false);
        expect(hasRoom(form, opened, chevron('f:2'), 3), 'a level read already takes no room').toBe(true);
    });

    it('lets a level go whose boxes are only covered, not one that holds a tick of its own under them (3.35.1)', () => {
        const { form, opened, chevron, group } = deep(3);
        opened.value = 's:1,f:1,f:2';
        const covered = (id: string, own: string): void => {
            const box = group(id).querySelector('input') as HTMLInputElement;
            box.checked = true;
            box.dataset.own = own;
        };
        covered('f:1', '1');
        covered('f:2', '1');
        expect(hasRoom(form, opened, chevron('f:3'), 3)).toBe(false);
        covered('f:2', '0');
        expect(hasRoom(form, opened, chevron('f:3'), 3)).toBe(true);
    });

    it('asks the server (the plain submit) instead of fetching when there is no room', async () => {
        const { form, opened, chevron, group } = deep(MAX_OPEN);
        opened.value = ['s:1', ...Array.from({ length: MAX_OPEN - 1 }, (_, i) => `f:${i + 1}`)].join(',');
        for (let i = 1; i < MAX_OPEN; ++i) {
            (group(`f:${i}`).querySelector('input') as HTMLInputElement).checked = true;
        }
        const last = chevron(`f:${MAX_OPEN}`);
        last.setAttribute('aria-expanded', 'false');
        group(`f:${MAX_OPEN}`).dataset.loaded = '0';
        const submit = vi.spyOn(form, 'requestSubmit').mockImplementation(() => undefined);
        const fetcher = vi.fn<Fetcher>(async () => level('<p>x</p>'));
        await toggleLevel(form, last, opened, null, texts, fetcher);
        expect(fetcher).not.toHaveBeenCalled();
        expect(submit).toHaveBeenCalledWith(last);
        expect(opened.value.split(',')).toHaveLength(MAX_OPEN);
        expect(group('f:1').querySelector('input:checked')).not.toBeNull();
    });
});

describe('plan tree: the ancestors of a level (audit ZPY-v2 L1)', () => {
    it('lists the chevrons whose groups hold the level, top first', async () => {
        const { form, chevron } = deep(3);
        expect(ancestorsOf(form, chevron('s:1'))).toEqual([]);
        expect(ancestorsOf(form, chevron('f:2'))).toEqual(['s:1']);
        const fetcher = vi.fn<Fetcher>(async () => level('<p>x</p>'));
        await fetchLevel(form, chevron('f:2'), fetcher);
        expect((fetcher.mock.calls[0][1].body as FormData).get('path')).toBe('s:1');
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

describe('plan tree: a ticked space or folder covers what is under it (3.35.1)', () => {
    const row = (id: string, ticked: boolean, children = ''): string => `
        <li class="nowo-task-plan-tree__node"><div class="nowo-task-plan-tree__row">
            <input type="checkbox" class="nowo-task-plan-tree__check" data-type="${id.startsWith('f') ? 'folder' : 'list'}" value="${id}"${ticked ? ' checked' : ''}>
            <span class="nowo-task-plan-tree__included" hidden>included</span></div><ul>${children}</ul></li>`;
    const tree = (): { root: HTMLElement; box: (id: string) => HTMLInputElement; included: (id: string) => boolean } => {
        document.body.innerHTML = `<ul id="tree">${row('f1', false, row('L1', true) + row('L2', false) + row('f2', false, row('L3', false)))}</ul>`;
        const root = document.getElementById('tree') as HTMLElement;
        const box = (id: string): HTMLInputElement => root.querySelector(`input[value="${id}"]`) as HTMLInputElement;

        return { root, box, included: (id) => !(box(id).nextElementSibling as HTMLElement).hidden };
    };

    it('shows them ticked, disabled and "included", and counts and posts only the folder', () => {
        const { root, box, included } = tree();
        cover(root);
        expect([box('L1').checked, box('L1').disabled]).toEqual([true, false]);

        box('f1').checked = true;
        cover(root);
        expect(['L1', 'L2', 'f2', 'L3'].map((id) => [box(id).checked, box(id).disabled, included(id)])).toEqual(Array(4).fill([true, true, true]));
        expect(included('f1')).toBe(false);
        expect(countTicked(root)).toEqual({ space: 0, folder: 1, list: 0 });
    });

    it('gives each one its own tick back: nobody has to untick what they did not tick', () => {
        const { root, box, included } = tree();
        box('f1').checked = true;
        cover(root);
        cover(root);
        box('f1').checked = false;
        cover(root);
        expect(['L1', 'L2', 'f2', 'L3'].map((id) => [box(id).checked, box(id).disabled, included(id)])).toEqual([
            [true, false, false], [false, false, false], [false, false, false], [false, false, false],
        ]);
    });

    it('keeps "select all / none" of a covered box for later', () => {
        const { root, box } = tree();
        box('f1').checked = true;
        cover(root);
        expect(setAll(root, false)).toBe(1);
        cover(root);
        expect(['f1', 'L1', 'L2'].map((id) => box(id).checked)).toEqual([false, false, false]);
    });

    it('keeps a tick made by "select all" under a covered node, and a level holding a covered tick', () => {
        const { root, box } = tree();
        root.querySelectorAll('.nowo-task-plan-tree__included').forEach((word) => word.remove());
        box('f1').checked = true;
        cover(root);
        expect(setAll(root, true)).toBe(0);
        box('f1').checked = false;
        cover(root);
        expect(['L1', 'L2', 'f2', 'L3'].map((id) => box(id).checked)).toEqual([true, true, true, true]);
    });

    it('leaves a node without a box alone', () => {
        document.body.innerHTML = '<ul><li class="nowo-task-plan-tree__node"><div class="nowo-task-plan-tree__row"></div></li></ul>';
        expect(() => cover(document.body)).not.toThrow();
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
        expect(body.get('path'), 'a top-level chevron has no ancestors').toBe('');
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

    it('keeps the order of opened when a parent is closed and opened again (audit ZPY-v M1)', async () => {
        const { form, button, opened } = page('1', 'true');
        opened.value = 'f:7,f:9';
        await toggleLevel(form, button, opened, null, texts, async () => level(''));
        await toggleLevel(form, button, opened, null, texts, async () => level(''));
        expect(opened.value).toBe('f:7,f:9');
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
