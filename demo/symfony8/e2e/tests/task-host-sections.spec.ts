import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

/**
 * Since 3.8.0: the demo's host section (templates.task_sections, after the activity) on the task page and the panel,
 * drawn with the bundle's section heading; no host tab is configured, so no tab row.
 */
async function openTask(page: Page): Promise<string> {
  await page.goto('/tools/task-board');
  await page.getByRole('link', { name: /Platform Squad/ }).first().click();
  await expect(page.locator('.nowo-task-board')).toBeVisible();
  const href = (await page.locator('.nowo-task-card a[href*="/task/"]').first().getAttribute('href')) ?? '/';
  await page.goto(href);
  await expect(page.locator('.nowo-task-page')).toBeVisible();

  return href;
}

test('task page and panel: the demo host section after the activity, no tab row', async ({ page }) => {
  const href = await openTask(page);

  const section = page.locator('section[data-nowo-task-host-section="demo"]');
  await expect(section).toBeVisible();
  await expect(section).toHaveAttribute('data-nowo-task-host-section-position', 'after_activity');
  await expect(section.getByRole('heading', { level: 2, name: 'Demo host section' })).toBeVisible();
  await expect(page.getByRole('region', { name: 'Demo host section' })).toBeVisible();
  await expect(section.getByTestId('demo-host-section')).toBeVisible();
  await expect(section.locator('.nowo-ui-chip')).toHaveCount(3);
  await expect(section.locator('[style]')).toHaveCount(0);
  await expect(page.getByTestId('nowo-task-tabs')).toHaveCount(0);

  // The section closes the page: nothing of the task detail follows it.
  const last = await page.locator('.nowo-task-page > *').last().getAttribute('data-nowo-task-host-section');
  expect(last).toBe('demo');

  const results = await new AxeBuilder({ page }).include('section[data-nowo-task-host-section="demo"]').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
  expect(results.violations).toEqual([]);

  // The panel fragment carries the same section.
  const panel = await page.request.get(`${href}/panel`);
  expect(panel.status()).toBe(200);
  expect(await panel.text()).toContain('data-nowo-task-host-section="demo"');
});
