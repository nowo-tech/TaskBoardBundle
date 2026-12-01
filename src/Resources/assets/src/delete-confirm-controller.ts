import { Controller } from '@hotwired/stimulus';
import { namesMatch } from './board-manage-utils';

/**
 * Since 3.11.0 (Beacon 2026-12-01): Delete board stays disabled until the board's name is typed exactly. The button may sit
 * in the dialog's footer, outside this form (UiKit's remote dialog moves it there), so it is found by its `form` attribute.
 * The server checks the name again; without this controller the button is always enabled.
 */
export default class DeleteConfirmController extends Controller<HTMLFormElement> {
    static targets = ['input'];

    static values = { name: { type: String, default: '' } };

    declare readonly inputTarget: HTMLInputElement;

    declare readonly nameValue: string;

    connect(): void {
        this.check();
    }

    check(): void {
        const ok = namesMatch(this.inputTarget.value, this.nameValue);
        for (const button of this.buttons()) {
            button.disabled = !ok;
            button.setAttribute('aria-disabled', ok ? 'false' : 'true');
        }
    }

    private buttons(): HTMLButtonElement[] {
        const inside = Array.from(this.element.querySelectorAll<HTMLButtonElement>('[data-nowo-task-board-delete-confirm-submit]'));
        const id = this.element.id;
        const outside = id === '' ? [] : Array.from(document.querySelectorAll<HTMLButtonElement>(`button[form="${CSS.escape(id)}"][data-nowo-task-board-delete-confirm-submit]`));

        return [...new Set([...inside, ...outside])];
    }
}
