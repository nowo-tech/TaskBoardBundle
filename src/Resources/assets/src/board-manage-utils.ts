/**
 * Since 3.11.0 (Beacon 2026-12-01): the pure parts of the board management UI — the quick add of a column (one task per
 * line, IME-safe Enter, the box ready again after the page comes back) and the typed-name check of Delete board. The
 * server applies the same rules; these only make the page answer before a round trip.
 */

/** The sessionStorage key of the column whose quick add gets the focus when the page comes back. */
export const QUICK_ADD_FOCUS_KEY = 'nowo-task-board:quick-add-focus';

/** The titles of a quick add: one per line, trimmed, blank lines skipped (as TaskConstraints::quickAddLines()). */
export function quickAddLines(text: string): string[] {
    return text.split(/\r\n|\r|\n/).map((line) => line.trim()).filter((line) => line !== '');
}

export interface EnterKey {
    key: string;
    shiftKey: boolean;
    isComposing: boolean;
    keyCode: number;
}

/**
 * What a key press in the quick add does: `submit` (Enter), `newline` (Shift+Enter: the browser adds the line), `wait`
 * (Enter that confirms an IME composition: nothing is sent; Safari reports it as keyCode 229) or `none`.
 */
export function enterAction(event: EnterKey): 'submit' | 'newline' | 'wait' | 'none' {
    if (event.key !== 'Enter') {
        return 'none';
    }
    if (event.shiftKey) {
        return 'newline';
    }

    return event.isComposing || event.keyCode === 229 ? 'wait' : 'submit';
}

/** "Adds 3 tasks" from the translated label with `%count%`, or '' for fewer than two lines. */
export function countLabel(template: string, count: number): string {
    return count > 1 ? template.replace('%count%', String(count)) : '';
}

/** Remembers the column whose quick add gets the focus back; a storage error forgets it. */
export function rememberQuickAdd(storage: Storage | null, columnId: string): void {
    if (storage === null || columnId === '') {
        return;
    }
    try {
        storage.setItem(QUICK_ADD_FOCUS_KEY, columnId);
    } catch {
        // Private mode or quota: the focus simply does not come back.
    }
}

/** Takes (reads and forgets) the column remembered for `columnId`: true when it is that column. */
export function takeQuickAdd(storage: Storage | null, columnId: string): boolean {
    if (storage === null || columnId === '') {
        return false;
    }
    try {
        if (storage.getItem(QUICK_ADD_FOCUS_KEY) !== columnId) {
            return false;
        }
        storage.removeItem(QUICK_ADD_FOCUS_KEY);

        return true;
    } catch {
        return false;
    }
}

/** The session storage, or null where it cannot be used. */
export function sessionStore(): Storage | null {
    try {
        return window.sessionStorage;
    } catch {
        return null;
    }
}

/** Whether the typed text is the board's name (trimmed, case and accents as written), as the server compares it. */
export function namesMatch(typed: string, expected: string): boolean {
    return typed.trim() !== '' && typed.trim() === expected.trim();
}

/** Since 3.33.0 (TB-HEADER-FORM): the longest title the Add task form takes (TaskFormType::TITLE_MAX). */
export const TITLE_MAX = 255;

/**
 * Since 3.33.0 (TB-HEADER-FORM): the quick add of a column whose create requires fields sends its first line to the Add
 * task dialog; the other lines stay in the box. `first` is '' for a box without a title.
 */
export function splitFirstLine(text: string): { first: string; rest: string } {
    const [first = '', ...rest] = quickAddLines(text);

    return { first: Array.from(first).slice(0, TITLE_MAX).join(''), rest: rest.join('\n') };
}

/** Since 3.33.0: the Add task dialog URL of the column with `taskTitle` (none for an empty title); `base` is same-origin. */
export function quickAddDialogUrl(base: string, title: string, origin: string): string {
    const url = new URL(base, origin);
    if (title !== '') {
        url.searchParams.set('taskTitle', title);
    }

    return url.origin === origin ? `${url.pathname}${url.search}` : base;
}
