// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { customColourElement, markCustomColour } from './picker-utils';

describe('the custom colour of a picker (3.33.0)', () => {
    it('is the custom target, else a colour field, else nothing', () => {
        document.body.innerHTML = '<input type="hidden" id="h"><input type="color" id="c"><input type="color" id="k"><select id="s"></select>';
        const hidden = document.getElementById('h') as HTMLInputElement;
        const colour = document.getElementById('c') as HTMLInputElement;
        const custom = document.getElementById('k') as HTMLInputElement;
        const select = document.getElementById('s') as HTMLSelectElement;
        expect(customColourElement(hidden, custom)).toBe(custom);
        expect(customColourElement(colour, null)).toBe(colour);
        expect(customColourElement(hidden, null)).toBeNull();
        expect(customColourElement(select, null)).toBeNull();
    });

    it('is marked only for a value outside the palette', () => {
        const element = document.createElement('input');
        markCustomColour(element, false, '#123456');
        expect(element.classList.contains('is-selected')).toBe(true);
        markCustomColour(element, true, '#3b82f6');
        expect(element.classList.contains('is-selected')).toBe(false);
        markCustomColour(element, false, '');
        expect(element.classList.contains('is-selected')).toBe(false);
        expect(() => markCustomColour(null, false, '#123456')).not.toThrow();
    });
});
