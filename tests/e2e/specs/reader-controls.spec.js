import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { ARTICLE } from '../utils/docs';

test.use({
	storageState: { cookies: [], origins: [] },
	launchOptions: { ignoreDefaultArgs: ['--hide-scrollbars'] },
});

const refuseCopying = (page) =>
	page.evaluate(() => {
		const refuse = () => Promise.reject(new Error('Refused'));
		Object.defineProperty(navigator, 'clipboard', {
			value: { write: refuse, writeText: refuse },
		});
		document.execCommand = () => false;
	});

test.describe('Reader controls', () => {
	test('pointing at a long sidebar does not make its content narrower', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 320 });
		await page.goto(ARTICLE);
		const side = page.locator('.docspress-col-side .docspress-side');
		const width = () =>
			side.evaluate((node) => {
				const search = node.querySelector('.docspress-search');
				return [
					node.scrollHeight > node.clientHeight,
					node.clientWidth,
					search.offsetWidth,
				];
			});

		await page.mouse.move(800, 200);
		const resting = await width();
		expect(resting[0], 'the sidebar scrolls').toBe(true);
		await side.hover();
		expect(await width()).toEqual(resting);
	});

	test('the articles of a collection without text keep their distance from Copy page', async ({
		page,
	}) => {
		await page.goto('/docs/acme-widget/getting-started/');
		const button = await page.locator('.docspress-copy').boundingBox();
		const list = await page.locator('.docspress-children').boundingBox();
		expect(list.y - button.y - button.height).toBe(32);
	});

	test('Copy page shows and announces the result in place', async ({
		page,
		context,
	}) => {
		await context.grantPermissions(['clipboard-read', 'clipboard-write']);
		await page.goto(ARTICLE);
		const control = page.locator('.docspress-copy');
		const button = page.getByRole('button', {
			name: 'Copy page',
			exact: true,
		});
		const { width } = await button.boundingBox();

		await button.click();
		await expect(control.getByRole('status')).toHaveText('Copied');
		expect((await button.boundingBox()).width).toBe(width);
		expect(
			await page.evaluate(() => navigator.clipboard.readText())
		).toContain('# Install the widget');
		await expect(control.getByRole('status')).toBeEmpty();

		await refuseCopying(page);
		await button.click();
		await expect(control.locator('[data-copy="failed"]')).toHaveText(
			'Copy page'
		);
		const dialog = page.getByRole('dialog', { name: 'Page as Markdown' });
		await expect(dialog.getByText('Copy failed')).toBeVisible();
		await expect(dialog).toContainText('# Install the widget');
	});

	test('the Markdown window copies the page and closes with icon buttons', async ({
		page,
		context,
	}) => {
		await context.grantPermissions(['clipboard-read', 'clipboard-write']);
		await page.goto(ARTICLE);
		const more = page.getByLabel('More ways to use this page');
		await more.click();
		await page.getByRole('button', { name: 'View as Markdown' }).click();

		const dialog = page.getByRole('dialog', { name: 'Page as Markdown' });
		await dialog.getByRole('button', { name: 'Copy as Markdown' }).click();
		await expect(dialog.getByText('Copied')).toBeVisible();
		expect(
			await page.evaluate(() => navigator.clipboard.readText())
		).toContain('# Install the widget');

		await dialog.getByRole('button', { name: 'Close' }).click();
		await expect(dialog).toBeHidden();
		await expect(more).toBeFocused();
	});
});
