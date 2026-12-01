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
