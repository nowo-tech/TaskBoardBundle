import { afterEach, describe, expect, it, vi } from 'vitest';
import { announce, isBusy, refreshRegion, regionOf } from './sync-region';

const region = (inner: string, name = 'plan'): string => `<p data-nowo-task-sync-announcer="${name}"></p><div data-nowo-task-sync-region="${name}" tabindex="-1">${inner}</div>`;
const html = (body: string, status = 200): Response => new Response(`<html><body>${body}</body></html>`, { status });
const current = (): HTMLElement => document.querySelector('[data-nowo-task-sync-region]') as HTMLElement;

afterEach(() => {
    document.body.innerHTML = '';
});

describe('sync region', () => {
    it('is the marked element around the poller', () => {
        document.body.innerHTML = region('<i id="in"></i>') + '<i id="out"></i>';
        expect(regionOf(document.getElementById('in') as Element)).toBe(current());
        expect(regionOf(document.getElementById('out') as Element)).toBeNull();
    });

    it('takes the same region of the page: notices and buttons come and go', async () => {
        document.body.innerHTML = region('<p id="old-notice">Waiting</p>');
        const fetcher = vi.fn(async () => html(region('<p>other</p>', 'connection') + region('<button id="resume">Resume</button>')));
        expect(await refreshRegion(current(), '/plan', fetcher)).toBe(true);
        expect(document.getElementById('old-notice')).toBeNull();
        expect(document.getElementById('resume')).not.toBeNull();
        expect(fetcher).toHaveBeenCalledWith('/plan', expect.objectContaining({ cache: 'no-store', credentials: 'same-origin' }));
    });

    it('keeps the focus on the same control, or at the region when it is gone; never takes it', async () => {
        document.body.innerHTML = region('<button data-testid="cancel">Cancel</button>');
        (document.querySelector('[data-testid="cancel"]') as HTMLElement).focus();
        await refreshRegion(current(), '/', async () => html(region('<b></b><button data-testid="cancel">Cancel</button>')));
        expect(document.activeElement).toBe(document.querySelector('[data-testid="cancel"]'));

        await refreshRegion(current(), '/', async () => html(region('<p>Finished</p>')));
        expect(document.activeElement).toBe(current());

        // By id, whatever else the new content has; a control with neither gives the region.
        await refreshRegion(current(), '/', async () => html(region('<i id="other"></i><button id="resume">Resume</button>')));
        document.getElementById('resume')?.focus();
        await refreshRegion(current(), '/', async () => html(region('<i id="other" data-testid="t"></i><button id="resume">Resume</button><button>Plain</button>')));
        expect(document.activeElement?.id).toBe('resume');
        (document.querySelectorAll('button')[1] as HTMLElement).focus();
        await refreshRegion(current(), '/', async () => html(region('<i data-testid="t"></i><button>Plain</button>')));
        expect(document.activeElement).toBe(current());

        document.body.insertAdjacentHTML('beforeend', '<input id="elsewhere">');
        document.getElementById('elsewhere')?.focus();
        await refreshRegion(current(), '/', async () => html(region('<button id="x"></button>')));
        expect(document.activeElement?.id).toBe('elsewhere');
    });

    it('keeps the boxes the person changed, and only those', async () => {
        const boxes = '<input type="checkbox" id="full"><input type="checkbox" id="on" checked><input type="checkbox" id="untouched">';
        document.body.innerHTML = region(`${boxes}<input type="checkbox" id="gone">`);
        const box = (id: string): HTMLInputElement => document.getElementById(id) as HTMLInputElement;
        box('full').checked = true;
        box('on').checked = false;
        box('gone').checked = true;
        await refreshRegion(current(), '/', async () => html(region(boxes)));
        expect([box('full').checked, box('on').checked, box('untouched').checked]).toEqual([true, false, false]);
        expect(box('gone')).toBeNull();
    });

    it('leaves the page as it is when the answer is not that page', async () => {
        document.body.innerHTML = region('<p id="kept"></p>');
        const redirected = html(region('x'));
        Object.defineProperty(redirected, 'redirected', { value: true });
        for (const answer of [async () => html('', 500), async () => redirected, async () => html('<form>login</form>'), async () => Promise.reject(new Error('offline'))]) {
            expect(await refreshRegion(current(), '/', answer)).toBe(false);
        }
        expect(document.getElementById('kept')).not.toBeNull();

        const gone = current();
        gone.remove();
        expect(await refreshRegion(gone, '/', async () => html(region('new')))).toBe(false);
    });

    it('stays untouched when the caller does not want the new content', async () => {
        document.body.innerHTML = region('<details open id="kept"></details>');
        const seen: string[] = [];
        const wants = (fresh: HTMLElement): boolean => {
            seen.push(fresh.innerHTML);

            return false;
        };
        expect(await refreshRegion(current(), '/', async () => html(region('<p>same</p>')), wants)).toBe(false);
        expect([seen, document.getElementById('kept') !== null]).toEqual([['<p>same</p>'], true]);
    });

    it('waits while a dialog of the region is open', () => {
        document.body.innerHTML = region('<dialog></dialog>');
        expect(isBusy(current())).toBe(false);
        document.querySelector('dialog')?.setAttribute('open', '');
        expect(isBusy(current())).toBe(true);
    });

    it('says the new state from the announcer of its own region', () => {
        document.body.innerHTML = region('', 'connection') + region('', 'plan');
        announce(document.querySelector('[data-nowo-task-sync-region="plan"]') as HTMLElement, 'Paused');
        expect(Array.from(document.querySelectorAll('[data-nowo-task-sync-announcer]')).map((node) => node.textContent)).toEqual(['', 'Paused']);
        document.querySelectorAll('[data-nowo-task-sync-announcer]').forEach((node) => node.remove());
        expect(() => announce(current(), 'x')).not.toThrow();
    });
});
