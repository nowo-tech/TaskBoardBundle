import { Controller } from '@hotwired/stimulus';
import { countTicked, cover, setAll, summaryText, toggleLevel, type PluralForms } from './plan-tree';

/**
 * Unreleased (import-plan wizard §3/§4): the Lists step's form. Opens a level in place (the fragment protocol, the plain
 * submit as fallback), keeps the summary current and shows "Select all" / "Select none" (hidden without script).
 */
export default class PlanTreeController extends Controller<HTMLFormElement> {
    static targets = ['opened', 'summary', 'status', 'bulk'];

    static values = {
        none: String,
        selected: String,
        forms: Object,
        loaded: String,
        loading: String,
    };

    declare readonly hasOpenedTarget: boolean;

    declare readonly openedTarget: HTMLInputElement;

    declare readonly hasSummaryTarget: boolean;

    declare readonly summaryTarget: HTMLElement;

    declare readonly hasStatusTarget: boolean;

    declare readonly statusTarget: HTMLElement;

    declare readonly bulkTargets: HTMLElement[];

    declare readonly noneValue: string;

    declare readonly selectedValue: string;

    declare readonly formsValue: PluralForms;

    declare readonly loadedValue: string;

    declare readonly loadingValue: string;

    connect(): void {
        this.bulkTargets.forEach((button) => {
            button.hidden = false;
        });
        this.refresh();
    }

    toggle(event: Event): void {
        const button = event.currentTarget;
        if (!(button instanceof HTMLButtonElement)) {
            return;
        }
        event.preventDefault();
        void toggleLevel(
            this.element,
            button,
            this.hasOpenedTarget ? this.openedTarget : null,
            this.hasStatusTarget ? this.statusTarget : null,
            { loaded: this.loadedValue, loading: this.loadingValue },
            (url, init) => fetch(url, init),
        ).then(() => cover(this.element));
    }

    selectAll(): void {
        setAll(this.element, true);
        this.refresh();
    }

    selectNone(): void {
        setAll(this.element, false);
        this.refresh();
    }

    refresh(): void {
        cover(this.element);
        if (!this.hasSummaryTarget) {
            return;
        }
        const text = summaryText(countTicked(this.element), {
            none: this.noneValue,
            selected: this.selectedValue,
            forms: this.formsValue,
            locale: document.documentElement.lang || undefined,
        });
        if (this.summaryTarget.textContent !== text) {
            this.summaryTarget.textContent = text;
        }
    }
}
