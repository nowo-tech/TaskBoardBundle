import { Controller } from '@hotwired/stimulus';
import { countLabel, enterAction, quickAddLines, rememberQuickAdd, sessionStore, takeQuickAdd } from './board-manage-utils';

/**
 * Since 3.11.0 (Beacon 2026-12-01): the quick add of a column (`_inline_task_add.html.twig`). Enter adds the tasks (one per
 * line) and Shift+Enter starts another line; an Enter that confirms an IME composition sends nothing. When the page comes
 * back the box of the same column has the focus again, ready for the next task. With several lines the hint says how many
 * tasks Enter adds. Without this controller the form posts as it is and the server splits the lines the same way.
 */
export default class QuickAddController extends Controller<HTMLFormElement> {
    static targets = ['input', 'hint'];

    static values = { column: { type: String, default: '' }, countLabel: { type: String, default: '' } };

    declare readonly inputTarget: HTMLTextAreaElement;

    declare readonly hasHintTarget: boolean;

    declare readonly hintTarget: HTMLElement;

    declare readonly columnValue: string;

    declare readonly countLabelValue: string;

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
            this.remember();
            this.element.requestSubmit();
        }
    }

    count(): void {
        if (!this.hasHintTarget) {
            return;
        }
        const many = countLabel(this.countLabelValue, quickAddLines(this.inputTarget.value).length);
        this.hintTarget.textContent = many !== '' ? many : this.hintText;
    }

    remember(): void {
        rememberQuickAdd(sessionStore(), this.columnValue);
    }
}
