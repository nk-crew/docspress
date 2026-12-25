import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { ARTICLE, openCachedArticle, useSuggestions } from '../utils/docs';

test.use({
	storageState: { cookies: [], origins: [] },
	launchOptions: { ignoreDefaultArgs: ['--hide-scrollbars'] },
});

const refuseClipboard = (page) =>
	page.evaluate(() => {
		const refuse = () => Promise.reject(new Error('Refused'));
		window.realClipboard = navigator.clipboard;
		Object.defineProperty(navigator, 'clipboard', {
			value: { write: refuse, writeText: refuse },
		});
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

		await refuseClipboard(page);
		await page.evaluate(() => {
			document.execCommand = () => false;
		});
		await button.click();
		await expect(control.locator('[data-copy="failed"]')).toHaveText(
			'Copy page'
		);
		const dialog = page.getByRole('dialog', { name: 'Page as Markdown' });
		await expect(dialog.getByText('Copy failed')).toBeVisible();
		await expect(dialog).toContainText('# Install the widget');
	});

	test('copying without the Clipboard API works and leaves an open search alone', async ({
		page,
		context,
	}) => {
		await context.grantPermissions(['clipboard-read', 'clipboard-write']);
		await page.goto(ARTICLE);
		await refuseClipboard(page);
		const button = page.getByRole('button', {
			name: 'Copy page',
			exact: true,
		});

		await button.click();
		await expect(
			page.locator('.docspress-copy').getByRole('status')
		).toHaveText('Copied');
		expect(
			await page.evaluate(() => window.realClipboard.readText())
		).toContain('# Install the widget');
		await expect(button).toBeFocused();

		let answer;
		await page.route(/\.md$|format=markdown/, async (route) => {
			await new Promise((resolve) => {
				answer = resolve;
			});
			await route.continue();
		});
		await button.click();
		await expect.poll(() => Boolean(answer)).toBe(true);
		await page.keyboard.press('/');
		await page.keyboard.type('ab');
		answer();
		await expect(
			page.locator('.docspress-copy [data-copy="failed"]')
		).toBeAttached();
		await page.keyboard.type('cd');
		await expect(page.getByRole('combobox')).toHaveValue('abcd');
	});

	test('a copy result stays with its article', async ({ page, context }) => {
		await context.grantPermissions(['clipboard-read', 'clipboard-write']);
		await page.goto(ARTICLE);
		await page
			.getByRole('button', { name: 'Copy page', exact: true })
			.click();
		const result = page.locator('.docspress-copy [data-copy]');
		await expect(result).toHaveCount(1);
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
		expect(await result.count()).toBe(0);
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

	test('a vote is remembered after a vote on another article', async ({
		page,
	}) => {
		const other = ARTICLE.replace(
			'install-the-widget',
			'configure-the-widget'
		);
		const vote = async (url, name, reply) => {
			await page.goto(url);
			const feedback = page.locator('.docspress-feedback');
			await feedback.getByRole('button', { name, exact: true }).click();
			await expect(
				feedback.locator('.docspress-feedback-status')
			).toHaveText(reply);
		};
		const recorded = "Sorry, you've already recorded your feedback!";

		await vote(ARTICLE, 'Yes', 'Thank you for feedback!');
		await vote(other, 'No', 'Thank you for feedback!');
		await vote(ARTICLE, 'Yes', recorded);
		await vote(other, 'No', recorded);
		await vote(ARTICLE, 'No', 'Thank you for feedback!');
		await vote(other, 'No', recorded);
	});

	test('a vote is remembered by a reader with hundreds of votes', async ({
		page,
		context,
		baseURL,
	}) => {
		// Exactly the 4096 bytes a browser keeps, name included.
		const votes = Array.from(
			{ length: 214 },
			(_, i) => `${(i < 15 ? 100001 : 10001) + i}|positive`
		);
		await context.addCookies([
			{
				name: 'docspress_response',
				value: encodeURIComponent(votes.join(',')),
				url: baseURL,
			},
		]);
		for (const reply of [
			'Thank you for feedback!',
			"Sorry, you've already recorded your feedback!",
		]) {
			await page.goto(ARTICLE);
			const feedback = page.locator('.docspress-feedback');
			await feedback
				.getByRole('button', { name: 'Yes', exact: true })
				.click();
			await expect(
				feedback.locator('.docspress-feedback-status')
			).toHaveText(reply);
		}
	});

	test.describe('with suggestions', () => {
		test.beforeAll(({ requestUtils }) =>
			useSuggestions(requestUtils, true)
		);
		test.afterAll(({ requestUtils }) =>
			useSuggestions(requestUtils, false)
		);

		test('a page from an old cache takes a vote and a suggestion', async ({
			page,
		}) => {
			await openCachedArticle(page);
			const feedback = page.locator('.docspress-feedback');
			const status = feedback.getByRole('status');

			await feedback.getByRole('button', { name: 'No' }).click();
			await expect(status).toHaveText('Thank you for feedback!');

			const suggestion = feedback.getByLabel(
				'What was missing or wrong?'
			);
			const send = feedback.getByRole('button', { name: 'Send' });

			await suggestion.fill('Show the block.');
			await page.route('**/admin-ajax.php', (route) => route.abort());
			await send.click();
			await expect(status).toHaveText(
				'Something went wrong. Please try again.'
			);
			await expect(suggestion).toHaveValue('Show the block.');

			await page.unroute('**/admin-ajax.php');
			await send.click();
			await expect(status).toHaveText('Thank you for suggestions!');
		});
	});
});
