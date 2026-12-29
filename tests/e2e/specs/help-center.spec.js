import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import {
	ARTICLE,
	createDoc,
	expectDocSearchOnDemand,
	useDocSearch,
} from '../utils/docs';
import { deleteDocs } from '../utils/interactive-docs';

// Readers have no WordPress account.
test.use({ storageState: { cookies: [], origins: [] } });

test.describe('Help center', () => {
	test('leads a reader from the docs home to an article, through search and to feedback', async ({
		page,
	}) => {
		const problems = [];
		page.on('pageerror', (error) => problems.push(error.message));

		await page.goto('/docs/');
		await expect(
			page.getByRole('link', { name: 'Getting Started' })
		).toBeVisible();
		await page.getByRole('link', { name: 'Install the widget' }).click();
		await expect(
			page.getByRole('heading', { name: 'Install the widget', level: 1 })
		).toBeVisible();
		await expect(
			page
				.getByRole('navigation', { name: 'On this page' })
				.getByRole('link', { name: 'First launch' })
		).toBeVisible();

		await page.keyboard.press('ControlOrMeta+k');
		const search = page.getByRole('dialog').getByRole('combobox');
		await expect(search).toBeFocused();
		await search.fill('Compatibility');
		await page.getByRole('option', { name: /Compatibility/ }).click();
		await expect(
			page.getByRole('heading', { name: 'Compatibility', level: 1 })
		).toBeVisible();

		await page.getByRole('button', { name: 'Yes', exact: true }).click();
		await expect(page.getByText('Thank you for feedback!')).toBeVisible();

		expect(problems).toEqual([]);
	});

	test.describe('with DocSearch', () => {
		test.beforeAll(({ requestUtils }) => useDocSearch(requestUtils, true));
		test.afterAll(({ requestUtils }) => useDocSearch(requestUtils, false));

		test('loads when a reader opens it', ({ page }) =>
			expectDocSearchOnDemand(page));

		test('searches the index of the settings from every button', async ({
			page,
			requestUtils,
		}) => {
			const { id, link } = await createDoc(requestUtils, {
				title: 'Two buttons',
				content:
					'<!-- wp:html --><div class="docspress-docsearch" data-docsearch-app-id="another" data-docsearch-api-key="another" data-docsearch-index-name="another"></div><!-- /wp:html -->',
			});
			const asked = [];
			await page.route(/algolia/, (route) => {
				asked.push(new URL(route.request().url()).hostname);
				return route.fulfill({ json: { results: [] } });
			});

			await page.goto(link);
			await page.getByRole('button', { name: 'Search' }).last().click();
			await page
				.locator('.DocSearch-Modal')
				.getByRole('searchbox')
				.fill('widget');
			await expect.poll(() => asked[0]).toMatch(/^app-dsn\./);

			await deleteDocs(requestUtils, [id]);
		});

		test('opens in place of the phone menu and gives the focus back', async ({
			page,
		}) => {
			await page.route(/algolia/, (route) =>
				route.fulfill({ json: { results: [] } })
			);
			await page.setViewportSize({ width: 390, height: 700 });
			await page.goto(ARTICLE);
			const menu = page.getByRole('button', {
				name: 'Menu',
				exact: true,
			});
			const search = page.locator('.DocSearch-Modal');

			for (const close of [
				() => page.keyboard.press('Escape'),
				() =>
					search
						.getByRole('button', { name: 'Close', exact: true })
						.click(),
			]) {
				await menu.click();
				await page
					.locator('.docspress-side')
					.getByRole('button', { name: 'Search' })
					.click();
				await search.getByRole('searchbox').click();
				await page.keyboard.type('widget');
				await expect(search.getByRole('searchbox')).toHaveValue(
					'widget'
				);
				await expect(menu).toHaveAttribute('aria-expanded', 'false');
				await close();
				await expect(search).toBeHidden();
				await expect(menu).toBeFocused();
			}
		});

		test('opens on the next article when a reader presses it there while it loads', async ({
			page,
		}) => {
			const script = Promise.withResolvers();
			await page.route('**/vendor/docsearch/js/**', async (route) => {
				await script.promise;
				await route.continue();
			});
			const search = page.getByRole('button', { name: 'Search' });
			const next = 'Configure the widget';

			await page.goto(ARTICLE);
			await search.click();
			await page
				.locator('.docspress-nav')
				.getByRole('link', { name: next })
				.click();
			await expect(
				page.getByRole('heading', { name: next, level: 1 })
			).toBeVisible();
			await search.click();
			script.resolve();

			await expect(
				page.locator('.DocSearch-Modal').getByRole('searchbox')
			).toBeFocused();
		});

		test('opens with the keys as soon as its script has loaded', async ({
			page,
		}) => {
			const script = Promise.withResolvers();
			await page.route('**/vendor/docsearch/js/**', async (route) => {
				await script.promise;
				await route.continue();
			});
			const next = 'Configure the widget';

			await page.goto(ARTICLE);
			await page.getByRole('button', { name: 'Search' }).click();
			// Another article drops the press, so the script loads without opening the window.
			await page
				.locator('.docspress-nav')
				.getByRole('link', { name: next })
				.click();
			await expect(
				page.getByRole('heading', { name: next, level: 1 })
			).toBeVisible();
			await page.evaluate(() => {
				document
					.querySelector('script[src*="/vendor/docsearch/js/"]')
					.addEventListener('load', () =>
						document.body.dispatchEvent(
							new window.KeyboardEvent('keydown', {
								key: 'k',
								ctrlKey: true,
								bubbles: true,
							})
						)
					);
			});
			script.resolve();

			await expect(
				page.locator('.DocSearch-Modal').getByRole('searchbox')
			).toBeFocused();
		});

		test('has one search button after an article opens from the list of docs', async ({
			page,
		}) => {
			await page.goto('/docs/');
			await page
				.getByRole('link', { name: 'Install the widget' })
				.first()
				.click();
			await expect(
				page.getByRole('heading', {
					name: 'Install the widget',
					level: 1,
				})
			).toBeVisible();

			// The button of the article may join one left from the list.
			await expect(
				page.locator('.docspress-docsearch .DocSearch-Button')
			).toHaveCount(1);
			await expect(page.locator('.DocSearch-Button')).toHaveCount(1);
		});

		test('closes when Back brings the previous article', async ({
			page,
		}) => {
			await page.setViewportSize({ width: 1280, height: 700 });
			await page.goto(ARTICLE);
			await page
				.locator('.docspress-nav')
				.getByRole('link', { name: 'Configure the widget' })
				.click();
			await expect(page).toHaveURL(/configure-the-widget/);
			await page.getByRole('button', { name: 'Search' }).click();
			await expect(page.locator('.DocSearch-Modal')).toBeVisible();

			await page.goBack();
			await expect(
				page.getByRole('heading', {
					name: 'Install the widget',
					level: 1,
				})
			).toBeVisible();
			await expect(page.locator('.DocSearch-Modal')).toBeHidden();
		});

		test('asks no server except Algolia for the search', async ({
			page,
			baseURL,
		}) => {
			const hosts = new Set();
			page.on('request', (request) =>
				hosts.add(new URL(request.url()).host)
			);
			await page.route(/algolia/, (route) =>
				route.fulfill({ json: { results: [] } })
			);

			await page.goto(ARTICLE);
			await page.getByRole('button', { name: 'Search' }).click();
			await page
				.locator('.DocSearch-Modal')
				.getByRole('searchbox')
				.fill('widget');
			await expect
				.poll(() => [...hosts].some((host) => /algolia/.test(host)))
				.toBe(true);

			expect(
				[...hosts].filter(
					(host) =>
						host !== new URL(baseURL).host && !/algolia/.test(host)
				)
			).toEqual([]);
		});
	});
});
