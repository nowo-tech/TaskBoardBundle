import { Controller } from '@hotwired/stimulus';
import { enterAction } from './board-manage-utils';

/**
 * Since 3.19.1 (TB-NARROW): the title of the task page and panel is a one-row textarea that wraps and grows with its text
 * (`field-sizing: content`). It still behaves like a line: Enter saves the form (an Enter that confirms an IME composition
 * sends nothing), and a pasted line break becomes a space, so no newline is ever stored (the server flattens it too).
 */
export default class TitleFieldController extends Controller<HTMLTextAreaElement> {
    keydown(event: KeyboardEvent): void {
        const action = enterAction(event);
        if (action === 'none') {
            return;
        }
        event.preventDefault();
        if (action === 'submit') {
            this.element.form?.requestSubmit();
        }
    }

    flatten(): void {
        const flat = this.element.value.replace(/\s*[\r\n]+\s*/g, ' ');
        if (flat !== this.element.value) {
            this.element.value = flat;
        }
    }
}
