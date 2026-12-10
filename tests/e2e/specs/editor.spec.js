import { expect, test } from '@wordpress/e2e-test-utils-playwright';

const collectDeprecations = (page) => {
	const messages = [];
	page.on('console', (message) => {
		if (/deprecated/.test(message.text())) {
			messages.push(message.text());
		}
	});
	return messages;
};

test.describe('Editors', () => {
	test('a template fills a new Docs sidebar and uses nothing WordPress deprecates', async ({
		admin,
		editor,
		page,
	}) => {
		const deprecations = collectDeprecations(page);
		await admin.visitSiteEditor({
			postId: 'docspress/docspress//single-docs',
			postType: 'wp_template',
			canvas: 'edit',
		});
		await expect(
			editor.canvas.locator('[data-type="docspress/sidebar"]')
		).toBeVisible();

		await editor.insertBlock({ name: 'docspress/sidebar' });
		const added = editor.canvas
			.locator('[data-type="docspress/sidebar"]')
			.last();
		for (const name of [
			'documentation-switcher',
			'search',
			'article-navigation',
		]) {
			await expect(
				added.locator(`[data-type="docspress/${name}"]`)
			).toHaveCount(1);
		}
		expect(deprecations).toEqual([]);
	});

	test('the article options use nothing WordPress deprecates', async ({
		admin,
		editor,
		page,
		requestUtils,
	}) => {
		const deprecations = collectDeprecations(page);
		const [article] = await requestUtils.rest({
			path: '/wp/v2/docs',
			params: { slug: 'install-the-widget' },
		});
		await admin.editPost(article.id);
		await editor.openDocumentSettingsSidebar();
		const options = page.getByRole('button', { name: 'DocsPress Options' });
		if ((await options.getAttribute('aria-expanded')) === 'false') {
			await options.click();
		}
		await expect(
			page.getByRole('textbox', { name: 'Nav Title' })
		).toBeVisible();
		expect(deprecations).toEqual([]);
	});
});
