import { afterEach, describe, expect, it, vi } from 'vitest';
import { QUICK_ADD_FOCUS_KEY, TITLE_MAX, countLabel, enterAction, namesMatch, quickAddDialogUrl, quickAddLines, rememberQuickAdd, sessionStore, splitFirstLine, takeQuickAdd } from './board-manage-utils';

afterEach(() => {
    vi.restoreAllMocks();
    window.sessionStorage.clear();
});

const key = (over: Partial<{ key: string; shiftKey: boolean; isComposing: boolean; keyCode: number }>) => ({ key: 'Enter', shiftKey: false, isComposing: false, keyCode: 13, ...over });

describe('board-manage-utils', () => {
    it('splits a quick add into its non-blank lines, trimmed', () => {
        expect(quickAddLines('  One \r\n\nTwo\rThree\n  ')).toEqual(['One', 'Two', 'Three']);
        expect(quickAddLines('   ')).toEqual([]);
    });

    it('submits on Enter, adds a line on Shift+Enter, waits during an IME composition', () => {
        expect(enterAction(key({}))).toBe('submit');
        expect(enterAction(key({ shiftKey: true }))).toBe('newline');
        expect(enterAction(key({ isComposing: true }))).toBe('wait');
        expect(enterAction(key({ keyCode: 229 }))).toBe('wait');
        expect(enterAction(key({ key: 'a' }))).toBe('none');
    });

    it('says how many tasks only for several lines', () => {
        expect(countLabel('Enter adds %count% tasks', 3)).toBe('Enter adds 3 tasks');
        expect(countLabel('Enter adds %count% tasks', 1)).toBe('');
    });

    it('remembers the column whose quick add gets the focus back, once', () => {
        const storage = sessionStore();
        rememberQuickAdd(storage, 'c-1');
        expect(takeQuickAdd(storage, 'c-2')).toBe(false);
        expect(takeQuickAdd(storage, 'c-1')).toBe(true);
        expect(takeQuickAdd(storage, 'c-1')).toBe(false);
        rememberQuickAdd(storage, '');
        rememberQuickAdd(null, 'c-1');
        expect(window.sessionStorage.getItem(QUICK_ADD_FOCUS_KEY)).toBeNull();
        expect(takeQuickAdd(null, 'c-1')).toBe(false);
        expect(takeQuickAdd(storage, '')).toBe(false);
    });

    it('ignores storage errors', () => {
        const broken = {
            setItem: () => { throw new Error('quota'); },
            getItem: () => { throw new Error('blocked'); },
        } as unknown as Storage;
        expect(() => rememberQuickAdd(broken, 'c-1')).not.toThrow();
        expect(takeQuickAdd(broken, 'c-1')).toBe(false);
        vi.spyOn(window, 'sessionStorage', 'get').mockImplementation(() => { throw new Error('denied'); });
        expect(sessionStore()).toBeNull();
    });

    it('matches the typed board name exactly, ignoring the outer spaces', () => {
        expect(namesMatch('  Roadmap ', 'Roadmap')).toBe(true);
        expect(namesMatch('roadmap', 'Roadmap')).toBe(false);
        expect(namesMatch('', '')).toBe(false);
    });

    it('sends the first line to the dialog and keeps the rest (Q2)', () => {
        expect(splitFirstLine('\n  One \nTwo\r\n\nThree ')).toEqual({ first: 'One', rest: 'Two\nThree' });
        expect(splitFirstLine('   ')).toEqual({ first: '', rest: '' });
        expect(splitFirstLine('Only')).toEqual({ first: 'Only', rest: '' });
        expect(Array.from(splitFirstLine('é'.repeat(300)).first)).toHaveLength(TITLE_MAX);
    });

    it('builds the dialog URL with taskTitle, same origin only', () => {
        const origin = 'https://app.example';
        expect(quickAddDialogUrl('/tools/task-board/board/b/task/new?column=c', 'Fix & ship', origin)).toBe('/tools/task-board/board/b/task/new?column=c&taskTitle=Fix+%26+ship');
        expect(quickAddDialogUrl('/tools/task-board/board/b/task/new?column=c', '', origin)).toBe('/tools/task-board/board/b/task/new?column=c');
        expect(quickAddDialogUrl('https://evil.example/x', 'A', origin)).toBe('https://evil.example/x');
    });
});
