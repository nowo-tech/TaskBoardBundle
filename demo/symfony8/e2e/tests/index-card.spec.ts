import { mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

/**
 * Since 3.23.0 (TB-INDEX-EMPTY): the boards index card at 1440 and 390 px, in light and dark.
 * - With boards: the card header's title and the rows start at the same x, and the header shows Trash (N) and New board.
 * - With no boards (run against an emptied demo database: `DEMO_EMPTY=1`): the illustrated empty state holds the one New
 *   board (`nowo-task-board-new-empty`), the card header none, and the empty state starts at the header's left edge.
 * With INDEX_SHOTS_DIR set it also saves a PNG per case.
 */
const shots = process.env.INDEX_SHOTS_DIR ? resolve(process.env.INDEX_SHOTS_DIR) : null;
const emptyDemo = process.env.DEMO_EMPTY === '1';

const sizes = [
  { name: 'desktop', width: 1440, height: 900 },
  { name: 'phone', width: 390, height: 844 },
];

async function theme(page: Page, value: 'light' | 'dark'): Promise<void> {
  await page.evaluate((t) => {
    document.documentElement.setAttribute('data-theme', t);
    document.documentElement.setAttribute('data-bs-theme', t);
  }, value);
  await page.addStyleTag({ content: '.sf-toolbar,.sf-minitoolbar,[id^="sfwdt"]{display:none!important}' });
}

async function left(page: Page, selector: string): Promise<number> {
  const box = await page.locator(selector).first().boundingBox();
  expect(box, selector).not.toBeNull();

  return Math.round(box?.x ?? -1);
}

for (const size of sizes) {
  for (const mode of ['light', 'dark'] as const) {
    test(`index card ${size.name} ${mode}: one left edge and one New board`, async ({ page }) => {
      await page.setViewportSize({ width: size.width, height: size.height });
      await page.goto('/tools/task-board?boards=1');
      await theme(page, mode);
      const header = '[data-testid="nowo-task-board-index-header"]';
      const snap = async (): Promise<void> => {
        if (shots) {
          mkdirSync(shots, { recursive: true });
          await page.screenshot({ path: resolve(shots, `index-${emptyDemo ? 'empty' : 'boards'}-${size.name}-${mode}.png`), fullPage: false });
        }
      };

      if (emptyDemo) {
        await expect(page.locator('[data-nowo-ui-list-card] .nowo-ui-empty--illustrated')).toBeVisible();
        await expect(page.locator('.nowo-ui-empty__icon')).toBeVisible();
        await expect(page.getByTestId('nowo-task-board-new-empty')).toHaveCount(1);
        await expect(page.getByTestId('nowo-task-board-new-empty')).toBeVisible();
        await expect(page.getByTestId('nowo-task-board-new-card')).toHaveCount(0);
        await expect(page.locator(`${header} [data-nowo-ui-dialog-open]`)).toHaveCount(0);
        // The empty state spans the card's content box, as the header does: same left edge.
        expect(await left(page, '[data-nowo-ui-list-card] .nowo-ui-empty--illustrated')).toBe(await left(page, header));
        await snap();
        await page.getByTestId('nowo-task-board-new-empty').click();
        await expect(page.locator('dialog[open]')).toBeVisible();
        await page.keyboard.press('Escape');
      } else {
        await expect(page.locator(`${header} .nowo-task-board-index__title`)).toBeVisible();
        const title = await left(page, `${header} .nowo-task-board-index__title`);
        expect(await left(page, '[data-testid="nowo-task-board-list-item"] a.nowo-task-board-list__name--row')).toBe(title);
        await expect(page.locator(`${header} [data-testid="nowo-task-board-trash-link"]`)).toBeVisible();
        const newCard = page.locator(`${header}`).getByTestId('nowo-task-board-new-card');
        await expect(newCard).toBeVisible();
        await expect(page.getByTestId('nowo-task-board-new-empty')).toHaveCount(0);
        // Trash (N) then New board, at the end of the header.
        const actions = await page.locator(`${header} .nowo-task-board-index__actions`).boundingBox();
        const card = await page.locator(header).boundingBox();
        expect(Math.round((card?.x ?? 0) + (card?.width ?? 0))).toBeGreaterThanOrEqual(Math.round((actions?.x ?? 0) + (actions?.width ?? 0)));
      }

      const axe = await new AxeBuilder({ page }).include('[data-testid="nowo-task-board-index"]').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
      expect(axe.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical').map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
      if (!emptyDemo) {
        await snap();
      }
    });
  }
}
