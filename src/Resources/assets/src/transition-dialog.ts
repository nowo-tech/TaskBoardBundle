/**
 * Since 3.26.0 (Beacon minor B): the board's drag into a column whose transition requires fields answers 422
 * `{refused: "STATUS_FIELDS_REQUIRED", message, fields, dialogUrl}`. The "Move task" dialog then opens on the board, filled
 * from `dialogUrl` (UiKit's remote form dialog, through a temporary opener), or, without the dialog's shell, the page of
 * the same form. Only a same-origin `dialogUrl` is followed.
 */
export const TRANSITION_DIALOG_ID = 'nowo-task-board-transition-modal';

/** The dialog's URL in a 422 answer of the drag, when it is a same-origin URL; null otherwise. */
export function transitionDialogUrl(payload: unknown, base: string): string | null {
    if (typeof payload !== 'object' || payload === null) {
        return null;
    }
    const url = (payload as { dialogUrl?: unknown }).dialogUrl;
    if (typeof url !== 'string' || url === '') {
        return null;
    }
    try {
        const parsed = new URL(url, base);
        const origin = new URL(base).origin;

        return parsed.origin === origin ? parsed.pathname + parsed.search : null;
    } catch {
        return null;
    }
}

/**
 * Opens the "Move task" dialog for a 422 answer of the drag. Returns false when there is nothing to open (the caller
 * reloads the board).
 */
export function openTransitionDialog(root: Document, payload: unknown, navigate: (url: string) => void): boolean {
    const url = transitionDialogUrl(payload, root.location.href);
    if (url === null) {
        return false;
    }
    if (!(root.getElementById(TRANSITION_DIALOG_ID) instanceof HTMLDialogElement)) {
        navigate(url);

        return true;
    }
    const opener = root.createElement('a');
    opener.href = url;
    opener.hidden = true;
    opener.setAttribute('data-nowo-ui-dialog-open', TRANSITION_DIALOG_ID);
    opener.setAttribute('data-nowo-ui-dialog-src', url);
    opener.setAttribute('data-nowo-ui-dialog-form', '');
    root.body.appendChild(opener);
    opener.click();
    opener.remove();

    return true;
}
