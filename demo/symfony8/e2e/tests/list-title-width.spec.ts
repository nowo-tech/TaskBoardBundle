import { expect, test, type Locator, type Page } from '@playwright/test';

/**
 * Since 3.35.0 (TB-LIST-TITLE-WIDTH): the List's title takes two lines at most whatever room the list has, its marks and
 * menu stay, Tags then People give way, and each total stays under its column. The titles and the room are set in the
 * page: nothing is written.
 */
const LONG = 'Prepare the quarterly report for the partners with the figures of every region and its forecast';
const URL_TITLE = `https://example.com/${'a-very-long-path-segment-'.repeat(12)}`;

async function openList(page: Page): Promise<Locator> {
  await page.goto('/tools/task-board');
  await page.getByRole('link', { name: /Platform Squad/ }).first().click();
  await expect(page.locator('.nowo-task-board')).toBeVisible();
  await page.goto(`${page.url().replace(/[?#].*$/, '')}/list`);
  const group = page.locator('.nowo-task-list__group').filter({ has: page.locator('tr.nowo-task-list__row') }).first();
  await expect(group).toBeVisible();

  return group;
}

const titleOf = (group: Locator): Locator => group.locator('.nowo-task-list__title a').first();
const lines = (link: Locator): Promise<number> => link.evaluate((el) => Math.round(el.getBoundingClientRect().height / parseFloat(getComputedStyle(el).lineHeight)));

for (const { name, window, room } of [
  { name: '1280 px with a side panel', window: 1280, room: 650 },
  { name: '1024 px', window: 1024, room: null },
  { name: '390 px', window: 390, room: null },
]) {
  test(`a long title takes two lines at most: ${name}`, async ({ page }) => {
    await page.setViewportSize({ width: window, height: 800 });
    const group = await openList(page);
    if (room !== null) {
      await page.locator('.nowo-task-list').evaluate((el, width) => ((el as HTMLElement).style.width = `${width}px`), room);
    }
    const link = titleOf(group);
    for (const title of [LONG, URL_TITLE]) {
      await link.evaluate((el, text) => (el.textContent = text), title);
      expect(await lines(link), title).toBeLessThanOrEqual(2);
      expect((await link.boundingBox())!.width, 'never a word per line').toBeGreaterThanOrEqual(128);
      const [scroll, client] = await page.evaluate(() => [document.documentElement.scrollWidth, document.documentElement.clientWidth]);
      expect(scroll, 'the page never widens').toBeLessThanOrEqual(client);
    }

    // The whole title with the keyboard, its focus ring not cut by the clamp.
    await link.evaluate((el, text) => (el.textContent = text), LONG);
    await group.locator('.nowo-task-list__group-header').focus();
    await page.keyboard.press('Tab');
    await link.focus();
    expect(await link.evaluate((el) => el.scrollHeight <= el.clientHeight + 1)).toBe(true);

    // The toggle, dot and marks keep their size beside it, inside the title's cell.
    const cell = (await group.locator('tbody .nowo-task-list__title-col').first().boundingBox())!;
    for (const mark of await group.locator('.nowo-task-list__title').first().locator(':scope > :not(a):visible').all()) {
      const box = (await mark.boundingBox())!;
      expect(box.width).toBeGreaterThan(0);
      expect(box.x + box.width).toBeLessThanOrEqual(cell.x + cell.width + 1);
    }
  });
}

test('Tags, then People, give way to the title; a token keeps them; the totals stay under their columns', async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 900 });
  const group = await openList(page);
  const list = page.locator('.nowo-task-list');
  const width = (px: number): Promise<string> => list.evaluate((el, value) => ((el as HTMLElement).style.width = `${value}px`), px);
  const tags = group.locator('thead .nowo-task-list__tags-col');
  const people = group.locator('thead .nowo-task-list__people-col');
  await list.evaluate((el) => el.classList.add('is-time-visible'));

  for (const [px, showsTags, showsPeople] of [[1100, true, true], [700, false, true], [500, false, false]] as const) {
    await width(px);
    await expect(tags).toBeVisible({ visible: showsTags });
    await expect(people).toBeVisible({ visible: showsPeople });
    const heads = await group.locator('thead .nowo-task-list__time-col').evaluateAll((cells) => cells.map((cell) => Math.round(cell.getBoundingClientRect().right)));
    const totals = await group.locator('tfoot [data-total]').evaluateAll((cells) => cells.map((cell) => Math.round(cell.getBoundingClientRect().right)));
    expect(totals, `${px}px`).toEqual(heads);
  }

  await list.evaluate((el) => (el as HTMLElement).style.setProperty('--nowo-task-list-tags-narrow', 'table-cell'));
  await expect(tags).toBeVisible();
  await expect(people).toBeHidden();
});

test('the narrow list traps neither the row menu nor the inline add', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 800 });
  const group = await openList(page);
  const toggle = group.locator('.nowo-task-menu__toggle').first();
  await toggle.scrollIntoViewIfNeeded();
  await toggle.click();
  const panel = group.locator('[data-nowo-ui-popover-panel]:popover-open').first();
  await expect(panel).toBeVisible();
  const box = (await panel.boundingBox())!;
  expect(box.x).toBeGreaterThanOrEqual(0);
  expect(box.x + box.width).toBeLessThanOrEqual(390);
  await page.keyboard.press('Escape');
  await expect(group.locator('.nowo-task-inline-add__input')).toBeVisible();
});

test('right to left, the title and its marks keep their order and their two lines', async ({ page }) => {
  await page.setViewportSize({ width: 1024, height: 800 });
  const group = await openList(page);
  await page.evaluate(() => (document.documentElement.dir = 'rtl'));
  const link = titleOf(group);
  await link.evaluate((el, text) => (el.textContent = text), LONG);
  expect(await lines(link)).toBeLessThanOrEqual(2);
  const dot = (await group.locator('.nowo-task-list__status-dot').first().boundingBox())!;
  expect(dot.x).toBeGreaterThanOrEqual((await link.boundingBox())!.x + (await link.boundingBox())!.width);
});
