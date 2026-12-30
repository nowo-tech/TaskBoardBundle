/**
 * Since 1.23: pure helpers of the provider sync UI (container browser and progress), unit tested.
 */

/** The next polling interval: doubles after a poll that showed no change, back to the base after a change. */
export function nextPollInterval(current: number, base: number, changed: boolean, max = 10000): number {
    if (changed) {
        return base;
    }

    return Math.min(max, Math.max(base, current * 2));
}

/**
 * Whether the live region may announce now: always for a final state, otherwise at most every `minGap` ms and only
 * when the text changed (a screen reader is not flooded).
 */
export function shouldAnnounce(now: number, lastAnnounced: number, text: string, lastText: string, terminal: boolean, minGap = 5000): boolean {
    if (text === '' || text === lastText) {
        return false;
    }

    return terminal || now - lastAnnounced >= minGap;
}

/**
 * Since 3.35.1: how long the live region stays quiet. The numbers of one step are on screen at every poll (`line`), so
 * they are spoken every 30 s; a new step, or a page without that line, as before.
 */
export function announceGap(hasLine: boolean, samePhase: boolean): number {
    return hasLine && samePhase ? 30000 : 5000;
}

/** A message with %placeholders% replaced. */
export function fillMessage(template: string, params: Record<string, string>): string {
    return Object.entries(params).reduce((text, [key, value]) => text.split(`%${key}%`).join(value), template);
}

export interface ProgressPayload {
    status: string;
    terminal: boolean;
    processed: number;
    total: number | null;
    summary: string;
    /** Since 3.35.1: what the page shows depends on it; '' from a server before that. */
    state: string;
    phase: string;
    line: string;
    lastProgress: string;
    lastProgressAt: string;
    /** Since 3.35.1: null = nobody knows the total; undefined = a server before that (then `total` counts). */
    bar: { value: number; max: number } | null | undefined;
}

const text = (value: unknown): string => (typeof value === 'string' ? value : '');

function readBar(value: unknown): { value: number; max: number } | null {
    const bar = (value ?? {}) as Record<string, unknown>;

    return typeof bar.value === 'number' && typeof bar.max === 'number' && bar.max > 0 ? { value: Math.min(bar.value, bar.max), max: bar.max } : null;
}

/** The bar follows the answer; without a total it is indeterminate (no value at all). */
export function applyBar(bar: HTMLProgressElement, progress: Pick<ProgressPayload, 'bar' | 'total' | 'processed'>): void {
    const known = progress.bar === undefined ? (progress.total === null ? undefined : { value: Math.min(progress.processed, progress.total), max: progress.total }) : progress.bar;
    if (known === undefined) {
        return;
    }
    if (known === null) {
        bar.removeAttribute('value');

        return;
    }
    bar.max = known.max;
    bar.value = known.value;
}

/** Reads the JSON of the progress endpoint defensively; null when it is not one. */
export function readProgress(data: unknown): ProgressPayload | null {
    if (typeof data !== 'object' || data === null) {
        return null;
    }
    const value = data as Record<string, unknown>;
    if (typeof value.status !== 'string') {
        return null;
    }

    return {
        status: value.status,
        terminal: value.terminal === true,
        processed: typeof value.processed === 'number' ? value.processed : 0,
        total: typeof value.total === 'number' && value.total > 0 ? value.total : null,
        summary: text(value.summary),
        state: text(value.state),
        phase: text(value.phase),
        line: text(value.line),
        lastProgress: text(value.lastProgress),
        lastProgressAt: text(value.lastProgressAt),
        bar: 'bar' in value ? readBar(value.bar) : undefined,
    };
}
