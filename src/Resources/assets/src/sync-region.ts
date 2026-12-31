/**
 * Since 3.35.1: brings the page's own new state (notices, buttons, rows) when a run changes state, without a reload: the
 * page is fetched and only the marked region is replaced. Its announcer (outside the region) says what happened.
 */

export type PageFetcher = (url: string, init: RequestInit) => Promise<Response>;

const attribute = 'data-nowo-task-sync-region';

/** The region an element of the page belongs to, or null (a template that has none). */
export function regionOf(element: Element): HTMLElement | null {
    return element.closest<HTMLElement>(`[${attribute}]`);
}

/** Whether the person is in the middle of something the replacement would undo: an open dialog. */
export function isBusy(region: HTMLElement): boolean {
    return region.querySelector('dialog[open]') !== null;
}

/** The element of the new content that stands for the focused one (same id or test id), or null. */
function counterpart(region: HTMLElement, focused: Element): HTMLElement | null {
    const testid = focused.getAttribute('data-testid');

    return (
        Array.from(region.querySelectorAll<HTMLElement>('[id], [data-testid]')).find(
            (node) => node.id === (focused.id || null) || node.getAttribute('data-testid') === (testid ?? ''),
        ) ?? null
    );
}

/** The boxes the person ticked or cleared since the page came, by id. */
function changedBoxes(region: HTMLElement): Map<string, boolean> {
    const boxes = Array.from(region.querySelectorAll<HTMLInputElement>('input[type="checkbox"][id]'));

    return new Map(boxes.filter((box) => box.checked !== box.defaultChecked).map((box) => [box.id, box.checked]));
}

/**
 * Replaces the region with the same one of the page at `url`. False when the answer is not that page (a login page, an
 * error) or the region is gone: the caller then offers the link to the page instead; or when `accept` does not want the
 * new content, and the page stays untouched.
 */
export async function refreshRegion(region: HTMLElement, url: string, fetcher: PageFetcher, accept: (fresh: HTMLElement) => boolean = () => true): Promise<boolean> {
    let html: string;
    try {
        const response = await fetcher(url, { headers: { Accept: 'text/html' }, credentials: 'same-origin', cache: 'no-store' });
        if (!response.ok || response.redirected) {
            return false;
        }
        html = await response.text();
    } catch {
        return false;
    }
    const name = region.getAttribute(attribute);
    const page = new DOMParser().parseFromString(html, 'text/html');
    const fresh = Array.from(page.querySelectorAll<HTMLElement>(`[${attribute}]`)).find((node) => node.getAttribute(attribute) === name);
    if (fresh === undefined || !region.isConnected || !accept(fresh)) {
        return false;
    }
    const focused = document.activeElement;
    const held = focused !== null && focused !== region && region.contains(focused) ? focused : null;
    const boxes = changedBoxes(region);
    region.replaceChildren(...Array.from(fresh.childNodes).map((node) => document.importNode(node, true)));
    region.querySelectorAll<HTMLInputElement>('input[type="checkbox"][id]').forEach((box) => {
        box.checked = boxes.get(box.id) ?? box.checked;
    });
    if (held !== null) {
        // The focus stays where it was, or at the start of the new content when that control is gone.
        (counterpart(region, held) ?? region).focus({ preventScroll: true });
    }

    return true;
}

/** Says the new state from the region's announcer (it was on the page before, so the change is announced). */
export function announce(region: HTMLElement, text: string): void {
    const name = region.getAttribute(attribute);
    const announcer = Array.from(region.ownerDocument.querySelectorAll<HTMLElement>('[data-nowo-task-sync-announcer]')).find(
        (node) => node.getAttribute('data-nowo-task-sync-announcer') === name,
    );
    if (announcer !== undefined) {
        announcer.textContent = text;
    }
}
