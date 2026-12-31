import { Application } from '@hotwired/stimulus';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import SyncQueuedController from './sync-queued-controller';

const name = 'nowo-task-board-sync-queued';
const queued = `<p id="queued" data-controller="${name}" data-${name}-interval-value="1000">Queued</p><details id="more"></details>`;
const page = (inner: string): string => `<p data-nowo-task-sync-announcer="connection"></p><div data-nowo-task-sync-region="connection" tabindex="-1">${inner}</div>`;
const answer = (inner: string): Response => new Response(`<html><body>${page(inner)}</body></html>`);
const said = (): string => document.querySelector('[data-nowo-task-sync-announcer]')?.textContent as string;

describe('sync queued controller', () => {
    let app: Application;
    let answers: Array<() => Response>;
    let asked: string[];

    const start = async (html: string): Promise<void> => {
        document.body.innerHTML = html;
        app = Application.start();
        app.register(name, SyncQueuedController);
        await vi.advanceTimersByTimeAsync(0);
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

    it('asks less and less often, moves nothing while it is queued, then shows the run and says it', async () => {
        await start(page(queued));
        document.getElementById('more')?.setAttribute('open', '');
        answers = [() => answer(queued), () => answer(queued), () => answer('<h3 data-nowo-task-sync-news> Sync in progress </h3>')];
        await vi.advanceTimersByTimeAsync(1000);
        expect([asked, document.getElementById('more')?.hasAttribute('open'), said()]).toEqual([[window.location.href], true, '']);
        await vi.advanceTimersByTimeAsync(1000);
        expect(asked, 'two seconds now').toHaveLength(1);
        await vi.advanceTimersByTimeAsync(1000);
        expect(asked).toHaveLength(2);
        await vi.advanceTimersByTimeAsync(4000);
        expect([document.getElementById('queued'), said()]).toEqual([null, 'Sync in progress']);
        await vi.advanceTimersByTimeAsync(60000);
        expect(asked).toHaveLength(3);
    });

    it('goes on after an answer that is none, and waits for a hidden tab and an open dialog', async () => {
        await start(page(`${queued}<dialog open></dialog>`));
        await vi.advanceTimersByTimeAsync(3000);
        expect(asked).toHaveLength(0);
        document.querySelector('dialog')?.removeAttribute('open');
        const hidden = vi.spyOn(document, 'hidden', 'get').mockReturnValue(true);
        await vi.advanceTimersByTimeAsync(3000);
        expect(asked).toHaveLength(0);
        hidden.mockRestore();
        await vi.advanceTimersByTimeAsync(1000);
        expect(asked).toHaveLength(1);
        answers = [
            () => {
                // Opened while the page was on its way: it is not taken from under the person.
                document.querySelector('dialog')?.setAttribute('open', '');

                return answer('<p id="new"></p>');
            },
        ];
        await vi.advanceTimersByTimeAsync(2000);
        expect([asked.length, document.getElementById('new')]).toEqual([2, null]);
    });

    it('stops when it is gone, and without a region', async () => {
        await start(page(queued));
        answers = [
            () => {
                document.body.innerHTML = '';

                return answer('<p></p>');
            },
        ];
        await vi.advanceTimersByTimeAsync(1000);
        await vi.advanceTimersByTimeAsync(60000);
        expect(asked).toHaveLength(1);
        app.stop();

        await start(queued);
        await vi.advanceTimersByTimeAsync(60000);
        expect(asked).toHaveLength(1);
    });
});
