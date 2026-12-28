import { Controller } from '@hotwired/stimulus';
import { countLabel, enterAction, quickAddDialogUrl, quickAddLines, rememberQuickAdd, sessionStore, splitFirstLine, takeQuickAdd } from './board-manage-utils';

/**
 * Since 3.11.0 (Beacon 2026-12-01): the quick add of a column (`_inline_task_add.html.twig`). Enter adds the tasks (one per
 * line) and Shift+Enter starts another line; an Enter that confirms an IME composition sends nothing. When the page comes
 * back the box of the same column has the focus again, ready for the next task. With several lines the hint says how many
 * tasks Enter adds. Without this controller the form posts as it is and the server splits the lines the same way.
 *
 * Since 3.33.0 (TB-HEADER-FORM): with `dialogUrl` (a column whose create requires fields) Enter and the button do not post:
 * the Add task dialog opens with the first line as its title (`?taskTitle=`) through the hidden `dialogOpener`, and the
 * other lines stay in the box. Without the dialog shell on the page (the list) the full Add task page opens instead.
 */
export default class QuickAddController extends Controller<HTMLFormElement> {
    static targets = ['input', 'hint', 'dialogOpener'];

    static values = {
        column: { type: String, default: '' },
        countLabel: { type: String, default: '' },
        dialogUrl: { type: String, default: '' },
    };

    declare readonly inputTarget: HTMLTextAreaElement;

    declare readonly hasHintTarget: boolean;

    declare readonly hintTarget: HTMLElement;

    declare readonly columnValue: string;

    declare readonly countLabelValue: string;

    declare readonly dialogUrlValue: string;

    declare readonly hasDialogOpenerTarget: boolean;

    declare readonly dialogOpenerTarget: HTMLElement;

    private hintText = '';

    connect(): void {
        this.hintText = this.hasHintTarget ? (this.hintTarget.textContent ?? '') : '';
        if (takeQuickAdd(sessionStore(), this.columnValue)) {
            this.inputTarget.focus();
        }
    }

    keydown(event: KeyboardEvent): void {
        const action = enterAction(event);
        if (action !== 'submit' && action !== 'wait') {
            return;
        }
        event.preventDefault();
        if (action === 'submit' && quickAddLines(this.inputTarget.value).length > 0) {
            if (this.dialogUrlValue !== '') {
                this.openDialog();

                return;
            }
            this.remember();
            this.element.requestSubmit();
        }
    }

    /** Since 3.33.0: the form's submit (the button): a column that requires fields opens the dialog instead of posting. */
    submit(event: Event): void {
        if (this.dialogUrlValue === '') {
            return;
        }
        event.preventDefault();
        this.openDialog();
    }

    count(): void {
        if (!this.hasHintTarget || this.dialogUrlValue !== '') {
            return;
        }
        const many = countLabel(this.countLabelValue, quickAddLines(this.inputTarget.value).length);
        this.hintTarget.textContent = many !== '' ? many : this.hintText;
    }

    remember(): void {
        rememberQuickAdd(sessionStore(), this.columnValue);
    }

    private openDialog(): void {
        const { first, rest } = splitFirstLine(this.inputTarget.value);
        const url = quickAddDialogUrl(this.dialogUrlValue, first, window.location.origin);
        this.inputTarget.value = rest;
        const opener = this.hasDialogOpenerTarget ? this.dialogOpenerTarget : null;
        const dialogId = opener?.getAttribute('data-nowo-ui-dialog-open') ?? '';
        if (opener !== null && dialogId !== '' && document.getElementById(dialogId) !== null) {
            opener.setAttribute('data-nowo-ui-dialog-src', url);
            opener.click();

            return;
        }
        window.location.assign(url);
    }
}
