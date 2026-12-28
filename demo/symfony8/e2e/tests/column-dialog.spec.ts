import { expect, test } from '@playwright/test';

/**
 * Since 3.33.0 (TB-COLUMN-DIALOG): the Edit column dialog does not scroll (the delete help was a 14rem-tall paragraph
 * inside UiKit's column flexbox form), People only has a visible label, and Delete column sits with its help in the footer.
 */
test('Edit column: no scrollbar, visible People only label, Delete column in the footer', async ({ page }) => {
  await page.goto('/tools/task-board');
  await page.getByRole('link', { name: /Platform Squad/ }).first().click();
  await expect(page.locator('.nowo-task-board')).toBeVisible();

  await page.locator('.nowo-task-column__edit').first().click();
  const edit = page.locator('dialog#nowo-task-board-edit-column-modal');
  await expect(edit).toBeVisible();
  await expect(edit.locator('form#nowo-task-board-edit-column-form')).toBeVisible();

  const body = edit.locator('.nowo-ui-dialog__body').first();
  const overflow = await body.evaluate((element) => element.scrollHeight - element.clientHeight);
  expect(overflow).toBeLessThanOrEqual(1);

  await expect(edit.locator('form#nowo-task-board-column-delete-form')).toBeHidden();
  const deleteGroup = edit.getByTestId('nowo-task-column-delete');
  await expect(deleteGroup).toBeVisible();
  await expect(deleteGroup.getByTestId('nowo-task-column-delete-button')).toBeVisible();
  await expect(deleteGroup.locator('.nowo-task-column-delete__help')).toBeVisible();
  // The help is in the footer, not in the scrolling body.
  await expect(body.locator('#nowo-task-board-column-delete-help')).toHaveCount(0);

  const humansOnly = edit.locator('[data-nowo-task-field="humansOnly"]');
  if ((await humansOnly.count()) > 0) {
    await expect(humansOnly.locator('label.nowo-task-field__check-label')).toBeVisible();
  }

  await page.keyboard.press('Escape');
  await expect(edit).toBeHidden();
});
