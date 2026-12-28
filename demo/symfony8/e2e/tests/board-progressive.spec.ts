import { expect, test, type Locator, type Page } from '@playwright/test';

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS, `board.cards.progressive`; the demo sets it with first_batch 50, batch_size 100):
 *
 * - a column with more cards than the first batch draws 50, says "Show N more" and loads the rest when its end nears
 *   the viewport (prefetch: visible); the counter is the column's real count from the first paint;
 * - a card can be dragged before the column is complete; the drop lands it at the real end of the target column;
 * - the quick add comes back at `#nowo-task-card-<id>`: the column loads until the new card is there and shows it;
 * - without JavaScript, "Show N more" is a link to the column's cards page (Next cards while the column goes on).
 *
 * The board is new (created through the New board dialog) so the other specs keep the demo boards as they are.
 */
test.describe.configure({ mode: 'serial', timeout: 90_000 });

const COLUMN = '[data-nowo-task-board-target="column"]';
const CARD = '[data-nowo-task-board-target="task"]';

let boardUrl = '';

function lines(prefix: string, from: number, count: number): string {
  return Array.from({ length: count }, (_, i) => `${prefix} ${String(from + i).padStart(3, '0')}`).join('\n');
}

function column(page: Page, index: number): Locator {
  return page.locator(COLUMN).nth(index);
}

async function quickAdd(page: Page, index: number, text: string): Promise<void> {
  const box = column(page, index).locator('.nowo-task-inline-add--task textarea');
  await box.fill(text);
  await Promise.all([page.waitForURL(/#nowo-task-card-|\/board\//), box.press('Enter')]);
  await page.waitForLoadState('load');
}

test.beforeAll(async ({ browser }) => {
  const page = await browser.newPage();
  await page.goto('/tools/task-board?new=1');
  const dialog = page.getByTestId('nowo-task-board-create-dialog');
  await expect(dialog).toBeVisible();
  const next = dialog.getByTestId('nowo-task-board-create-next');
  if (await next.isVisible()) {
    await next.click();
  }
  await dialog.locator('input[name$="[name]"]').fill(`E2E progressive ${Date.now()}`);
  await dialog.getByTestId('nowo-task-board-create-submit').click();
  await expect(page.locator('.nowo-task-board')).toBeVisible();
  boardUrl = `${page.url().replace(/[?#].*$/, '')}?view=board`;
  await page.goto(boardUrl);
  // 80 cards in the first column (the quick add takes at most 50 lines at a time).
  await quickAdd(page, 0, lines('Bulk', 1, 40));
  await quickAdd(page, 0, lines('Bulk', 41, 40));
  await page.close();
});

test('the column draws the first batch, counts every card and loads the rest near its end', async ({ page }) => {
  const errors: string[] = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await page.goto(boardUrl);
  const first = column(page, 0);
  await expect(first).toHaveAttribute('data-controller', /nowo-task-board-column-cards/);
  await expect(first.locator('.nowo-task-column__count')).toHaveText('80');
  await expect(first.locator(CARD)).toHaveCount(50);
  const more = first.getByTestId('nowo-task-column-more');
  await expect(more).toHaveText(/30/);

  const loaded = page.waitForResponse((r) => r.request().headers()['x-nowo-task-board-cards'] === '1');
  await more.scrollIntoViewIfNeeded();
  const answer = await loaded;
  expect(answer.status()).toBe(200);
  expect(answer.headers()['x-nowo-task-board-total']).toBe('80');
  await expect(first.locator(CARD)).toHaveCount(80);
  await expect(first).toHaveAttribute('data-nowo-task-board-column-complete', 'true');
  await expect(more).toBeHidden();
  await expect(first.locator('.nowo-task-column__count')).toHaveText('80');
  expect(errors).toEqual([]);
});

test('a card dragged before the column is complete lands at the real end of the target column', async ({ page, isMobile }) => {
  test.skip(isMobile, 'drag and drop with a mouse');
  await page.goto(boardUrl);
  const first = column(page, 0);
  await expect(first.locator(CARD)).toHaveCount(50);
  await expect(first).toHaveAttribute('data-nowo-task-board-column-complete', 'false');

  // A card of the second column, dropped on the first: the request says placement=end.
  await quickAdd(page, 1, 'Dragged card');
  await page.goto(boardUrl);
  const dragged = column(page, 1).locator(CARD, { hasText: 'Dragged card' });
  const move = page.waitForRequest((r) => r.method() === 'POST' && /\/move$/.test(new URL(r.url()).pathname));
  await dragged.dragTo(column(page, 0).locator('.nowo-task-column__header'));
  const body = new URLSearchParams((await move).postData() ?? '');
  expect(body.get('placement')).toBe('end');
  await page.waitForLoadState('load');

  await page.goto(boardUrl);
  await expect(column(page, 0).locator('.nowo-task-column__count')).toHaveText('81');
  await column(page, 0).getByTestId('nowo-task-column-more').scrollIntoViewIfNeeded();
  await expect(column(page, 0)).toHaveAttribute('data-nowo-task-board-column-complete', 'true');
  await expect(column(page, 0).locator(CARD).last()).toContainText('Dragged card');
});

test('a card appended by a batch can be dragged too', async ({ page, isMobile }) => {
  test.skip(isMobile, 'drag and drop with a mouse');
  await page.goto(boardUrl);
  const first = column(page, 0);
  await first.getByTestId('nowo-task-column-more').scrollIntoViewIfNeeded();
  await expect(first).toHaveAttribute('data-nowo-task-board-column-complete', 'true');
  const appended = first.locator(CARD).nth(60);
  const move = page.waitForRequest((r) => r.method() === 'POST' && /\/move$/.test(new URL(r.url()).pathname));
  await appended.dragTo(column(page, 1).locator('.nowo-task-column__header'));
  expect(new URLSearchParams((await move).postData() ?? '').get('columnId')).toBe(await column(page, 1).getAttribute('data-column-id'));
});

test('the quick add comes back at the new card: its column loads until it is there', async ({ page }) => {
  await page.goto(boardUrl);
  await quickAdd(page, 0, 'Newest card');
  expect(page.url()).toMatch(/#nowo-task-card-[\w-]+$/);
  const id = page.url().split('#nowo-task-card-')[1];
  const card = page.locator(`#nowo-task-card-${id}`);
  await expect(card).toBeAttached();
  await expect(card).toContainText('Newest card');
  await expect(card).toBeInViewport();
});

test('without JavaScript "Show N more" opens the column cards page', async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false });
  const page = await context.newPage();
  await page.goto(boardUrl);
  const first = column(page, 0);
  await expect(first.locator(CARD)).toHaveCount(50);
  await first.getByTestId('nowo-task-column-more').click();
  await expect(page.getByTestId('nowo-task-column-cards-page')).toBeVisible();
  await expect(page.getByTestId('nowo-task-column-cards-page').locator(CARD)).not.toHaveCount(0);
  await expect(page.getByTestId('nowo-task-column-cards-back')).toBeVisible();
  await context.close();
});
