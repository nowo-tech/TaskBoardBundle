import { Application } from '@hotwired/stimulus';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import SyncProgressController from './sync-progress-controller';

const name = 'nowo-task-board-sync-progress';
const poller = (state = 'active:0', withLine = true): string => `
    <section data-controller="${name}" data-${name}-url-value="/progress" data-${name}-interval-value="1000" data-${name}-state-value="${state}">
        <progress max="10" value="1" data-${name}-target="bar"></progress>
        ${withLine ? `<span data-${name}-target="line">Starting</span><span hidden data-${name}-target="advance"><time data-${name}-target="time"></time></span>` : ''}
        <p role="status" data-${name}-target="status">Starting</p>
        <p hidden data-${name}-target="done"><a href="/">Show</a></p>
        <button data-${name}-target="cancel">Cancel</button>
    </section>`;
const page = (inner: string): string => `<p data-nowo-task-sync-announcer="plan"></p><div data-nowo-task-sync-region="plan" tabindex="-1">${inner}</div>`;
const find = (target: string): HTMLElement => document.querySelector(`[data-${name}-target="${target}"]`) as HTMLElement;
const json = (data: Record<string, unknown>): Response => new Response(JSON.stringify({ status: 'running', terminal: false, processed: 1, total: 10, summary: 'One', state: 'active:0', phase: 'tasks', line: 'Importing tasks: 1', bar: { value: 1, max: 10 }, ...data }));

describe('sync progress controller', () => {
    let app: Application;
    let answers: Array<() => Response | Promise<Response>>;
    let asked: string[];

    const start = async (html: string): Promise<void> => {
        document.body.innerHTML = html;
        app = Application.start();
        app.register(name, SyncProgressController);
        await vi.advanceTimersByTimeAsync(0);
    };
    const poll = async (ms = 1000): Promise<void> => {
        await vi.advanceTimersByTimeAsync(ms);
    };

    beforeEach(() => {
        vi.useFakeTimers();
        answers = [];
        asked = [];
        vi.stubGlobal('fetch', async (url: string) => {
            asked.push(String(url));
            const next = answers.shift();
            if (next === undefined) {
                throw new Error('offline');
            }

            return next();
        });
    });

    afterEach(() => {
        app.stop();
        document.body.innerHTML = '';
        vi.unstubAllGlobals();
        vi.useRealTimers();
    });

    it('shows the step, the numbers and the last advance at each answer; the live region stays quiet', async () => {
        await start(page(poller()));
        answers = [() => json({ line: 'Importing tasks: 4', processed: 4, bar: { value: 4, max: 10 }, lastProgress: '10:00:04', lastProgressAt: '2031-01-01T10:00:04+00:00' }), () => json({ line: 'Importing tasks: 9', summary: 'Two', bar: null })];
        await poll();
        expect(find('line').textContent).toBe('Importing tasks: 4');
        expect((find('bar') as HTMLProgressElement).value).toBe(4);
        expect([find('time').textContent, find('time').getAttribute('datetime'), find('advance').hidden]).toEqual(['10:00:04', '2031-01-01T10:00:04+00:00', false]);
        await poll();
        expect(find('line').textContent).toBe('Importing tasks: 9');
        expect(find('bar').hasAttribute('value'), 'nobody knows the total: no value').toBe(false);
        expect(find('status').textContent, 'on screen already: spoken later').toBe('Starting');
    });

    it('brings the page of the new state without a reload and says it', async () => {
        await start(page(poller() + '<p id="old">Old notice</p>'));
        answers = [() => json({ state: 'paused:server_error', summary: 'Paused' }), () => new Response(`<html><body>${page('<p id="notice">Waiting</p><button id="resume">Resume</button>')}</body></html>`)];
        await poll();
        expect(asked).toEqual(['/progress', window.location.href]);
        expect(document.getElementById('old')).toBeNull();
        expect(document.getElementById('resume')).not.toBeNull();
        expect(document.querySelector('[data-nowo-task-sync-announcer]')?.textContent).toBe('Paused');
        await poll(60000);
        expect(asked).toHaveLength(2);
    });

    it('goes on from the new page while the run is active', async () => {
        await start(page(poller()));
        answers = [() => json({ state: 'active:1' }), () => new Response(`<html><body>${page(poller('active:1'))}</body></html>`), () => json({ state: 'active:1', line: 'Second board' })];
        await poll();
        await poll();
        expect(find('line').textContent).toBe('Second board');
    });

    it('waits for an open dialog, then follows', async () => {
        await start(page(poller() + '<dialog open></dialog>'));
        answers = [() => json({ state: 'x:' }), () => json({ state: 'x:' }), () => new Response(`<html><body>${page('<p id="new"></p>')}</body></html>`)];
        await poll();
        expect(asked).toHaveLength(1);
        document.querySelector('dialog')?.removeAttribute('open');
        await poll();
        expect(document.getElementById('new')).not.toBeNull();
    });

    it('offers the link when the page cannot be brought, or has no region (the board strip)', async () => {
        await start(page(poller()));
        answers = [() => json({ state: 'failed:', status: 'failed', terminal: true }), () => new Response('', { status: 500 })];
        await poll();
        expect([find('done').hidden, find('cancel').hidden]).toEqual([false, true]);
        app.stop();

        await start(poller('active', false));
        answers = [() => json({ state: 'succeeded', status: 'succeeded', terminal: true, summary: 'Finished' })];
        await poll();
        expect([find('done').hidden, (find('bar') as HTMLProgressElement).value, find('status').textContent]).toEqual([false, 10, 'Finished']);
        const calls = asked.length;
        await poll(60000);
        expect(asked).toHaveLength(calls);
    });

    it('never fills the bar of a run that did not end well, and says how it ended', async () => {
        // The page cannot be brought (offline): what the answer says stands on its own.
        await start(page(poller('active')));
        answers = [() => json({ state: 'failed', status: 'failed', terminal: true, bar: { value: 5, max: 24 }, line: 'The sync failed. No answer.', outcome: 'The sync failed. No answer.', summary: '5 created' })];
        await poll();
        const bar = find('bar') as HTMLProgressElement;
        expect([bar.hidden, bar.value, bar.max]).toEqual([true, 5, 24]);
        expect([find('line').textContent, find('status').textContent, find('done').hidden]).toEqual(['The sync failed. No answer.', '5 created', false]);
        app.stop();

        // A host's copy without the line: the status says it. A run that left details is not a full bar either.
        for (const [status, outcome] of [['cancelled', 'The sync was stopped.'], ['succeeded', '3 items are still to read.']]) {
            await start(poller('active', false));
            answers = [() => json({ state: status, status, terminal: true, outcome, summary: 'One done' })];
            await poll();
            expect([find('bar').hidden, find('status').textContent]).toEqual([true, `${outcome} One done`]);
            app.stop();
        }
    });

    it('announces how it ended with the new page', async () => {
        await start(page(poller('active')));
        answers = [() => json({ state: 'failed', status: 'failed', terminal: true, outcome: 'The sync failed.', summary: '5 created' }), () => new Response(`<html><body>${page('<p>The sync failed.</p>')}</body></html>`)];
        await poll();
        expect(document.querySelector('[data-nowo-task-sync-announcer]')?.textContent).toBe('The sync failed. 5 created');
    });

    it('moves the counts of the table with the sentence above it, never apart', async () => {
        await start(page(`${poller()}<table><tr><td><span data-nowo-task-plan-count="a:created">0</span></td></tr></table>`));
        const count = (): string => document.querySelector('[data-nowo-task-plan-count]')?.textContent as string;
        const items = [{ id: 'a', created: 24, updated: 0, skipped: 0 }];
        answers = [() => json({ summary: '24 tasks created', items }), () => json({ summary: '24 tasks created', items, phase: 'details' }), () => json({ summary: '24 tasks created', items, phase: 'contents' }), () => json({ summary: '24 tasks created', items, phase: 'time_entries' })];
        await poll();
        expect([find('status').textContent, count()]).toEqual(['Starting', '0']);
        await poll();
        await poll(10000);
        expect([find('status').textContent, count()]).toEqual(['24 tasks created', '24']);
    });

    it('leaves alone what a page of its own does not have, and an element that is gone', async () => {
        // A host's copy of an older template: no state, no cancel, the time without its wrapper.
        await start(`<section data-controller="${name}" data-${name}-url-value="/progress" data-${name}-interval-value="1000">
            <progress data-${name}-target="bar"></progress><time data-${name}-target="time"></time>
            <p data-${name}-target="status"></p><p hidden data-${name}-target="done"></p></section>`);
        answers = [() => json({ state: 'other', lastProgress: '10:00:04', bar: null, total: null }), () => json({ terminal: true, status: 'succeeded', bar: null, total: null, summary: 'Finished' })];
        await poll();
        expect([asked.length, find('time').textContent, find('done').hidden]).toEqual([1, '10:00:04', true]);
        await poll();
        expect([find('done').hidden, find('bar').hasAttribute('value')]).toEqual([false, false]);
        app.stop();

        await start(page(poller()));
        answers = [
            () => {
                document.body.innerHTML = '';

                return json({ line: 'Too late' });
            },
        ];
        await poll();
        const calls = asked.length;
        await poll(60000);
        expect(asked).toHaveLength(calls);
    });

    it('polls on when the page cannot be brought and the run goes on; an answer without a state changes nothing', async () => {
        await start(page(poller()));
        answers = [() => json({ state: 'paused:timeout' }), () => new Response('', { status: 500 }), () => json({ state: '', line: '' })];
        await poll();
        expect(find('done').hidden).toBe(false);
        await poll();
        expect([asked.length, find('line').textContent]).toEqual([3, 'Importing tasks: 1']);
    });

    it('keeps asking after an answer that is none, and not while the tab is hidden', async () => {
        await start(page(poller()));
        answers = [() => new Response('x')];
        await poll();
        expect(asked).toHaveLength(1);
        const hidden = vi.spyOn(document, 'hidden', 'get').mockReturnValue(true);
        await poll(2000);
        expect(asked).toHaveLength(1);
        hidden.mockReturnValue(false);
        await poll(2000);
        expect(asked).toHaveLength(2);
        hidden.mockRestore();
    });
});
