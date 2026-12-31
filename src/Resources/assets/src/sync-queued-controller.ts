import { Controller } from '@hotwired/stimulus';
import { nextPollInterval } from './sync-utils';
import { announce, isBusy, refreshRegion, regionOf } from './sync-region';

/**
 * Since 3.35.1: on the connection page of a host with a worker, while the refresh the person asked for is queued. Nothing can
 * be polled yet (the run does not exist), so the page asks for itself, less and less often and not while the tab is hidden,
 * and takes its own new content only when that is no longer queued: the run started (its progress goes on from there), it
 * already ended, or nobody took it for too long. Until then nothing on the page moves.
 */
export default class SyncQueuedController extends Controller<HTMLElement> {
    static values = { interval: { type: Number, default: 2000 } };

    declare readonly intervalValue: number;

    private timer: number | undefined;
    private delay = 2000;

    connect(): void {
        this.delay = this.intervalValue;
        this.schedule();
    }

    disconnect(): void {
        window.clearTimeout(this.timer);
    }

    private schedule(): void {
        window.clearTimeout(this.timer);
        this.timer = window.setTimeout(() => void this.ask(), this.delay);
    }

    private async ask(): Promise<void> {
        const region = regionOf(this.element);
        if (region === null) {
            return;
        }
        if (!document.hidden && !isBusy(region)) {
            const started = (fresh: HTMLElement): boolean => !isBusy(region) && fresh.querySelector(`[data-controller="${this.identifier}"]`) === null;
            if (await refreshRegion(region, window.location.href, (url, init) => fetch(url, init), started)) {
                const news = Array.from(region.querySelectorAll('[data-nowo-task-sync-news]')).map((node) => (node.textContent as string).trim());
                announce(region, news.join(' '));

                return;
            }
            this.delay = nextPollInterval(this.delay, this.intervalValue, false);
        }
        if (this.element.isConnected) {
            this.schedule();
        }
    }
}
