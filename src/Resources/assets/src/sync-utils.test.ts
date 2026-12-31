import { describe, expect, it } from 'vitest';
import { announceGap, applyBar, applyCounts, fillMessage, nextPollInterval, readProgress, shouldAnnounce } from './sync-utils';

describe('nextPollInterval', () => {
    it('resets to the base after a change and backs off otherwise, capped', () => {
        expect(nextPollInterval(8000, 2000, true)).toBe(2000);
        expect(nextPollInterval(2000, 2000, false)).toBe(4000);
        expect(nextPollInterval(8000, 2000, false)).toBe(10000);
        expect(nextPollInterval(500, 2000, false)).toBe(2000);
        expect(nextPollInterval(3000, 2000, false, 5000)).toBe(5000);
    });
});

describe('shouldAnnounce', () => {
    it('throttles progress but always announces a final state', () => {
        expect(shouldAnnounce(1000, 0, 'a', '', false)).toBe(false);
        expect(shouldAnnounce(6000, 0, 'a', '', false)).toBe(true);
        expect(shouldAnnounce(1000, 0, 'done', 'a', true)).toBe(true);
        expect(shouldAnnounce(9000, 0, 'a', 'a', true)).toBe(false);
        expect(shouldAnnounce(9000, 0, '', 'a', true)).toBe(false);
        expect(shouldAnnounce(3000, 0, 'b', 'a', false, 2000)).toBe(true);
    });
});

describe('fillMessage', () => {
    it('replaces every placeholder', () => {
        expect(fillMessage('Loaded: %name% (%name%)', { name: 'Backlog' })).toBe('Loaded: Backlog (Backlog)');
        expect(fillMessage('Loading…', {})).toBe('Loading…');
    });
});

describe('readProgress', () => {
    it('reads a payload and refuses anything else', () => {
        expect(readProgress(null)).toBeNull();
        expect(readProgress('x')).toBeNull();
        expect(readProgress({ terminal: true })).toBeNull();
        expect(readProgress({ status: 'running', terminal: false, processed: 3, total: 10, summary: 's' })).toEqual({
            status: 'running', terminal: false, processed: 3, total: 10, summary: 's',
            state: '', phase: '', line: '', lastProgress: '', lastProgressAt: '', bar: undefined, outcome: '', items: [],
        });
        expect(readProgress({ status: 'succeeded', terminal: true, processed: 'x', total: 0, summary: 1 })).toEqual({
            status: 'succeeded', terminal: true, processed: 0, total: null, summary: '',
            state: '', phase: '', line: '', lastProgress: '', lastProgressAt: '', bar: undefined, outcome: '', items: [],
        });
    });

    it('reads what 3.35.1 adds, and a bar only when it can be one', () => {
        const base = { status: 'running', terminal: false };
        expect(readProgress({ ...base, state: 'active', phase: 'tasks', line: 'Importing', lastProgress: '10:00:00', lastProgressAt: '2031-01-01T10:00:00+00:00', bar: { value: 9, max: 4 } })).toMatchObject({
            state: 'active', phase: 'tasks', line: 'Importing', lastProgress: '10:00:00', lastProgressAt: '2031-01-01T10:00:00+00:00', bar: { value: 4, max: 4 },
        });
        expect(readProgress({ ...base, bar: null })?.bar).toBeNull();
        expect(readProgress({ ...base, bar: { value: 1, max: 0 } })?.bar).toBeNull();
    });
});

describe('the counts of an import plan', () => {
    it('are read board by board, and only when they are counts', () => {
        const items = [{ id: 'a', created: 24, updated: 2, skipped: 1 }, { id: 'b', created: 3 }, { id: 'old server', processed: 1 }, { created: 1 }, null];
        expect(readProgress({ status: 'running', outcome: 'x', items })).toMatchObject({
            outcome: 'x',
            items: [{ id: 'a', created: 24, updated: 2, skipped: 1 }, { id: 'b', created: 3, updated: 0, skipped: 0 }],
        });
    });

    it('go to their cells; a cell of another board stays', () => {
        document.body.innerHTML = '<b data-nowo-task-plan-count="a:created">0</b><b data-nowo-task-plan-count="a:updated">0</b><b data-nowo-task-plan-count="a:skipped">0</b><b data-nowo-task-plan-count="z:created">7</b>';
        applyCounts(document, [{ id: 'a', created: 24, updated: 2, skipped: 1 }]);
        expect(Array.from(document.querySelectorAll('b')).map((cell) => cell.textContent)).toEqual(['24', '2', '1', '7']);
        document.body.innerHTML = '';
    });
});

describe('applyBar', () => {
    const bar = (): HTMLProgressElement => {
        const element = document.createElement('progress');
        element.max = 2;
        element.value = 1;

        return element;
    };

    it('has no value at all while nobody knows the total', () => {
        const element = bar();
        applyBar(element, { bar: null, total: 10, processed: 3 });
        expect(element.hasAttribute('value')).toBe(false);
    });

    it('follows the bar of the answer, else (an older server) the total', () => {
        const element = bar();
        applyBar(element, { bar: { value: 3, max: 9 }, total: null, processed: 0 });
        expect([element.value, element.max]).toEqual([3, 9]);
        applyBar(element, { bar: undefined, total: 5, processed: 7 });
        expect([element.value, element.max]).toEqual([5, 5]);
        applyBar(element, { bar: undefined, total: null, processed: 1 });
        expect([element.value, element.max], 'left as it was').toEqual([5, 5]);
    });
});

describe('announceGap', () => {
    it('is long only for the numbers of the same step that are on screen anyway', () => {
        expect([announceGap(true, true), announceGap(true, false), announceGap(false, true)]).toEqual([30000, 5000, 5000]);
    });
});
