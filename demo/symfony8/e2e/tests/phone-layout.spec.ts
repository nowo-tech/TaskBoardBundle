import { expect, test, type Page } from '@playwright/test';

/**
 * Since 2.8.0 (host mobile UX audit MUX-70, MUX-73, MUX-74) at 390 × 844: the Gantt title column is 96 px and the legend
 * compact, nested subtasks indent by a small step, and the board's column count and "+n" avatar are 12 px at least.
 * Since 2.8.1 (audit JD-L4): the legend wraps in at most two rows in en, es and de at 390, 360 and 320 px, with nothing
 * cut and no scroller to tab to. Runs in `phone-chromium` and `phone-webkit`; the `desktop` project checks that 1280 px
 * keeps the 2.7.0 sizes.
 */
async function openBoard(page: Page): Promise<string> {
  await page.goto('/tools/task-board');
  await page.getByRole('link', { name: /Platform Squad/ }).first().click();
  await expect(page.locator('.nowo-task-board')).toBeVisible();

  return page.url().replace(/[?#].*$/, '');
}

const isPhone = (page: Page): boolean => (page.viewportSize()?.width ?? 1280) <= 640;

test('gantt: a narrow title column and a compact legend on a phone, desktop unchanged', async ({ page }) => {
  const board = await openBoard(page);
  await page.goto(`${board}/gantt`);
  const corner = page.locator('.nowo-task-gantt__corner');
  await expect(corner).toBeVisible();
  const width = await corner.evaluate((el) => el.getBoundingClientRect().width);
  const items = page.locator('.nowo-task-gantt__legend li');
  const tops = await items.evaluateAll((els) => [...new Set(els.map((el) => Math.round(el.getBoundingClientRect().top)))]);
  if (isPhone(page)) {
    expect(Math.round(width)).toBe(96);
    expect(tops.length).toBeLessThanOrEqual(2);
    const { scroll, client } = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, client: document.documentElement.clientWidth }));
    expect(scroll).toBeLessThanOrEqual(client);
    for (const selector of ['.nowo-task-gantt__month-label', '.nowo-task-gantt__weekday']) {
      const size = await page.locator(selector).first().evaluate((el) => parseFloat(getComputedStyle(el).fontSize));
      expect(size, selector).toBeGreaterThanOrEqual(12);
    }
  } else {
    expect(Math.round(width)).toBe(288);
  }
});

/** The last legend label per locale (the longest one), from the bundle catalogues: proves the locale was applied. */
const LEGEND_OVERRUN: Record<string, string> = { en: 'Over estimate', es: 'Por encima de lo estimado', de: 'Über der Schätzung' };

// The browser locale sets Accept-Language, from which the demo picks the locale (Chromium ignores an extra header).
for (const locale of Object.keys(LEGEND_OVERRUN)) {
  test.describe(`gantt legend (${locale})`, () => {
    test.use({ locale });

    test('wraps in at most two rows on a phone, nothing is cut and it is no Tab stop', async ({ page }, testInfo) => {
      test.skip(!testInfo.project.name.startsWith('phone-'), 'the phone projects (Chromium and WebKit) only');
      const board = await openBoard(page);
      await page.goto(`${board}/gantt`);
      const legend = page.locator('.nowo-task-gantt__legend');
      await expect(legend.locator('li').last()).toHaveText(LEGEND_OVERRUN[locale]);

      for (const width of [390, 360, 320]) {
        await page.setViewportSize({ width, height: 844 });
        const m = await legend.evaluate(async (el) => {
          await new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done)));
          const root = document.documentElement;
          const items = [...el.querySelectorAll('li')].map((li) => li.getBoundingClientRect());

          return {
            scroll: el.scrollWidth,
            client: el.clientWidth,
            overflowX: getComputedStyle(el).overflowX,
            rows: new Set(items.map((r) => Math.round(r.top))).size,
            height: Math.round(el.getBoundingClientRect().height),
            minLeft: Math.min(...items.map((r) => r.left)),
            maxRight: Math.max(...items.map((r) => r.right)),
            viewport: root.clientWidth,
            pageScroll: root.scrollWidth,
          };
        });
        console.log(`JD-L4 ${testInfo.project.name} ${locale} ${width}: ${JSON.stringify(m)}`);
        const at = `${locale} @ ${width}px`;
        expect.soft(m.scroll, `legend scrollWidth ${at}`).toBeLessThanOrEqual(m.client);
        expect.soft(m.overflowX, `legend overflow-x ${at}`).toBe('visible');
        expect.soft(m.rows, `legend rows ${at}`).toBeLessThanOrEqual(2);
        expect.soft(m.minLeft, `first item left ${at}`).toBeGreaterThanOrEqual(0);
        expect.soft(m.maxRight, `last item right ${at}`).toBeLessThanOrEqual(m.viewport);
        expect.soft(m.pageScroll, `page scrollWidth ${at}`).toBeLessThanOrEqual(m.viewport);

        // Since 2.9.0 (audit JI-L3): the dependency key is a dashed CSS swatch, drawn whatever the icon set.
        const key = await legend.locator('.nowo-task-gantt__legend-dependency').evaluate((el) => ({
          style: getComputedStyle(el).borderTopStyle,
          width: el.getBoundingClientRect().width,
        }));
        expect.soft(key.style, `dependency key ${at}`).toBe('dashed');
        expect.soft(key.width, `dependency key width ${at}`).toBeGreaterThan(0);

        // Tab from the last control before the legend (the last scale tab) must not land on the legend or inside it.
        await page.locator('.nowo-task-gantt__scales a').last().focus();
        await page.keyboard.press('Tab');
        const onLegend = await legend.evaluate((el) => el === document.activeElement || el.contains(document.activeElement));
        expect.soft(onLegend, `legend is a Tab stop ${at}`).toBe(false);
      }
    });
  });
}

test('icons: the demo loads no icon font or stylesheet from a CDN (REQ-DEMO-014)', async ({ page }) => {
  const board = await openBoard(page);
  await page.goto(`${board}/gantt`);
  const foreign = await page.locator('link[rel="stylesheet"]').evaluateAll((els) =>
    els.map((el) => (el as HTMLLinkElement).href).filter((href) => new URL(href).origin !== location.origin));
  expect(foreign).toEqual([]);
});

test('board: the column count and the "+n" avatar are 12 px at least on a phone', async ({ page }) => {
  await openBoard(page);
  const sizes = await page.locator('.nowo-task-board__column-count, .nowo-task-avatar--more').evaluateAll((els) =>
    els.map((el) => parseFloat(getComputedStyle(el).fontSize)));
  expect(sizes.length).toBeGreaterThan(0);
  for (const size of sizes) {
    if (isPhone(page)) {
      expect(size).toBeGreaterThanOrEqual(12);
    } else {
      expect(size).toBeLessThan(12);
    }
  }
});

test('task page: a nested subtask indents by a small step on a phone', async ({ page }) => {
  await openBoard(page);
  const href = await page.locator('.nowo-task-card a[href*="/task/"]').first().getAttribute('href');
  await page.goto(href ?? '/');
  const stamp = `${test.info().project.name} ${Date.now()}`;
  await page.locator('input[name="task_form[title]"].nowo-task-inline-add__input').fill(`Parent ${stamp}`);
  await page.locator('.nowo-task-inline-add__input').press('Enter');
  const parent = page.locator('.nowo-task-subtree [role="treeitem"]', { hasText: `Parent ${stamp}` });
  await expect(parent).toBeVisible();
  const parentUrl = page.url();

  await parent.click();
  await page.waitForLoadState('load');
  await page.locator('input[name="task_form[title]"].nowo-task-inline-add__input').fill(`Child ${stamp}`);
  await page.locator('.nowo-task-inline-add__input').press('Enter');
  await expect(page.locator('.nowo-task-subtree [role="treeitem"]', { hasText: `Child ${stamp}` })).toBeVisible();

  await page.goto(parentUrl);
  const left = (title: string) => page.locator('.nowo-task-subtree__title', { hasText: title }).first()
    .evaluate((el) => el.getBoundingClientRect().left);
  const step = (await left(`Child ${stamp}`)) - (await left(`Parent ${stamp}`));
  expect(step).toBeGreaterThan(0);
  if (isPhone(page)) {
    expect(step).toBeLessThanOrEqual(16);
  } else {
    expect(step).toBeGreaterThanOrEqual(32);
  }
});

/**
 * Since 3.19.1 (TB-NARROW, Beacon UX audit v1.200) at 390, 360 and 320 px: the task page head holds a 40-character status
 * name and a 120-character title without any horizontal overflow, the title wraps in its own field, the column edit button
 * measures 44 × 44 and the column quick add keeps its icon, box and button on one row.
 */
test('task page: a long status name and title never overflow; the title wraps', async ({ page }, testInfo) => {
  test.skip(!testInfo.project.name.startsWith('phone-'), 'the phone projects (Chromium and WebKit) only');
  await page.goto('/tools/task-board');
  await page.getByRole('link', { name: /Platform Squad/ }).first().click();
  await expect(page.locator('.nowo-task-board')).toBeVisible();
  await page.goto((await page.locator('.nowo-task-card a[href*="/task/"]').first().getAttribute('href')) ?? '/');
  await expect(page.locator('.nowo-task-page')).toBeVisible();
  await page.locator('.nowo-task-detail__status-label').first().evaluate((el) => {
    el.textContent = 'Pendiente de descomposicion y reparto';
  });
  const title = page.locator('textarea.nowo-task-detail__title-input');
  await title.fill('Una tarea con un titulo muy largo '.repeat(4).slice(0, 120));

  for (const width of [390, 360, 320]) {
    await page.setViewportSize({ width, height: 844 });
    const m = await page.evaluate(() => {
      const head = document.querySelector('.nowo-task-detail__head') as HTMLElement;
      const bar = document.querySelector('.nowo-task-detail__status-bar') as HTMLElement;
      const field = document.querySelector('textarea.nowo-task-detail__title-input') as HTMLTextAreaElement;
      return {
        scroll: document.documentElement.scrollWidth,
        client: document.documentElement.clientWidth,
        headScroll: head.scrollWidth,
        headClient: head.clientWidth,
        barRight: bar.getBoundingClientRect().right,
        headRight: head.getBoundingClientRect().right,
        fieldScrollW: field.scrollWidth,
        fieldClientW: field.clientWidth,
        offender: [...document.querySelectorAll('body *')].filter((el) => el.getBoundingClientRect().right > document.documentElement.clientWidth + 0.5).slice(0, 4).map((el) => `${el.tagName}.${String(el.className).slice(0, 60)}`).join(' | '),
        lines: Math.round(field.getBoundingClientRect().height / parseFloat(getComputedStyle(field).lineHeight)),
      };
    });
    // The page itself must not scroll sideways at 390; the narrower widths check the head, which is what TB-NARROW fixes.
    if (width === 390) {
      expect(m.scroll, `page at ${width}: ${m.offender}`).toBeLessThanOrEqual(m.client);
    }
    expect(m.headScroll, `head at ${width}`).toBeLessThanOrEqual(m.headClient);
    expect(m.barRight, `status bar at ${width}`).toBeLessThanOrEqual(m.headRight + 1);
    expect(m.fieldScrollW, `title scrolls sideways at ${width}`).toBeLessThanOrEqual(m.fieldClientW);
    expect(m.lines, `title wraps at ${width}`).toBeGreaterThan(1);
  }
});

test('board: the column edit button is 44 x 44 and the quick add stays on one row', async ({ page }, testInfo) => {
  test.skip(!testInfo.project.name.startsWith('phone-'), 'the phone projects (Chromium and WebKit) only');
  await openBoard(page);
  for (const width of [390, 360, 320]) {
    await page.setViewportSize({ width, height: 844 });
    const edit = page.locator('.nowo-task-board__column-edit').first();
    await edit.scrollIntoViewIfNeeded();
    const box = await edit.boundingBox();
    expect(box?.width, `edit width at ${width}`).toBeGreaterThanOrEqual(44);
    expect(box?.height, `edit height at ${width}`).toBeGreaterThanOrEqual(44);
    const rows = await page.locator('.nowo-task-inline-add--task').first().evaluate((form) =>
      ['.nowo-task-inline-add__icon', '.nowo-task-inline-add__input', '.nowo-task-inline-add__submit'].map((selector) => {
        const box = (form.querySelector(selector) as HTMLElement).getBoundingClientRect();
        return { top: box.top, bottom: box.bottom };
      }),
    );
    // One row: every box overlaps the vertical span shared by all (centred items differ in height, not in row).
    expect(Math.max(...rows.map((r) => r.top)), `quick add on one row at ${width}`).toBeLessThan(Math.min(...rows.map((r) => r.bottom)));
  }
});
