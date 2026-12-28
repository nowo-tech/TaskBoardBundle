/**
 * Since 3.33.0 (TB-COLUMN-DIALOG): the custom colour of a colour picker — the `custom` target beside a hidden field (the
 * task colour), or else the field itself when it is an <input type="color"> (the column dialogs, which have no `custom`
 * target: until 3.33 nothing was ever marked there). Null for the icon grid.
 */
export function customColourElement(input: HTMLInputElement | HTMLSelectElement, custom: HTMLInputElement | null): HTMLInputElement | null {
    if (custom !== null) {
        return custom;
    }

    return input instanceof HTMLInputElement && input.type === 'color' ? input : null;
}

/** The custom colour is marked (`is-selected`) when no option matched and the value is not empty. */
export function markCustomColour(element: HTMLElement | null, matched: boolean, value: string): void {
    element?.classList.toggle('is-selected', !matched && value !== '');
}
