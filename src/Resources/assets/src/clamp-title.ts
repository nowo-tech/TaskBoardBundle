/**
 * Since 3.33.0 (TB-HEADER-FORM): a column name clamped to two lines (`data-nowo-task-clamp-title`) gets its full text as
 * a tooltip (`title`) only while it is cut (`scrollHeight > clientHeight`); the attribute goes away when it fits again.
 * The accessible name does not change: the whole text is in the DOM. A ResizeObserver re-checks a name whenever its box
 * changes (a narrower column, a resize, a font load).
 */
export const CLAMP_TITLE_SELECTOR = '[data-nowo-task-clamp-title]';

/** Sets or removes the tooltip of one clamped name; returns whether it is cut. */
export function syncClampTitle(element: HTMLElement): boolean {
    const clamped = element.scrollHeight > element.clientHeight;
    const text = (element.textContent ?? '').trim();
    if (clamped && text !== '') {
        element.setAttribute('title', text);
    } else {
        element.removeAttribute('title');
    }

    return clamped;
}

type ResizeObserverClass = new (callback: ResizeObserverCallback) => ResizeObserver;

/**
 * Watches every clamped name under `root` (none without ResizeObserver support: the names keep no tooltip). Returns the
 * observer, or null.
 */
export function installClampTitles(root: ParentNode, Observer: ResizeObserverClass | undefined = globalThis.ResizeObserver): ResizeObserver | null {
    const names = root.querySelectorAll<HTMLElement>(CLAMP_TITLE_SELECTOR);
    if (Observer === undefined || names.length === 0) {
        return null;
    }
    const observer = new Observer((entries) => {
        for (const entry of entries) {
            syncClampTitle(entry.target as HTMLElement);
        }
    });
    names.forEach((name) => observer.observe(name));

    return observer;
}
