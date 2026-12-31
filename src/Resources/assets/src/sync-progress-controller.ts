import { Controller } from '@hotwired/stimulus';
import { announceGap, applyBar, applyCounts, nextPollInterval, readProgress, shouldAnnounce, type ProgressPayload } from './sync-utils';
import { announce, isBusy, refreshRegion, regionOf } from './sync-region';

/**
 * Since 1.23: polls the progress endpoint of a running sync and updates the <progress> bar and the live region —
 * every `interval` ms, backing off when nothing changes, paused while the tab is hidden, stopping on a final state.
 *
 * Since 3.35.1: `line` and `time` (not live) follow every answer: the step, the tasks done, the last advance. The live
 * region says a new step within 5 s and the numbers of the same step every 30 s. When the answer's `state` is not the one
 * the page was drawn with (it waits, it ended), the region around this element is replaced by the page's own new HTML,
 * with its notices and buttons; without a region, the "Show the result" link appears, as before. The bar is full only after
 * a run that ended well: one that failed or was stopped keeps no bar, and its text says so.
 */
export default class SyncProgressController extends Controller<HTMLElement> {
    static targets = ['bar', 'status', 'done', 'cancel', 'line', 'advance', 'time'];

    static values = { url: String, interval: { type: Number, default: 2000 }, state: String };

    declare readonly barTarget: HTMLProgressElement;
    declare readonly statusTarget: HTMLElement;
    declare readonly doneTarget: HTMLElement;
    declare readonly hasCancelTarget: boolean;
    declare readonly cancelTarget: HTMLElement;
    declare readonly hasLineTarget: boolean;
    declare readonly lineTarget: HTMLElement;
    declare readonly hasAdvanceTarget: boolean;
    declare readonly advanceTarget: HTMLElement;
    declare readonly hasTimeTarget: boolean;
    declare readonly timeTarget: HTMLElement;
    declare readonly urlValue: string;
    declare readonly intervalValue: number;
    declare readonly stateValue: string;

    private timer: number | undefined;
    private delay = 2000;
    private lastText = '';
    private lastAnnounced = 0;
    private lastMark = '';
    private lastPhase = '';

    connect(): void {
        this.delay = this.intervalValue;
        this.lastText = (this.statusTarget.textContent as string).trim();
        this.lastAnnounced = Date.now();
        this.schedule();
    }

    disconnect(): void {
        window.clearTimeout(this.timer);
    }

    private schedule(): void {
        window.clearTimeout(this.timer);
        this.timer = window.setTimeout(() => void this.poll(), this.delay);
    }

    private async poll(): Promise<void> {
        if (document.hidden) {
            this.schedule();

            return;
        }
        let progress: ProgressPayload | null = null;
        try {
            const response = await fetch(this.urlValue, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            progress = readProgress(await response.json());
        } catch {
            progress = null;
        }
        if (!this.element.isConnected) {
            return;
        }
        if (progress === null) {
            this.delay = nextPollInterval(this.delay, this.intervalValue, false);
            this.schedule();

            return;
        }
        this.show(progress);
        if (this.stateValue !== '' && progress.state !== '' && progress.state !== this.stateValue && (await this.follow(progress))) {
            return;
        }
        if (progress.terminal) {
            this.end(progress);

            return;
        }
        this.schedule();
    }

    private show(progress: ProgressPayload): void {
        applyBar(this.barTarget, progress);
        if (this.hasLineTarget && progress.line !== '') {
            this.lineTarget.textContent = progress.line;
        }
        if (this.hasTimeTarget && progress.lastProgress !== '') {
            this.timeTarget.textContent = progress.lastProgress;
            this.timeTarget.setAttribute('datetime', progress.lastProgressAt);
            if (this.hasAdvanceTarget) {
                this.advanceTarget.hidden = false;
            }
        }
        const now = Date.now();
        const samePhase = this.lastPhase === '' || progress.phase === this.lastPhase;
        if (shouldAnnounce(now, this.lastAnnounced, progress.summary, this.lastText, progress.terminal, announceGap(this.hasLineTarget, samePhase))) {
            // A page without the line (a host's copy of an older template) says how it ended here.
            this.statusTarget.textContent = this.hasLineTarget ? progress.summary : `${progress.outcome} ${progress.summary}`.trim();
            this.lastText = progress.summary;
            this.lastAnnounced = now;
            applyCounts(regionOf(this.element) ?? this.element, progress.items);
        }
        this.lastPhase = progress.phase;
        const mark = `${progress.processed}|${progress.line}`;
        this.delay = nextPollInterval(this.delay, this.intervalValue, mark !== this.lastMark);
        this.lastMark = mark;
    }

    /**
     * The page's new state in place. True when this element was replaced (its successor polls on), or when it will try
     * again after an open dialog; false when there is no region, or the page could not be read.
     */
    private async follow(progress: ProgressPayload): Promise<boolean> {
        const region = regionOf(this.element);
        if (region === null) {
            this.doneTarget.hidden = false;

            return false;
        }
        if (isBusy(region)) {
            this.schedule();

            return true;
        }
        if (await refreshRegion(region, window.location.href, (url, init) => fetch(url, init))) {
            announce(region, `${progress.outcome} ${progress.summary}`.trim());

            return true;
        }
        this.doneTarget.hidden = false;

        return false;
    }

    private end(progress: ProgressPayload): void {
        if (progress.status !== 'succeeded' || progress.outcome !== '') {
            this.barTarget.hidden = true;
        } else if (this.barTarget.hasAttribute('value')) {
            this.barTarget.value = this.barTarget.max;
        }
        this.doneTarget.hidden = false;
        if (this.hasCancelTarget) {
            this.cancelTarget.hidden = true;
        }
    }
}
