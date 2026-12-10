import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { ARTICLE } from '../utils/docs';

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
		const saveSearch = (requestUtils, values) =>
			requestUtils.rest({
				method: 'PATCH',
				path: '/docspress/v1/manager/settings/articles',
				data: { values },
			});

		test.beforeAll(({ requestUtils }) =>
			saveSearch(requestUtils, {
				sidebar_show_search: 'docsearch',
				docsearch_app_id: 'app',
				docsearch_api_key: 'key',
				docsearch_index_name: 'docs',
			})
		);

		test.afterAll(({ requestUtils }) =>
			saveSearch(requestUtils, {
				sidebar_show_search: 'on',
				docsearch_app_id: '',
				docsearch_api_key: '',
				docsearch_index_name: '',
			})
		);

		test('keep the search of every article working', async ({ page }) => {
			await page.route(/@docsearch\/js/, (route) =>
				route.fulfill({
					contentType: 'text/javascript',
					body: `window.docsearch = ({ container }) => {
						const open = () => {
							const dialog = document.createElement('div');
							dialog.role = 'dialog';
							dialog.textContent = 'DocSearch dialog';
							document.body.append(dialog);
						};
						const button = document.createElement('button');
						button.textContent = 'DocSearch';
						button.addEventListener('click', open);
						window.addEventListener('keydown', open);
						container.replaceChildren(button);
					};`,
				})
			);
			const dialog = page.getByRole('dialog');
			const openSearch = async () => {
				await page.getByRole('button', { name: 'DocSearch' }).click();
				await expect(dialog).toHaveCount(1);
				await dialog.evaluate((node) => node.remove());

				await page.keyboard.press('/');
				await expect(dialog).toHaveCount(1);
				await dialog.evaluate((node) => node.remove());
			};

			await page.goto(ARTICLE);
			await openSearch();
			await openArticle(page, 'Configure the widget');
			await expect(title(page, 'Configure the widget')).toBeVisible();
			await openSearch();
			await page.goBack();
			await expect(title(page, 'Install the widget')).toBeVisible();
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
});
