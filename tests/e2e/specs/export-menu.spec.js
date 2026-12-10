import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

test('an exported article opened from disk has a working menu and no dead buttons', async ({
  admin,
  page,
}, testInfo) => {
  await admin.visitAdminPage('admin.php', 'page=docspress');
  await page
    .getByRole('row', { name: /Acme Widget/ })
    .getByRole('button', { name: 'Actions' })
    .click();
  await page.getByRole('menuitem', { name: 'Export as HTML' }).click();
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('link', { name: 'Download ZIP' }).click(),
  ]);
  const archive = testInfo.outputPath('export.zip');
  const directory = testInfo.outputPath('export');
  await download.saveAs(archive);
  execFileSync('unzip', ['-q', archive, '-d', directory]);

  await page.setViewportSize({ width: 390, height: 700 });
  await page.goto(pathToFileURL(path.join(directory, '1.1.install-the-widget.html')).href);
  const menu = page.locator('.docspress-menubtn');
  const side = page.locator('.docspress-side');
  const close = page.locator('.docspress-side-close');

  await expect(
    page.locator('.docspress-copy, .docspress-bar-search').filter({ visible: true })
  ).toHaveCount(0);

  await menu.click();
  await expect(side).toBeVisible();
  await expect(menu).toHaveAttribute('aria-expanded', 'true');
  await expect(close).toBeFocused();

  await page.keyboard.press('Shift+Tab');
  expect(await page.evaluate(() => document.activeElement.matches('.docspress-side *, body'))).toBe(
    true
  );

  await page.keyboard.press('Escape');
  await expect(side).toBeHidden();
  await expect(menu).toHaveAttribute('aria-expanded', 'false');
  await expect(menu).toBeFocused();

  await menu.click();
  await page.mouse.click(380, 350);
  await expect(side).toBeHidden();

  await menu.click();
  await close.click();
  await expect(side).toBeHidden();

  await menu.click();
  const link = side.locator('a[href$=".html"]:not([aria-current])').last();
  const target = await link.getAttribute('href');
  await link.click();
  await page.waitForURL(`**/${target}`);
  await expect(side).toBeHidden();
});
