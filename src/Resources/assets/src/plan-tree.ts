/**
 * Unreleased (import-plan wizard §3/§4): the Lists step's tree. Without script every chevron is a submit button (the
 * page comes back with that level open). With script the same POST carries `fragment=level` and only the level comes
 * back; it is swapped into its group, the hidden `opened` list follows (a level read once stays in it), and a polite
 * status says what was loaded. A failed fetch, a redirect or an answer without the fragment header falls back to the
 * plain submit. The summary ("Selected: 2 folders, 1 list") follows every tick.
 */

export type NodeType = 'space' | 'folder' | 'list';

export type PluralForms = Record<NodeType, { one: string; other: string }>;

export interface SummaryTexts {
    none: string;
    selected: string;
    forms: PluralForms;
    locale?: string;
}

export interface TreeTexts {
    loading: string;
    loaded: string;
}

export type Fetcher = (url: string, init: RequestInit) => Promise<Response>;

const TYPES: NodeType[] = ['space', 'folder', 'list'];
const CHECK = '.nowo-task-plan-tree__check';

/** Since 3.35.1: a box whose space or folder is ticked: it is included, not a choice of its own. */
const isCovered = (box: HTMLInputElement): boolean => box.dataset.own !== undefined;

/** Since 3.35.1: whether the person ticked the box (a covered one keeps its own tick aside). */
const isOwn = (box: HTMLInputElement): boolean => (isCovered(box) ? box.dataset.own === '1' : box.checked);

/**
 * Since 3.35.1: a ticked space or folder covers what is under it: those boxes are shown ticked and disabled, with the
 * word "included", and are not posted. Unticked again, each one gets its own tick back.
 */
export function cover(root: ParentNode): void {
    root.querySelectorAll<HTMLElement>('.nowo-task-plan-tree__node').forEach((node) => {
        const box = node.querySelector<HTMLInputElement>(`:scope > .nowo-task-plan-tree__row ${CHECK}`);
        if (box === null) {
            return;
        }
        // Parents come first in the document, so theirs is settled.
        const parent = node.parentElement?.closest<HTMLElement>('.nowo-task-plan-tree__node')?.querySelector<HTMLInputElement>(`:scope > .nowo-task-plan-tree__row ${CHECK}`);
        const covered = parent?.checked === true;
        if (covered && !isCovered(box)) {
            box.dataset.own = box.checked ? '1' : '0';
            box.checked = true;
            box.disabled = true;
        } else if (!covered && isCovered(box)) {
            box.checked = box.dataset.own === '1';
            box.disabled = false;
            delete box.dataset.own;
        }
        const included = node.querySelector<HTMLElement>(':scope > .nowo-task-plan-tree__row .nowo-task-plan-tree__included');
        if (included !== null) {
            included.hidden = !covered;
        }
    });
}

/** The ticked boxes of the tree, per node type (since 3.35.1 without the covered ones). */
export function countTicked(root: ParentNode): Record<NodeType, number> {
    const counts: Record<NodeType, number> = { space: 0, folder: 0, list: 0 };
    root.querySelectorAll<HTMLInputElement>(CHECK).forEach((box) => {
        const type = box.dataset.type as NodeType | undefined;
        if (box.checked && !isCovered(box) && type !== undefined && TYPES.includes(type)) {
            counts[type] += 1;
        }
    });

    return counts;
}

/** "Selected: 2 folders, 1 list" (the plural form from the page's language), or the "nothing yet" text. */
export function summaryText(counts: Record<NodeType, number>, texts: SummaryTexts): string {
    const rules = new Intl.PluralRules(texts.locale);
    const parts = TYPES.filter((type) => counts[type] > 0).map((type) => {
        const form = rules.select(counts[type]) === 'one' ? 'one' : 'other';

        return texts.forms[type][form].replace('%count%', String(counts[type]));
    });

    return parts.length === 0 ? texts.none : texts.selected.replace('%items%', parts.join(', '));
}

/** The hidden comma list of opened levels, with `id` added or removed (order kept, no duplicates). */
export function withOpened(list: string, id: string, open: boolean): string {
    const ids = list.split(',').filter((value) => value !== '');
    if (open) {
        // Audit ZPY-v M1: an id already there keeps its place (a parent stays before the levels opened under it).
        return (ids.includes(id) ? ids : [...ids, id]).join(',');
    }

    return ids.filter((value) => value !== id).join(',');
}

/** How many levels the tree keeps read (the controller's MAX_OPEN). */
export const MAX_OPEN = 20;

/** The chevron of a level by its id, or null (compared as text: no selector escaping). */
function chevronOf(form: HTMLFormElement, id: string): HTMLButtonElement | null {
    return Array.from(form.querySelectorAll<HTMLButtonElement>('button[name="open"]')).find((button) => button.value === id) ?? null;
}

interface ReadLevel {
    id: string;
    button: HTMLButtonElement | null;
    group: HTMLElement | null;
}

const ticked = (group: HTMLElement | null): boolean => group !== null && Array.from(group.querySelectorAll<HTMLInputElement>(CHECK)).some(isOwn);

/**
 * The read level that may go to keep `keep`: no ancestor of another read level or of `keep`, and (audit ZPY-v2 L2)
 * none with a ticked box — a closed one first, then the oldest. Undefined when none may go.
 */
function evictable(form: HTMLFormElement, ids: string[], keep: HTMLButtonElement): ReadLevel | undefined {
    const levels: ReadLevel[] = ids.map((id) => {
        const button = chevronOf(form, id);

        return { id, button, group: button === null ? null : groupOf(button) };
    });
    const leaves = levels.filter(
        ({ id, group }) =>
            id !== keep.value &&
            (group === null ||
                (!group.contains(keep) && !levels.some((other) => other.id !== id && other.button !== null && group.contains(other.button)))),
    );

    return leaves.find(({ group }) => group === null || (group.hidden && !ticked(group))) ?? leaves.find(({ group }) => !ticked(group));
}

/**
 * Audit ZPY-v2 L2: whether `keep` can be opened within `max` read levels without dropping a ticked box. When it
 * cannot, the plain submit asks the server, which keeps the page as it is and says why.
 */
export function hasRoom(form: HTMLFormElement, opened: HTMLInputElement, keep: HTMLButtonElement, max: number = MAX_OPEN): boolean {
    const ids = withOpened(opened.value, keep.value, true)
        .split(',')
        .filter((value) => value !== '');

    return ids.length <= max || evictable(form, ids, keep) !== undefined;
}

/**
 * Audit ZPY-v L1: past MAX_OPEN read levels one goes that is no ancestor of another read level or of `keep` — first a
 * closed one with no ticked box, then the oldest with no ticked box. Audit ZPY-v2 L2: a level with a ticked box never
 * goes. Its boxes leave the form (the server would not accept them); opened again, it is read again. Returns the ids
 * that went.
 */
export function trimOpened(form: HTMLFormElement, opened: HTMLInputElement, keep: HTMLButtonElement, max: number = MAX_OPEN): string[] {
    const evicted: string[] = [];
    for (;;) {
        const ids = opened.value.split(',').filter((value) => value !== '');
        if (ids.length <= max) {
            return evicted;
        }
        const leaf = evictable(form, ids, keep);
        if (leaf === undefined) {
            return evicted;
        }
        opened.value = withOpened(opened.value, leaf.id, false);
        evicted.push(leaf.id);
        if (leaf.group !== null && leaf.button !== null) {
            leaf.group.replaceChildren();
            delete leaf.group.dataset.loaded;
            leaf.group.hidden = true;
            leaf.button.setAttribute('aria-expanded', 'false');
        }
    }
}

/** The level's group (the element the chevron controls), or null. */
export function groupOf(button: HTMLElement): HTMLElement | null {
    const id = button.getAttribute('aria-controls');

    return id === null ? null : button.ownerDocument.getElementById(id);
}

/**
 * Shows or hides a level. A level read once stays in `opened` when it is closed: its boxes are still in the form, and
 * the server only accepts ticks of the levels it is told were read (audit ZPY M2).
 */
function setOpen(button: HTMLElement, group: HTMLElement, open: boolean, opened: HTMLInputElement | null): void {
    group.hidden = !open;
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open && opened !== null) {
        opened.value = withOpened(opened.value, (button as HTMLButtonElement).value, true);
    }
}

/** The response header that marks the answer as a tree level (a login page or any other page is not one). */
export const FRAGMENT_HEADER = 'X-Nowo-Task-Plan-Fragment';

/**
 * Audit ZPY-v2 L1: the ids of the levels around a chevron, top first (each element holding it that a chevron of the
 * form controls).
 */
export function ancestorsOf(form: HTMLFormElement, button: HTMLButtonElement): string[] {
    const controls = new Map<string, string>();
    form.querySelectorAll<HTMLButtonElement>('button[name="open"]').forEach((chevron) => {
        const id = chevron.getAttribute('aria-controls');
        if (id !== null && chevron !== button) {
            controls.set(id, chevron.value);
        }
    });
    const ids: string[] = [];
    for (let node = button.parentElement; node !== null && node !== form; node = node.parentElement) {
        const id = node.id === '' ? undefined : controls.get(node.id);
        if (id !== undefined) {
            ids.unshift(id);
        }
    }

    return ids;
}

/**
 * The level as HTML: the step's own POST with the chevron's value, the fragment marker and (audit ZPY-v2 L1) the
 * level's ancestors, which the server reads first. Throws when refused.
 */
export async function fetchLevel(form: HTMLFormElement, button: HTMLButtonElement, fetcher: Fetcher): Promise<string> {
    const data = new FormData(form);
    data.set(button.name, button.value);
    data.set('fragment', 'level');
    data.set('path', ancestorsOf(form, button).join(','));
    const response = await fetcher(form.action, {
        method: 'POST',
        body: data,
        credentials: 'same-origin',
        headers: { Accept: 'text/html' },
    });
    // A redirect (an expired session sends the login page) or an answer without the marker is not a level.
    if (!response.ok || response.redirected || response.headers.get(FRAGMENT_HEADER) !== 'level') {
        throw new Error(`level ${response.status}`);
    }

    return response.text();
}

/**
 * Opens or closes a level. A level shown once is only shown or hidden again; a new one is fetched, parsed (no script
 * runs: DOMParser) and put into its group. A failure submits the form with the chevron, the no-script path.
 */
export async function toggleLevel(
    form: HTMLFormElement,
    button: HTMLButtonElement,
    opened: HTMLInputElement | null,
    status: HTMLElement | null,
    texts: TreeTexts,
    fetcher: Fetcher,
): Promise<void> {
    const group = groupOf(button);
    if (group === null) {
        form.requestSubmit(button);

        return;
    }
    if (button.getAttribute('aria-expanded') === 'true') {
        setOpen(button, group, false, opened);

        return;
    }
    if (group.dataset.loaded === '1') {
        setOpen(button, group, true, opened);

        return;
    }
    if (opened !== null && !hasRoom(form, opened, button)) {
        // Audit ZPY-v2 L2: opening it would drop a ticked box; the server's page keeps everything and says why.
        form.requestSubmit(button);

        return;
    }
    group.setAttribute('aria-busy', 'true');
    if (status !== null) {
        status.textContent = texts.loading;
    }
    try {
        const html = await fetchLevel(form, button, fetcher);
        const doc = new DOMParser().parseFromString(html, 'text/html');
        group.replaceChildren(...Array.from(doc.body.childNodes).map((node) => document.importNode(node, true)));
        group.dataset.loaded = '1';
        setOpen(button, group, true, opened);
        if (opened !== null) {
            trimOpened(form, opened, button);
        }
        if (status !== null) {
            const label = button.dataset.label ?? '';
            status.textContent = texts.loaded.replace('%name%', () => label);
        }
    } catch {
        if (status !== null) {
            status.textContent = '';
        }
        form.requestSubmit(button);
    } finally {
        group.setAttribute('aria-busy', 'false');
    }
}

/** Ticks (or unticks) every box of the tree; returns the boxes changed (since 3.35.1 a covered one keeps it for later). */
export function setAll(root: ParentNode, checked: boolean): number {
    let changed = 0;
    root.querySelectorAll<HTMLInputElement>(CHECK).forEach((box) => {
        if (isCovered(box)) {
            box.dataset.own = checked ? '1' : '0';
        } else if (box.checked !== checked && !box.disabled) {
            box.checked = checked;
            changed += 1;
        }
    });

    return changed;
}
