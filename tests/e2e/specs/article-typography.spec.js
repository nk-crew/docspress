import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { ARTICLE } from '../utils/docs';
import { saveArticleTemplate } from '../utils/templates';

test.use({ storageState: { cookies: [], origins: [] } });

test('article and navigation follow the template typography', async ({
	page,
	requestUtils,
}) => {
	await page.setViewportSize({ width: 1800, height: 900 });
	const styles = JSON.stringify({
		style: {
			typography: { fontSize: '20px', lineHeight: '2' },
			color: { text: '#123456' },
		},
	});
	try {
		await saveArticleTemplate(
			requestUtils,
			`<!-- wp:group {"className":"docspress-help-center"} -->
			<div class="wp-block-group docspress-help-center">
			<!-- wp:docspress/article-navigation ${styles} /-->
			<!-- wp:post-content {"className":"docspress-content","style":{"typography":{"fontSize":"20px"}}} /-->
			<!-- wp:docspress/table-of-contents ${styles} /-->
			</div><!-- /wp:group -->`
		);
		await page.goto(ARTICLE);
		for (const selector of ['.docspress-nav', '.docspress-toc']) {
			const link = page.locator(`${selector} ul a`).first();
			await expect(link).toHaveCSS('font-size', '20px');
			await expect(link).toHaveCSS('line-height', '40px');
			await expect(page.locator(`${selector} h2`).first()).toHaveCSS(
				'color',
				'rgb(18, 52, 86)'
			);
		}
		await expect(page.locator('.docspress-content p').first()).toHaveCSS(
			'font-size',
			'20px'
		);
		await expect(page.locator('.docspress-content h2').first()).toHaveCSS(
			'font-size',
			'30px'
		);
	} finally {
		await requestUtils.deleteAllTemplates('wp_template');
	}
});

test('saved Global Styles override the article defaults', async ({
	page,
	requestUtils,
}) => {
	await page.setViewportSize({ width: 1800, height: 900 });
	const id = await requestUtils.getCurrentThemeGlobalStylesPostId();
	try {
		await requestUtils.rest({
			method: 'POST',
			path: `/wp/v2/global-styles/${id}`,
			data: {
				styles: {
					typography: { fontSize: '20px' },
					elements: { h2: { typography: { fontSize: '32px' } } },
				},
			},
		});
		for (const template of [null, '<!-- wp:docspress/help-center /-->']) {
			if (template) {
				await saveArticleTemplate(requestUtils, template);
			}
			await page.goto(ARTICLE);
			await expect(
				page.locator('.docspress-content p').first()
			).toHaveCSS('font-size', '20px');
			await expect(
				page.locator('.docspress-content h2').first()
			).toHaveCSS('font-size', '32px');
		}
	} finally {
		await requestUtils.resetThemeGlobalStyles();
		await requestUtils.deleteAllTemplates('wp_template');
	}
});
