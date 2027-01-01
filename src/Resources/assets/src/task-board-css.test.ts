import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

/**
 * 1.16.1 stylesheet regressions found by a host UX audit (rules a jsdom render cannot measure).
 */
const css = readFileSync(resolve(process.cwd(), 'src/Resources/public/css/task-board.css'), 'utf8');

/** Every declaration block of `selector` (exact selector text), joined. */
function rules(selector: string): string {
  const escaped = selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const matches = [...css.matchAll(new RegExp(`(?:^|\\n)\\s*${escaped}\\s*\\{([^}]*)\\}`, 'g'))];

  return matches.map((match) => match[1]).join('\n');
}

describe('task-board.css', () => {
  it('gives the connection badge a text colour with AA contrast (1.23)', () => {
    expect(rules('.nowo-task-sync-badge .nowo-task-sync-badge__label')).toMatch(/color:\s*var\(--nowo-task-sync-badge-color,\s*#1c5d99\)\s*!important/);
  });

  it('gives tags a text colour with AA contrast over the framework utility (1.23)', () => {
    expect(rules('.nowo-task-tags .nowo-task-tag')).toMatch(/color:\s*var\(--nowo-task-accent,\s*#7e22ce\)\s*!important/);
  });

  it('keeps the history card content off the card edges (1.19.1)', () => {
    expect(rules('.nowo-task-detail__history > :not(summary)')).toMatch(/margin-inline:\s*1\.25rem/);
    expect(rules('.nowo-task-detail__history > :last-child')).toMatch(/margin-bottom:\s*1rem/);
  });

  it('keeps the task attributes compact: rows at their fields\' height, one line below the grid (1.18.1)', () => {
    expect(rules('.nowo-task-detail__attr')).toMatch(/min-height:\s*2\.25rem/);
    expect(rules('.nowo-task-detail__attrs > .nowo-task-detail__attr:last-child')).toMatch(/border-bottom:\s*0/);
    expect(rules('.nowo-task-detail__meta')).toMatch(/padding-top:\s*0/);
  });

  it('ends the Views buttons in an end-aligned table cell only, and keeps them at the start in a card (2.1.1)', () => {
    expect(rules('.nowo-ui-cell--end > .nowo-task-board-list__views')).toMatch(/justify-content:\s*flex-end/);
    // No general rule: a host's own list (_board_list_item) has no such cell and stays as it was.
    expect(rules('.nowo-task-board-list__views')).not.toMatch(/justify-content/);
    // Inside the card container query; its selector must outweigh the rule above.
    expect(rules('.nowo-ui-table--cards > tbody > tr > td > .nowo-task-board-list__views')).toMatch(/justify-content:\s*flex-start/);
  });

  it('keeps the List title readable: columns give way by class and by the room the list has (3.35.0)', () => {
    expect(rules('.nowo-task-list__group-body')).toMatch(/container:\s*nowo-task-list \/ inline-size/);
    expect(rules('.nowo-task-list__group-body .nowo-task-list__title')).toMatch(/min-inline-size:\s*var\(--nowo-task-list-title-min-width, 16rem\)/);
    const link = rules('.nowo-task-list__group-body .nowo-task-list__title a');
    expect(link).toMatch(/-webkit-line-clamp:\s*2/);
    expect(link).toMatch(/overflow-wrap:\s*anywhere/);
    expect(rules('.nowo-task-list__group-body .nowo-task-list__title a:focus-visible')).toMatch(/line-clamp:\s*none/);
    // A host keeps a column with its token: the declaration reads it, a container query could not.
    expect(css).toMatch(/@container nowo-task-list \(width < 56rem\) \{\s*\.nowo-task-list--gives-way \.nowo-task-list__tags-col \{\s*display: var\(--nowo-task-list-tags-narrow, none\)/);
    expect(css).toMatch(/@container nowo-task-list \(width < 40rem\) \{\s*\.nowo-task-list--gives-way \.nowo-task-list__people-col \{\s*display: var\(--nowo-task-list-people-narrow, none\)/);
    // The window rule hid columns by position: another column with the task numbers on.
    expect(css).not.toMatch(/nowo-task-list__group-body table t[hd]:nth-child/);
  });

  it('sizes the Gantt grid to its timeline so the sticky title column stays in view', () => {
    expect(rules('.nowo-task-gantt__grid')).toMatch(/width:\s*max-content/);
  });

  it('dims a completed Gantt title through its text, never the sticky cell opacity', () => {
    expect(rules('.nowo-task-gantt__label-cell.is-completed')).not.toMatch(/opacity/);
  });

  it('styles list filter labels without specificity, so host checkbox labels keep their layout', () => {
    expect(rules(':where(.nowo-task-board-list-filters) label')).toMatch(/flex-direction:\s*column/);
    // A host label that is a flex row (display wins over `inline`) must not inherit the stacked direction.
    expect(rules(':where(.nowo-task-board-list-filters .nowo-task-check) label')).toMatch(/display:\s*inline;\s*flex-direction:\s*row;/);
    expect(css).not.toMatch(/\n\.nowo-task-board-list-filters (?:\.nowo-task-check )?label\s*[,{]/);
  });

  it('stacks the task attributes in a narrow detail', () => {
    expect(rules('.nowo-task-detail__attrs')).toMatch(/container:\s*nowo-task-attrs \/ inline-size/);
    expect(css).toMatch(/@container nowo-task-attrs \(max-width: 30rem\)\s*\{\s*\.nowo-task-detail__attr\s*\{\s*grid-template-columns:\s*minmax\(0, 1fr\)/);
  });

  it('keeps the cells of a board inside their card, so the kit label never lies over the value (2.0.1)', () => {
    const card = css.slice(css.indexOf('@container nowo-ui-table (max-width: 39.99rem)'));
    expect(card).toMatch(/td:has\([^)]*nowo-task-board-list__name[^)]*\)\s*\{\s*box-sizing:\s*border-box/);
    expect(card).toMatch(/\.nowo-task-board-list__description\s*\{[^}]*white-space:\s*normal/);
  });

  it('keeps a deviation duration on one line', () => {
    expect(rules('.nowo-task-deviation__table td')).toMatch(/white-space:\s*nowrap/);
  });

  it('gives phone tap targets at least 32px', () => {
    // The tap-target phone block (since 2.8.0 the MUX phone block comes after it, at the end of the file).
    const phone = css.slice(css.lastIndexOf('@media (max-width: 640px)', css.indexOf('    .nowo-task-detail .tagify__tag__removeBtn {')));
    for (const selector of ['.nowo-ui-dialog__close']) {
      expect(phone).toMatch(new RegExp(`\\${selector}\\s*\\{\\s*min-width:\\s*2rem;\\s*min-height:\\s*2rem;`));
    }
    expect(phone).toMatch(/\.nowo-task-detail \.tagify__tag__removeBtn\s*\{\s*width:\s*2rem;\s*height:\s*2rem;/);
    // Since 3.33.0 (TB-HEADER-FORM) the page of a dialog without JavaScript shares the rule.
    expect(rules(':is(.nowo-task-dialog--native, .nowo-task-dialog-page) .nowo-task-dialog__actions .nowo-ui-btn')).toMatch(/min-height:\s*2rem/);
  });

  it('keeps the task panel head inside its container (3.19.1, TB-NARROW)', () => {
    expect(rules('.nowo-task-detail__head')).toMatch(/grid-template-columns:\s*minmax\(0, 1fr\)/);
    expect(rules('.nowo-task-detail__head-meta > *')).toMatch(/min-width:\s*0;\s*max-width:\s*100%/);
    expect(rules('.nowo-task-detail__status-current')).toMatch(/min-width:\s*0;\s*max-width:\s*100%/);
    expect(rules('.nowo-task-detail__status-label')).toMatch(/overflow:\s*hidden;[^}]*text-overflow:\s*ellipsis;[^}]*white-space:\s*nowrap/);
    expect(rules('textarea.nowo-task-detail__title-input')).toMatch(/field-sizing:\s*content/);
  });

  it('gives the column icon buttons a square token size, 44px on coarse pointers and phones (3.19.1)', () => {
    expect(rules('.nowo-task-board__column-edit')).toMatch(/inline-size:\s*var\(--nowo-task-icon-button-size, 1\.75rem\);\s*block-size:\s*var\(--nowo-task-icon-button-size, 1\.75rem\)/);
    expect(css).toMatch(/@media \(pointer: coarse\), \(max-width: 640px\)\s*\{\s*:where\(:root\)\s*\{\s*--nowo-task-icon-button-size:\s*2\.75rem/);
    expect(rules('.nowo-task-column__menu .nowo-task-menu__toggle')).toMatch(/min-inline-size:\s*var\(--nowo-task-icon-button-size/);
  });

  it('keeps the quick add on one row with its icon and button at any width (3.19.1)', () => {
    expect(rules('textarea.nowo-task-inline-add__input.form-control')).toMatch(/flex:\s*1 1 0/);
  });

  it('keeps the backdrop tokens hosts set (2.0)', () => {
    const backdrop = rules('dialog.nowo-task-dialog--native::backdrop');
    expect(backdrop).toMatch(/--nowo-task-overlay,/);
    expect(backdrop).toMatch(/--nowo-task-overlay-blur,/);
  });

  it('leaves the dialog shell to the kit (2.0)', () => {
    expect(rules('dialog.nowo-task-dialog--native')).toBe('');
    expect(rules(':is(.nowo-task-dialog--native, .nowo-task-dialog-page) .nowo-task-dialog__body')).not.toMatch(/overflow|padding/);
    expect(css).not.toMatch(/--tblr-/);
  });

  it('prints the list group name in the text colour, the column colour as a dot', () => {
    const name = rules('.nowo-task-list__group-name');
    expect(name).toMatch(/color:\s*var\(--nowo-task-ink/);
    expect(name).not.toMatch(/(?:^|\s|;)color:\s*var\(--nowo-task-column-color\)/);
    expect(rules('.nowo-task-list__group-name::before')).toMatch(/background:\s*var\(--nowo-task-column-color\)/);
  });

  it('styles the progressive column link and error, and lets a host skip off-screen cards (3.34.0)', () => {
    expect(rules('.nowo-task-board__task')).toMatch(/content-visibility:\s*var\(--nowo-task-card-content-visibility,\s*visible\)/);
    expect(rules('.nowo-task-board__task')).toMatch(/contain-intrinsic-size:\s*auto none auto 6rem/);
    expect(rules('.nowo-task-column__more')).toMatch(/display:\s*block/);
    expect(rules('.nowo-task-column__load-error')).toMatch(/color:\s*var\(--nowo-task-danger/);
  });

  it('since 3.35.1 the tables of the connection and import pages keep every cell inside the card on a phone', () => {
    expect(rules('.nowo-task-sync-table > .nowo-ui-table--cards > tbody > tr > :is(th, td)')).toContain('box-sizing: border-box');
    const header = rules('.nowo-task-sync-table > .nowo-ui-table--cards > tbody > tr > th');
    expect(header).toContain('display: block');
    expect(header).toContain('overflow-wrap: anywhere');
    expect(rules('.nowo-task-sync-table > .nowo-ui-table--cards > tfoot > tr > td[data-label]::before')).toContain('content: attr(data-label)');
    expect(rules("[data-nowo-task-board-sync-progress-target='bar'][hidden]")).toContain('display: none');
  });
});
