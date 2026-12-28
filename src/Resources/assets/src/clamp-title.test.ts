// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { installClampTitles, syncClampTitle } from './clamp-title';

function name(text: string, scroll: number, client: number): HTMLElement {
    const element = document.createElement('span');
    element.setAttribute('data-nowo-task-clamp-title', '');
    element.textContent = text;
    Object.defineProperty(element, 'scrollHeight', { configurable: true, get: () => scroll });
    Object.defineProperty(element, 'clientHeight', { configurable: true, get: () => client });

    return element;
}

describe('clamped column names (3.33.0)', () => {
    it('gets the full text as a tooltip only while it is cut', () => {
        const cut = name('  A very long column name  ', 60, 40);
        expect(syncClampTitle(cut)).toBe(true);
        expect(cut.getAttribute('title')).toBe('A very long column name');

        Object.defineProperty(cut, 'scrollHeight', { configurable: true, get: () => 40 });
        expect(syncClampTitle(cut)).toBe(false);
        expect(cut.hasAttribute('title')).toBe(false);

        const empty = name('', 60, 40);
        syncClampTitle(empty);
        expect(empty.hasAttribute('title')).toBe(false);
        Object.defineProperty(empty, 'textContent', { configurable: true, get: () => null });
        syncClampTitle(empty);
        expect(empty.hasAttribute('title')).toBe(false);
    });

    it('watches every clamped name and re-checks it when its box changes', () => {
        document.body.innerHTML = '';
        const cut = name('Long', 60, 40);
        document.body.append(cut);
        let callback: ResizeObserverCallback | null = null;
        const observed: Element[] = [];
        class FakeObserver {
            constructor(cb: ResizeObserverCallback) {
                callback = cb;
            }

            observe(target: Element): void {
                observed.push(target);
            }

            unobserve(): void {}

            disconnect(): void {}
        }
        const observer = installClampTitles(document, FakeObserver as unknown as new (cb: ResizeObserverCallback) => ResizeObserver);
        expect(observer).not.toBeNull();
        expect(observed).toEqual([cut]);
        (callback as unknown as ResizeObserverCallback)([{ target: cut } as unknown as ResizeObserverEntry], observer as ResizeObserver);
        expect(cut.getAttribute('title')).toBe('Long');
    });

    it('does nothing without names or without ResizeObserver', () => {
        document.body.innerHTML = '';
        expect(installClampTitles(document, class {} as unknown as new (cb: ResizeObserverCallback) => ResizeObserver)).toBeNull();
        document.body.append(name('Long', 60, 40));
        expect(installClampTitles(document, undefined)).toBeNull();
    });
});
