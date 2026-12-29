import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import {
	ARTICLE,
	expectDocSearchOnDemand,
	openCachedArticle,
	useDocSearch,
	useSuggestions,
} from '../utils/docs';
import {
	createInteractiveDocs,
	deleteDocs,
	expectLightbox,
	startBlocksAfterLoad,
} from '../utils/interactive-docs';

// Readers have no WordPress account.
test.use({ storageState: { cookies: [], origins: [] } });

test.describe('DocsPress 2.x templates', () => {
	test.beforeAll(async ({ requestUtils }) => {
		await requestUtils.activateTheme('docspress-2x');
	});

	test.afterAll(async ({ requestUtils }) => {
		await requestUtils.activateTheme('twentytwentyfive');
	});

	const title = (page, name) => page.getByRole('heading', { name, level: 1 });
	const openArticle = (page, name) =>
		page
			.locator('.docspress-nav-list')
			.getByRole('link', { name, exact: true })
			.click();

	test('switch articles without a page load and follow Back and Forward', async ({
		page,
	}) => {
		const loads = [];
		page.on('load', () => loads.push(page.url()));

		await page.goto(ARTICLE);
		await openArticle(page, 'Configure the widget');
		await expect(title(page, 'Configure the widget')).toBeVisible();
		await expect(page).toHaveURL(/configure-the-widget/);

		await page.goBack();
		await expect(title(page, 'Install the widget')).toBeVisible();
		await page.goForward();
		await expect(title(page, 'Configure the widget')).toBeVisible();
		expect(loads).toHaveLength(1);

		await page.reload();
		await page.goBack();
		await expect(page).toHaveURL(/install-the-widget/);
		await expect(title(page, 'Install the widget')).toBeVisible();
	});

	const changeNextArticle = (page, change) =>
		page.route('**/configure-the-widget/', async (route) => {
			const response = await route.fetch();
			await route.fulfill({
				response,
				body: change(await response.text()),
			});
		});
	const addToArticle = (html, content) =>
		html.replace('<div class="entry-content">', `$&${content}`);

	test('load only the images of the article from the next page', async ({
		page,
	}) => {
		const images = [];
		page.on('request', (request) => {
			if (request.resourceType() === 'image') {
				images.push(new URL(request.url()).pathname);
			}
		});
		await changeNextArticle(page, (html) =>
			addToArticle(html, '<img src="/inside.png">').replace(
				'</body>',
				'<img src="/outside.png"></body>'
			)
		);

		await page.goto(ARTICLE);
		await openArticle(page, 'Configure the widget');
		await expect(title(page, 'Configure the widget')).toBeVisible();
		await expect.poll(() => images).toContain('/inside.png');
		expect(images).not.toContain('/outside.png');
	});

	test('leave a link to a text file to the browser', async ({ page }) => {
		const loads = [];
		page.on('load', () => loads.push(page.url()));
		await page.route('**/configure-the-widget/', async (route) => {
			const response = await route.fetch();
			await route.fulfill({ response, contentType: 'text/plain' });
		});

		await page.goto(ARTICLE);
		await openArticle(page, 'Configure the widget');
		// The browser can take the page it opens from a prefetch, past the route above.
		await expect.poll(() => loads.length).toBe(2);
	});

	test('keep the text for readers without scripts hidden', async ({
		page,
	}) => {
		await changeNextArticle(page, (html) =>
			addToArticle(
				html,
				'<p>Before<noscript><div>Without scripts</div></noscript></p>'
			).replace(
				/<body[^>]*>/,
				'$&<noscript><div class="docspress-single-ajax">Fallback</div></noscript>'
			)
		);

		await page.goto(ARTICLE);
		await openArticle(page, 'Configure the widget');
		await expect(page.getByText('Before')).toBeVisible();
		await expect(page.getByText('Without scripts')).toBeHidden();
	});

	test.describe('with interactive blocks', () => {
		let docs = [];

		test.beforeAll(async ({ requestUtils }) => {
			docs = await createInteractiveDocs(requestUtils);
		});
		test.afterAll(({ requestUtils }) => deleteDocs(requestUtils, docs));

		test('load the page for an article that has them', async ({ page }) => {
			await startBlocksAfterLoad(page);
			await page.goto('/docs/blocks/only-text/');
			await openArticle(page, 'First blocks');
			await expect(title(page, 'First blocks')).toBeVisible();
			await expectLightbox(page);
			await openArticle(page, 'Only text');
			await expect(title(page, 'Only text')).toBeVisible();
			await page.goBack();
			await expect(title(page, 'First blocks')).toBeVisible();
			await expectLightbox(page);
		});
	});

	test('keep the page when a hash follows a changed query', async ({
		page,
	}) => {
		const loads = [];
		page.on('load', () => loads.push(page.url()));

		await page.goto(`${ARTICLE}?utm_source=letter`);
		await page.evaluate(() => {
			window.history.replaceState(null, '', window.location.pathname);
			window.location.hash = 'updates';
		});
		await openArticle(page, 'Configure the widget');
		await expect(title(page, 'Configure the widget')).toBeVisible();
		expect(loads).toHaveLength(1);

		await page.goBack();
		await expect(title(page, 'Install the widget')).toBeVisible();
	});

	test.describe('with DocSearch', () => {
		test.beforeAll(({ requestUtils }) => useDocSearch(requestUtils, true));
		test.afterAll(({ requestUtils }) => useDocSearch(requestUtils, false));

		test('load DocSearch when a reader opens it', ({ page }) =>
			expectDocSearchOnDemand(page));

		test('keep the search button inside the sidebar', async ({ page }) => {
			await page.goto(ARTICLE);
			const box = (selector) => page.locator(selector).boundingBox();
			await expect(page.locator('.DocSearch-Button')).toBeVisible();
			const button = await box('.DocSearch-Button');
			const sidebar = await box('.docspress-docsearch');
			expect(button.x + button.width).toBeLessThanOrEqual(
				sidebar.x + sidebar.width
			);
			expect(button.height).toBe(42);
		});

		test('keep the search of every article working', async ({ page }) => {
			const dialog = page.locator('.DocSearch-Modal');
			const closeSearch = async () => {
				await expect(dialog).toHaveCount(1);
				await expect(dialog.getByRole('searchbox')).toBeFocused();
				// The field has the focus a frame before DocSearch listens to Escape.
				await expect(async () => {
					await page.keyboard.press('Escape');
					await expect(dialog).toHaveCount(0, { timeout: 500 });
				}).toPass();
			};
			const openSearch = async () => {
				await page.getByRole('button', { name: 'Search' }).click();
				await closeSearch();
				// DocSearch 4 leaves / alone while a button has focus.
				await page.locator('h1').click();
				// DocSearch listens again a moment after its dialog is gone.
				await expect(async () => {
					await page.keyboard.press('/');
					await expect(dialog).toHaveCount(1, { timeout: 500 });
				}).toPass();
				await closeSearch();
			};

			await page.goto(ARTICLE);
			await openSearch();
			await openArticle(page, 'Configure the widget');
			await expect(title(page, 'Configure the widget')).toBeVisible();
			await openSearch();
			await page.getByRole('button', { name: 'Search' }).click();
			await expect(dialog).toHaveCount(1);
			await page.goBack();
			await expect(title(page, 'Install the widget')).toBeVisible();
			await expect(dialog).toHaveCount(0);
			await openSearch();
		});
	});

	test('search the docs and take a vote', async ({ page }) => {
		await page.goto(ARTICLE);
		await page.getByRole('searchbox').fill('Configure');
		await page
			.locator('.docspress-search-form-result')
			.getByRole('link', { name: /Configure the widget/ })
			.click();
		await expect(title(page, 'Configure the widget')).toBeVisible();

		await page
			.locator('.docspress-single-feedback')
			.getByRole('link', { name: 'Yes' })
			.click();
		await expect(page.getByText('Thank you for feedback!')).toBeVisible();
	});

	test.describe('with suggestions', () => {
		test.beforeAll(({ requestUtils }) =>
			useSuggestions(requestUtils, true)
		);
		test.afterAll(({ requestUtils }) =>
			useSuggestions(requestUtils, false)
		);

		test('send the type of a vote with the suggestion as it is', async ({
			page,
		}) => {
			await page.goto(ARTICLE);
			const vote = page
				.locator('.docspress-single-feedback')
				.getByRole('link', { name: 'No' });
			await vote.evaluate((link) => {
				link.dataset.type = 'not "quite"';
			});
			await vote.click();
			await expect(
				page.getByPlaceholder('Your suggestions')
			).toBeVisible();
			await expect(page.locator('[name="feedback_type"]')).toHaveValue(
				'not "quite"'
			);
		});

		test('take a vote and a suggestion on a page from an old cache', async ({
			page,
		}) => {
			await openCachedArticle(page);
			await page
				.locator('.docspress-single-feedback')
				.getByRole('link', { name: 'No' })
				.click();
			await expect(
				page.getByText('Thank you for feedback!')
			).toBeVisible();

			const suggestion = page.getByPlaceholder('Your suggestions');
			const send = page.getByRole('button', { name: 'Send' });

			await suggestion.fill('Show the old theme.');
			await page.route('**/admin-ajax.php', (route) => route.abort());
			await send.click();
			await expect(page.getByRole('alert')).toHaveText(
				'Something went wrong. Please try again.'
			);
			await expect(suggestion).toHaveValue('Show the old theme.');

			await page.unroute('**/admin-ajax.php');
			await send.click();
			await expect(
				page.getByText('Thank you for suggestions!')
			).toBeVisible();
		});
	});
});
