import { expect } from '@wordpress/e2e-test-utils-playwright';

const heading = (text) =>
	`<!-- wp:heading --><h2 class="wp-block-heading">${text}</h2><!-- /wp:heading -->`;
const paragraph = (text) =>
	`<!-- wp:paragraph --><p>${text}</p><!-- /wp:paragraph -->`;

export const ARTICLE = '/docs/acme-widget/getting-started/install-the-widget/';
export const ARTICLE_WITHOUT_HEADINGS =
	'/docs/acme-widget/getting-started/configure-the-widget/';

export function createDoc(
	requestUtils,
	{ title, parent = 0, order = 0, content = '' }
) {
	return requestUtils.rest({
		method: 'POST',
		path: '/wp/v2/docs',
		data: { title, parent, content, menu_order: order, status: 'publish' },
	});
}

/**
 * One documentation with two collections, a shared article, a category and a feedback entry.
 */
export async function createDocs(requestUtils) {
	const documentation = await createDoc(requestUtils, {
		title: 'Acme Widget',
	});
	const collection = await createDoc(requestUtils, {
		title: 'Getting Started',
		parent: documentation.id,
		order: 1,
	});
	const article = await createDoc(requestUtils, {
		title: 'Install the widget',
		parent: collection.id,
		order: 1,
		content: ['Requirements', 'First launch', 'Permissions', 'Updates']
			.map(
				(title) =>
					heading(title) +
					paragraph(
						'Open your workspace and activate the widget. '.repeat(
							30
						)
					)
			)
			.join(''),
	});
	await createDoc(requestUtils, {
		title: 'Configure the widget',
		parent: collection.id,
		order: 2,
		content: paragraph('Configure a widget for your workspace.'),
	});
	const reference = await createDoc(requestUtils, {
		title: 'Reference',
		parent: documentation.id,
		order: 2,
	});
	await createDoc(requestUtils, {
		title: 'Compatibility',
		parent: reference.id,
		content: paragraph('What the widget works with.'),
	});

	const categories = await requestUtils.rest({
		path: '/wp/v2/docs_category',
	});
	if (!categories.length) {
		await requestUtils.rest({
			method: 'POST',
			path: '/wp/v2/docs_category',
			data: { name: 'Guides' },
		});
	}
	await requestUtils.rest({
		method: 'POST',
		path: '/docspress/v1/manager/docs',
		data: { kind: 'shared', title: 'License terms' },
	});
	await useSuggestions(requestUtils, true);
	await requestUtils.rest({
		method: 'POST',
		path: '/docspress/v1/feedback',
		data: {
			article: article.id,
			comment: 'Explain how to move the widget.',
		},
	});
	await useSuggestions(requestUtils, false);
}

export function useDocSearch(requestUtils, on) {
	return requestUtils.rest({
		method: 'PATCH',
		path: '/docspress/v1/manager/settings/articles',
		data: {
			values: {
				sidebar_show_search: on ? 'docsearch' : 'on',
				docsearch_app_id: on ? 'app' : '',
				docsearch_api_key: on ? 'key' : '',
				docsearch_index_name: on ? 'docs' : '',
			},
		},
	});
}

/**
 * Open DocSearch in each way it has, on a page that has just loaded.
 */
export async function expectDocSearchOnDemand(page) {
	const loads = [];
	page.on('request', (request) => {
		if (request.url().includes('/vendor/docsearch/js/')) {
			loads.push(request.url());
		}
	});
	await page.route(/algolia/, (route) =>
		route.fulfill({ json: { results: [] } })
	);

	for (const open of [
		() => page.getByRole('button', { name: 'Search' }).click(),
		() => page.keyboard.press('ControlOrMeta+k'),
		() => page.keyboard.press('/'),
	]) {
		loads.length = 0;
		await page.goto(ARTICLE, { waitUntil: 'networkidle' });
		await expect(
			page.getByRole('button', { name: 'Search' })
		).toBeVisible();
		expect(loads).toEqual([]);

		await open();
		await expect(
			page.locator('.DocSearch-Modal').getByRole('searchbox')
		).toBeFocused();
		await page.keyboard.type('widget');
		await expect(
			page.locator('.DocSearch-Modal').getByRole('searchbox')
		).toHaveValue('widget');
		expect(loads).toHaveLength(1);
	}
}

export function useSuggestions(requestUtils, on) {
	return requestUtils.rest({
		method: 'PATCH',
		path: '/docspress/v1/manager/settings/articles',
		data: { values: { show_feedback_suggestion: on } },
	});
}

/**
 * Give an article the nonce it has after days in a page cache.
 */
export async function openCachedArticle(page) {
	await page.route(`**${ARTICLE}`, async (route) => {
		const response = await route.fetch();
		const html = await response.text();

		await route.fulfill({
			response,
			body: html.replace(/("nonce":|data-nonce=)"\w+"/g, '$1"expired"'),
		});
	});
	await page.goto(ARTICLE);
}
