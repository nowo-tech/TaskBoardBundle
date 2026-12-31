/**
 * Since 3.35.0 (TB-ROW-MENU-TOP-LAYER): a task or column menu is never taller than the room its button leaves. UiKit
 * places the panel under the button, or above it when it does not fit; a panel that fits on neither side ran out of the
 * window (a row in the middle of a low window). Before the panel opens, the larger of the two rooms goes into
 * `--nowo-task-menu-room`, which bounds its `max-height`; the panel scrolls inside. UiKit closes the menu when the page
 * scrolls or the window changes, so the room is read once per opening.
 */
export const MENU_ROOM = '--nowo-task-menu-room';

const PANEL = '.nowo-task-menu > [data-nowo-ui-popover-panel]';
/** UiKit's distances: 4px between the button and the panel, 8px to the window's edge. */
const GAP = 4 + 8;

/** The height of the larger side, above or under the button, in whole pixels. */
export function menuRoom(button: { top: number; bottom: number }, windowHeight: number): number {
    return Math.floor(Math.max(windowHeight - button.bottom, button.top) - GAP);
}

/** `toggle` comes too late (UiKit has placed the panel); `beforetoggle` does not bubble: it is captured. */
export function installMenuRoom(doc: Document): void {
    doc.addEventListener(
        'beforetoggle',
        (event) => {
            const panel = event.target;
            if (!(panel instanceof HTMLElement) || !panel.matches(PANEL) || (event as ToggleEvent).newState !== 'open') {
                return;
            }
            const button = panel.parentElement?.querySelector('[data-nowo-ui-popover-trigger]');
            if (button) {
                panel.style.setProperty(MENU_ROOM, `${menuRoom(button.getBoundingClientRect(), window.innerHeight)}px`);
            }
        },
        true,
    );
}
