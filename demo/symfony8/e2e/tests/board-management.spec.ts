import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

/**
 * Since 3.11.0 (Beacon 2026-12-01): Edit board and Delete board from the board header and the index rows (on-demand
 * dialogs), and the quick add of several tasks (one per line, Enter adds, the box keeps the focus).
 */
test('board header: Edit board opens on demand, Save comes first, Escape closes it', async ({ page }) => {
  await page.goto('/tools/task-board?boards=1');
  await page.getByRole('link', { name: /Platform Squad/ }).first().click();
  await expect(page.locator('.nowo-task-board')).toBeVisible();

  const loaded = page.waitForResponse((r) => r.request().headers()['x-nowo-dialog'] === '1' && /\/settings$/.test(new URL(r.url()).pathname));
  await page.getByTestId('nowo-task-board-settings').click();
  expect((await loaded).status()).toBe(200);
  const dialog = page.getByTestId('nowo-task-board-settings-dialog');
  await expect(dialog.locator('input[name="task_board_settings[name]"]')).toBeFocused();
  await expect(dialog.locator('footer button').first()).toHaveAttribute('data-testid', 'nowo-task-board-settings-submit');
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
});

test('Delete board stays disabled until the name is typed', async ({ page }) => {
  await page.goto('/tools/task-board?boards=1');
  // Since 3.20.0 the row's actions are in its kebab.
  await page.getByTestId('nowo-task-board-row-menu').first().locator('button').first().click();
  await page.getByTestId('nowo-task-board-row-delete').first().click();
  const dialog = page.getByTestId('nowo-task-board-delete-dialog');
  const confirm = dialog.locator('input[name="task_board_delete[confirmName]"]');
  await expect(confirm).toBeVisible();
  const submit = dialog.getByTestId('nowo-task-board-delete-submit');
  await expect(submit).toBeDisabled();
  await confirm.fill('not the name');
  await expect(submit).toBeDisabled();
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
});

test('quick add: one task per line, the box keeps the focus', async ({ page }) => {
  await page.goto('/tools/task-board?boards=1');
  await page.getByRole('link', { name: /Platform Squad/ }).first().click();
  const box = page.locator('.nowo-task-inline-add--task textarea').first();
  await box.fill('E2E quick one\nE2E quick two');
  await box.press('Enter');
  await page.waitForLoadState('load');
  await expect(page.locator('.nowo-task-card', { hasText: 'E2E quick one' })).toHaveCount(1);
  await expect(page.locator('.nowo-task-card', { hasText: 'E2E quick two' })).toHaveCount(1);
  await expect(page.locator('.nowo-task-inline-add--task textarea').first()).toBeFocused();
});

/**
 * Since 3.20.0 (Beacon 2026-12-15, "Your boards" list): the row's kebab opens with the keyboard and holds Edit, Move to
 * trash / Delete and Empty board; the card header shows New board; the index passes axe (WCAG 2.1 A and AA).
 */
test('index: the row kebab, the card header and axe', async ({ page }) => {
  await page.goto('/tools/task-board?boards=1');
  const row = page.getByTestId('nowo-task-board-list-item').first();
  await expect(row.locator('.nowo-task-board-list__views--icons a')).not.toHaveCount(0);
  await expect(row.locator('.nowo-task-board-list__views--icons a.is-current')).toHaveCount(1);
  await expect(page.getByTestId('nowo-task-board-index-header').getByRole('heading', { name: 'Boards' })).toBeVisible();
  // Beacon CARD-PRIMARY: New board in the page actions and, as the same action, at the top right of the card.
  await expect(page.getByTestId('nowo-task-board-new')).toBeVisible();
  const cardNew = page.locator('[data-nowo-ui-region="table"] [data-testid="nowo-task-board-index-header"]').getByTestId('nowo-task-board-new-card');
  await expect(cardNew).toBeVisible();
  await expect(cardNew).toHaveAttribute('data-nowo-ui-card-primary', /.*/);

  const toggle = row.getByTestId('nowo-task-board-row-menu').locator('button').first();
  await toggle.focus();
  await page.keyboard.press('Enter');
  const items = page.locator('[role="menuitem"]:visible');
  await expect(items.first()).toBeVisible();
  await expect(page.getByTestId('nowo-task-board-row-settings').first()).toBeVisible();
  await expect(page.getByTestId('nowo-task-board-row-empty').first()).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(items).toHaveCount(0);

  const axe = await new AxeBuilder({ page }).include('[data-testid="nowo-task-board-index"]').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
  expect(axe.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
});
