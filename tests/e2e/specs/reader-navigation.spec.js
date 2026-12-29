import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import {
	createInteractiveDocs,
	deleteDocs,
	expectAccordion,
	expectLightbox,
	startBlocksAfterLoad,
} from '../utils/interactive-docs';

// Readers have no WordPress account.
test.use({ storageState: { cookies: [], origins: [] } });

const setCustomScript = (requestUtils, code) =>
	requestUtils.rest({
		method: 'PATCH',
		path: '/docspress/v1/manager/settings/articles',
		data: { values: { ajax_custom_js: code } },
	});

const open = async (page, name) => {
	await page
		.locator('.docspress-nav')
		.getByRole('link', { name, exact: true })
		.click();
	await expect(
		page.getByRole('heading', { name, level: 1, exact: true })
	).toBeVisible();
};

const countLoads = (page) => {
	const loads = [];
	page.on('load', () => loads.push(page.url()));
	return loads;
};

// Loading by the WordPress router and by the reader itself end at the same position.
async function expectPageLoadPositions(page) {
	// Every position painted since the last call, once the page rests at `top`.
	const positionsUntil = async (top) => {
		await expect
			.poll(() => page.evaluate(() => window.positions.at(-1)))
			.toBe(top);
		return page.evaluate(() => [...new Set(window.positions.splice(0))]);
	};
	const scrollTo = async (top) => {
		await page.evaluate(
			(y) => window.scrollTo({ top: y, behavior: 'instant' }),
			top
		);
		await positionsUntil(top);
	};

	await page.goto('/docs/blocks/only-text/');
	await page.evaluate(() => {
		// The router switches off the style elements that the opened page does not have.
		const theme = new CSSStyleSheet();
		theme.replaceSync(
			'html { scroll-behavior: smooth } html :target { scroll-margin-top: 90px }'
		);
		document.adoptedStyleSheets = [theme];
	});
	await page.evaluate(() => {
		window.positions = [];
		const watch = () => {
			window.positions.push(Math.round(window.scrollY));
			window.requestAnimationFrame(watch);
		};
		watch();
	});

	await scrollTo(700);
	await open(page, 'Short text');
	expect((await positionsUntil(0)).slice(-2)).toEqual([700, 0]);

	await page.goBack();
	await expect(page).toHaveURL(/only-text/);
	// The browser may first cut the position to the height of the short article.
	expect((await positionsUntil(700)).length).toBeLessThan(4);

	await open(page, 'Short text');
	await positionsUntil(0);
	await page
		.locator('.docspress-nav')
		.getByRole('link', { name: 'Only text', exact: true })
		.evaluate((link) => {
			link.hash = '2-connect';
		});
	await open(page, 'Only text');
	const target = await page
		.getByRole('heading', { name: '2. Connect' })
		.evaluate((heading) =>
			Math.round(
				heading.getBoundingClientRect().top + window.scrollY - 90
			)
		);
	expect(target).toBeGreaterThan(0);
	expect(await positionsUntil(target)).toEqual([0, target]);
}

test.describe('Reader navigation', () => {
	test('gives custom code the session of a reader on the docs page only', async ({
		request,
		requestUtils,
	}) => {
		const script =
			'/wp-admin/admin-ajax.php?action=docspress_ajax_custom_script';
		const read = async (session, url) =>
			(await session.get(new URL(url, requestUtils.baseURL).href)).text();
		await setCustomScript(requestUtils, 'void new_page;');
		try {
			const signedIn = await read(requestUtils.request, script);
			expect(signedIn).toContain('void new_page;');
			expect(signedIn).toContain('"ajaxurl"');
			expect(signedIn).not.toMatch(/"(search_)?nonce":/);

			const page = await read(
				requestUtils.request,
				'/docs/blocks/only-text/'
			);
			expect(page).toMatch(
				/window\.docspress_vars \|\| .*"search_nonce":"\w+"/
			);

			// Every visitor has the same nonce, and a page from a cache needs a fresh one.
			expect(await read(request, script)).toMatch(/"nonce":"\w+"/);
		} finally {
			await setCustomScript(requestUtils, '');
		}
	});

	let docs = [];

	test.beforeAll(async ({ requestUtils }) => {
		docs = await createInteractiveDocs(requestUtils);
	});

	test.afterAll(({ requestUtils }) => deleteDocs(requestUtils, docs));

	test('starts the interactive blocks of every article it opens', async ({
		page,
	}) => {
		const loads = countLoads(page);
		const question = page.getByRole('button', { name: 'Question' });

		await page.goto('/docs/blocks/only-text/');
		await open(page, 'First blocks');
		await expectLightbox(page);
		await expectAccordion(question);

		await open(page, 'Second blocks');
		await expect(question).toHaveAttribute('aria-expanded', 'false');
		await expectLightbox(page);

		await page.goBack();
		await expect(page).toHaveURL(/first-blocks/);
		await expectLightbox(page);
		expect(loads).toHaveLength(1);
	});

	test('leaves a link to a text file to the browser', async ({ page }) => {
		const loads = countLoads(page);
		await page.route('**/short-text/', async (route) => {
			const response = await route.fetch();
			await route.fulfill({ response, contentType: 'text/plain' });
		});

		await page.goto('/docs/blocks/only-text/');
		await page
			.locator('.docspress-nav')
			.getByRole('link', { name: 'Short text', exact: true })
			.click();
		// The browser can take the page it opens from a prefetch, past the route above.
		await expect.poll(() => loads.length).toBe(2);
	});

	test.describe('with custom JavaScript', () => {
		test.beforeAll(({ requestUtils }) =>
			setCustomScript(requestUtils, 'window.articleLoaded = new_page;')
		);
		test.afterAll(({ requestUtils }) => setCustomScript(requestUtils, ''));

		test('loads the page for an article with interactive blocks', async ({
			page,
		}) => {
			const loads = countLoads(page);

			await startBlocksAfterLoad(page);
			await page.goto('/docs/blocks/only-text/');
			await open(page, 'Short text');
			expect(loads).toHaveLength(1);

			await open(page, 'First blocks');
			await expectLightbox(page);
			await open(page, 'Second blocks');
			await expectLightbox(page);
			await page.goBack();
			await expect(page).toHaveURL(/first-blocks/);
			await expectLightbox(page);
		});

		test('lands like a page load in a theme with smooth scrolling', ({
			page,
		}) => expectPageLoadPositions(page));
	});

	test('lands like a page load in a theme with smooth scrolling', ({
		page,
	}) => expectPageLoadPositions(page));
});
