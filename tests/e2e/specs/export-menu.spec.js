import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

const article = '1.1.install-the-widget.html';

for (const [place, open] of [
	[
		'from disk',
		(_, directory) => pathToFileURL(path.join(directory, article)).href,
	],
	[
		'on the same site',
		async (page, directory) => {
			await page.route('**/docs-export/**', (route) =>
				route.fulfill({
					path: path.join(
						directory,
						new URL(route.request().url()).pathname.split(
							'/docs-export/'
						)[1]
					),
				})
			);
			return `/docs-export/${article}`;
		},
	],
]) {
	test(`an exported article opened ${place} has a working menu and no dead buttons`, async ({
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
		await page.goto(await open(page, directory));
		const menu = page.locator('.docspress-menubtn');
		const side = page.locator('.docspress-side');
		const close = page.locator('.docspress-side-close');

		await expect(
			page
				.locator('.docspress-copy, .docspress-bar-search')
				.filter({ visible: true })
		).toHaveCount(0);

		await menu.click();
		await expect(side).toBeVisible();
		await expect(menu).toHaveAttribute('aria-expanded', 'true');
		await expect(close).toBeFocused();

		await page.keyboard.press('Shift+Tab');
		expect(
			await page.evaluate(() =>
				document.activeElement.matches('.docspress-side *, body')
			)
		).toBe(true);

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
		const link = side
			.locator('a[href$=".html"]:not([aria-current])')
			.last();
		const target = await link.getAttribute('href');
		await link.click();
		await page.waitForURL(`**/${target}`);
		await expect(side).toBeHidden();
	});
}
