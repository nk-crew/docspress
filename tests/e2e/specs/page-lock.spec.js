import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { ARTICLE, useDocSearch } from '../utils/docs';

test.use({
	storageState: { cookies: [], origins: [] },
	viewport: { width: 1000, height: 600 },
	launchOptions: { ignoreDefaultArgs: ['--hide-scrollbars'] },
});

const START = 60;

// A header fixed to the top and a button fixed to the corner, as themes and DocsPress Pro have them.
async function openArticle(page, css = '') {
	await page.route(/algolia/, (route) =>
		route.fulfill({ json: { results: [] } })
	);
	await page.goto(ARTICLE);
	await page.addStyleTag({
		content: `#fixed { position: fixed; inset: 0 0 auto; height: 2px } #corner { position: fixed; right: 20px; bottom: 20px; width: 44px; height: 44px } ${css}`,
	});
	await page.evaluate((top) => {
		for (const id of ['fixed', 'corner']) {
			document.body.append(
				Object.assign(document.createElement('div'), { id })
			);
		}
		window.scrollTo(0, top);
	}, START);
	await expect.poll(() => scrollTop(page)).toBe(START);
}

const scrollTop = (page) => page.evaluate(() => window.scrollY);

const places = (page) =>
	page.evaluate(() =>
		['h1', '.docspress-content', 'header', '#fixed', '#corner'].map(
			(selector) => {
				const { left, right, top } = document
					.querySelector(selector)
					.getBoundingClientRect();
				return [selector, left, right, top];
			}
		)
	);

// Two frames later everything that the wheel moves has moved.
async function wheelOverPage(page) {
	await page.mouse.move(950, 560);
	await page.mouse.wheel(0, 300);
	await page.evaluate(
		() =>
			new Promise((resolve) => {
				requestAnimationFrame(() => requestAnimationFrame(resolve));
			})
	);
}

const windows = {
	search: {
		open: (page) => page.keyboard.press('/'),
		element: (page) => page.locator('.docspress-search-dialog'),
	},
	Markdown: {
		open: async (page) => {
			await page.getByLabel('More ways to use this page').click();
			await page
				.getByRole('button', { name: 'View as Markdown' })
				.click();
		},
		element: (page) =>
			page.getByRole('dialog', { name: 'Page as Markdown' }),
	},
	menu: {
		open: (page) =>
			page.getByRole('button', { name: 'Menu', exact: true }).click(),
		element: (page) => page.locator('.is-menu-open .docspress-side'),
	},
};

async function expectPageToStay(page, { open, element }) {
	const before = await places(page);
	await open(page);
	await expect(element(page)).toBeVisible();
	expect(await places(page), 'opened').toEqual(before);
	await wheelOverPage(page);
	expect(await places(page), 'wheel over the page').toEqual(before);

	await page.keyboard.press('Escape');
	await expect(element(page)).toBeHidden();
	expect(await places(page), 'closed').toEqual(before);
	await wheelOverPage(page);
	expect(await scrollTop(page), 'the page scrolls again').toBeGreaterThan(
		START
	);
}

test.describe('Page under a window', () => {
	for (const [name, window] of Object.entries(windows)) {
		test(`${name} leaves everything in its place`, async ({ page }) => {
			await openArticle(page);
			await expectPageToStay(page, window);
		});
	}

	test('a window scrolls while the page does not', async ({ page }) => {
		await page.setViewportSize({ width: 1000, height: 400 });
		await openArticle(page);
		await windows.Markdown.open(page);
		const text = page.locator('.docspress-md pre');
		await expect(text).toContainText('# Install the widget');
		await text.hover();
		await page.mouse.wheel(0, 100);
		await expect
			.poll(() => text.evaluate((node) => node.scrollTop))
			.toBeGreaterThan(0);
		await page.mouse.wheel(0, 100_000);
		await page.mouse.wheel(0, 100_000);
		await wheelOverPage(page);
		expect(await scrollTop(page)).toBe(START);
	});

	test('the next article scrolls after the menu and after Back', async ({
		page,
	}) => {
		await openArticle(page);
		await windows.menu.open(page);
		await page
			.locator('.docspress-nav')
			.getByRole('link', { name: 'Configure the widget' })
			.click();
		await expect(
			page.getByRole('heading', {
				name: 'Configure the widget',
				level: 1,
			})
		).toBeVisible();
		expect(await scrollTop(page)).toBe(0);

		await windows.Markdown.open(page);
		await expect(windows.Markdown.element(page)).toBeVisible();
		await page.goBack();
		await expect(
			page.getByRole('heading', { name: 'Install the widget', level: 1 })
		).toBeVisible();
		await expect.poll(() => scrollTop(page)).toBe(START);
		await expect(windows.Markdown.element(page)).toBeHidden();
		await wheelOverPage(page);
		expect(await scrollTop(page)).toBeGreaterThan(START);
	});

	test('a theme with its own page overflow stays where scrollbars take no space', async ({
		page,
	}) => {
		await openArticle(
			page,
			'html { overflow-x: hidden } html::-webkit-scrollbar { display: none }'
		);
		await expectPageToStay(page, windows.search);
	});

	test.describe('with DocSearch', () => {
		test.beforeAll(({ requestUtils }) => useDocSearch(requestUtils, true));
		test.afterAll(({ requestUtils }) => useDocSearch(requestUtils, false));

		test('DocSearch leaves everything in its place', async ({ page }) => {
			await page.setViewportSize({ width: 1280, height: 600 });
			await openArticle(page);
			await expectPageToStay(page, {
				open: () =>
					page.getByRole('button', { name: 'Search' }).click(),
				element: () => page.locator('.DocSearch-Modal'),
			});
			expect(
				await page.locator('body').getAttribute('style')
			).toBeFalsy();
		});

		test('DocSearch opens on the screen from the middle of a narrow page', async ({
			page,
		}) => {
			await page.setViewportSize({ width: 700, height: 600 });
			await openArticle(page);
			await page.evaluate(() => {
				document.body.style.setProperty('margin-inline-end', '6px');
				window.scrollTo(0, 400);
			});
			await page
				.locator('.DocSearch-Button')
				.waitFor({ state: 'attached' });
			const before = await places(page);
			await page.keyboard.press('ControlOrMeta+k');
			await expect(page.locator('.DocSearch-Input')).toBeInViewport();
			const close = page.getByRole('button', {
				name: 'Close',
				exact: true,
			});
			await expect(close).toBeInViewport({ ratio: 1 });
			expect(await places(page)).toEqual(before);
			await close.click();
			await expect(page.locator('.DocSearch-Modal')).toBeHidden();
			expect(await places(page)).toEqual(before);
		});
	});
});
