import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { ARTICLE, useDocSearch } from '../utils/docs';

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
