// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { Application } from '@hotwired/stimulus';
import TitleFieldController from './title-field-controller';

async function mount(): Promise<{ area: HTMLTextAreaElement; form: HTMLFormElement }> {
  document.body.innerHTML = `<form><textarea data-controller="title" data-action="keydown->title#keydown input->title#flatten" rows="1"></textarea></form>`;
  const app = Application.start();
  app.register('title', TitleFieldController);
  await new Promise((done) => setTimeout(done, 0));

  return { area: document.querySelector('textarea') as HTMLTextAreaElement, form: document.querySelector('form') as HTMLFormElement };
}

describe('title field', () => {
  it('submits on Enter, never adds a line', async () => {
    const { area, form } = await mount();
    form.requestSubmit = vi.fn();
    const event = new KeyboardEvent('keydown', { key: 'Enter', cancelable: true, bubbles: true });
    area.dispatchEvent(event);
    expect(event.defaultPrevented).toBe(true);
    expect(form.requestSubmit).toHaveBeenCalledTimes(1);
  });

  it('sends nothing for an IME Enter and blocks Shift+Enter', async () => {
    const { area, form } = await mount();
    form.requestSubmit = vi.fn();
    const ime = new KeyboardEvent('keydown', { key: 'Enter', isComposing: true, cancelable: true, bubbles: true });
    area.dispatchEvent(ime);
    const shift = new KeyboardEvent('keydown', { key: 'Enter', shiftKey: true, cancelable: true, bubbles: true });
    area.dispatchEvent(shift);
    expect(ime.defaultPrevented && shift.defaultPrevented).toBe(true);
    expect(form.requestSubmit).not.toHaveBeenCalled();
  });

  it('ignores other keys', async () => {
    const { area } = await mount();
    const event = new KeyboardEvent('keydown', { key: 'a', cancelable: true, bubbles: true });
    area.dispatchEvent(event);
    expect(event.defaultPrevented).toBe(false);
  });

  it('turns a pasted line break into a space', async () => {
    const { area } = await mount();
    area.value = 'one\r\n  two\nthree';
    area.dispatchEvent(new Event('input', { bubbles: true }));
    expect(area.value).toBe('one two three');
    area.dispatchEvent(new Event('input', { bubbles: true }));
    expect(area.value).toBe('one two three');
  });
});
