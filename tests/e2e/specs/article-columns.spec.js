import { readFileSync } from 'node:fs';
import path from 'node:path';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { ARTICLE, ARTICLE_WITHOUT_HEADINGS } from '../utils/docs';
import { saveArticleTemplate } from '../utils/templates';

// DocsPress Pro runs these specs from its own root, so the path cannot depend on the working directory.
const template = readFileSync(
	path.join(__dirname, '../../../templates/block-templates/single-docs.html'),
	'utf8'
);

test.use({ storageState: { cookies: [], origins: [] } });
test.afterEach(({ requestUtils }) =>
	requestUtils.deleteAllTemplates('wp_template')
);

function sizedColumns(widths) {
	let content = template.replace(
		'"blockGap":{"left":"0"',
		'"blockGap":{"left":"24px"'
	);
	for (const [column, width] of Object.entries(widths)) {
		content = content
			.replace(
				`wp:column {"className":"docspress-col-${column}"`,
				`wp:column {"width":"${width}","className":"docspress-col-${column}"`
			)
			.replace(
				`wp-block-column docspress-col-${column}">`,
				`wp-block-column docspress-col-${column}" style="flex-basis:${width}">`
			);
	}
	return content;
}

test('saved column widths and gap override the article defaults', async ({
	page,
	requestUtils,
}) => {
	await page.setViewportSize({ width: 1440, height: 900 });
	const content = sizedColumns({ side: '240px', toc: '192px' });
	await saveArticleTemplate(requestUtils, content);
	await page.goto(ARTICLE);
	await expect(page.locator('.docspress-col-side')).toHaveCSS(
		'width',
		'240px'
	);
	await expect(page.locator('.docspress-col-toc')).toHaveCSS(
		'width',
		'192px'
	);
	await expect(page.locator('.docspress-layout')).toHaveCSS(
		'column-gap',
		'24px'
	);
});

test('percentage widths share one row with a column gap', async ({
	page,
	requestUtils,
}) => {
	await page.setViewportSize({ width: 1440, height: 900 });
	await saveArticleTemplate(
		requestUtils,
		sizedColumns({ side: '25%', main: '50%', toc: '25%' })
	);
	await page.goto(ARTICLE);
	const side = await page.locator('.docspress-col-side').boundingBox();
	const toc = await page.locator('.docspress-col-toc').boundingBox();
	expect(toc.y).toBe(side.y);
	expect(toc.x + toc.width).toBe(1440);
});

function constrainedColumns(width) {
	return template
		.replace(
			'"layout":{"type":"default"}',
			`"layout":{"type":"constrained","contentSize":"${width}"}`
		)
		.replace('wp:columns {"align":"full",', 'wp:columns {')
		.replace('wp-block-columns alignfull', 'wp-block-columns');
}

test('the only contents block remains visible beside the article', async ({
	page,
	requestUtils,
}) => {
	await page.setViewportSize({ width: 1440, height: 900 });
	await saveArticleTemplate(
		requestUtils,
		constrainedColumns('1150px').replace(
			/<!-- wp:docspress\/table-of-contents {"collapsible".*?-->/,
			''
		)
	);
	await page.goto(ARTICLE);
	await expect(page.locator('.docspress-toc')).toBeVisible();
});

test('a narrow Columns block uses the phone menu on a wide screen', async ({
	page,
	requestUtils,
}) => {
	await page.setViewportSize({ width: 1440, height: 900 });
	await saveArticleTemplate(requestUtils, constrainedColumns('800px'));
	await page.goto(ARTICLE);
	await expect(page.locator('.docspress-layout')).toHaveCSS('width', '800px');
	await expect(page.locator('.docspress-bar')).toBeVisible();
	await expect(page.locator('.docspress-otp')).toBeVisible();
	await expect(page.locator('.docspress-toc')).toBeHidden();
});

test('only removing a column frees its space', async ({
	page,
	requestUtils,
}) => {
	await page.setViewportSize({ width: 1440, height: 900 });
	await page.goto(ARTICLE_WITHOUT_HEADINGS);
	const main = page.locator('.docspress-col-main');
	const box = await main.boundingBox();
	expect(Math.round(box.x * 2 + box.width)).toBe(1440);
	for (const rail of ['side', 'toc']) {
		const start = template.indexOf(
			`<!-- wp:column {"className":"docspress-col-${rail}"`
		);
		const end = '<!-- /wp:column -->';
		await saveArticleTemplate(
			requestUtils,
			template.slice(0, start) +
				template.slice(template.indexOf(end, start) + end.length)
		);
		await page.goto(ARTICLE);
		const article = await main.boundingBox();
		expect(rail === 'side' ? article.x : article.x + article.width).toBe(
			rail === 'side' ? 0 : 1440
		);
	}
});

test('Stack on mobile can be disabled without squeezing the menu', async ({
	page,
	requestUtils,
}) => {
	await page.setViewportSize({ width: 390, height: 844 });
	const unstacked = template
		.replace('wp:columns {', 'wp:columns {"isStackedOnMobile":false,')
		.replace(
			'wp-block-columns alignfull',
			'wp-block-columns is-not-stacked-on-mobile alignfull'
		);
	await saveArticleTemplate(requestUtils, unstacked);
	await page.goto(ARTICLE);
	await expect(page.locator('.docspress-bar')).toHaveCSS('width', '390px');
	await expect(page.locator('.docspress-col-main')).toHaveCSS(
		'width',
		'390px'
	);
	await saveArticleTemplate(
		requestUtils,
		unstacked.replace(
			/<!-- wp:docspress\/sidebar -->[\s\S]*?<!-- \/wp:docspress\/sidebar -->/,
			'<!-- wp:paragraph --><p>Links</p><!-- /wp:paragraph -->'
		)
	);
	await page.goto(ARTICLE);
	const side = await page.locator('.docspress-col-side').boundingBox();
	const main = await page.locator('.docspress-col-main').boundingBox();
	expect(main.x).toBe(side.width);
	expect(main.y).toBe(side.y);
});

test('the main column sets the title, prose and wide block widths together', async ({
	page,
	requestUtils,
}) => {
	await page.setViewportSize({ width: 1800, height: 900 });
	const [article] = await requestUtils.rest({
		path: '/wp/v2/docs',
		params: { slug: 'install-the-widget', context: 'edit' },
	});
	const path = `/wp/v2/docs/${article.id}`;
	try {
		await requestUtils.rest({
			method: 'POST',
			path,
			data: {
				content:
					article.content.raw +
					'<!-- wp:group {"align":"wide"} --><div class="wp-block-group alignwide"><!-- wp:paragraph --><p>Wide</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
			},
		});
		await saveArticleTemplate(
			requestUtils,
			template
				.replace('"44rem"', '"560px","justifyContent":"left"')
				.replace('"100%"', '"820px"')
				.replace(
					'"style":{"spacing":{"blockGap":"0"}}',
					'"style":{"spacing":{"blockGap":"0"},"@tablet":{"layout":{"contentSize":"420px"}}}'
				)
		);
		await page.goto(ARTICLE);
		await expect(page.locator('.wp-block-post-title')).toHaveCSS(
			'width',
			'560px'
		);
		await expect(page.locator('.docspress-content > p').first()).toHaveCSS(
			'width',
			'560px'
		);
		await expect(page.locator('.docspress-content > .alignwide')).toHaveCSS(
			'width',
			'820px'
		);
		const title = page.locator('.wp-block-post-title');
		const paragraph = page.locator('.docspress-content > p').first();
		expect((await paragraph.boundingBox()).x).toBe(
			(await title.boundingBox()).x
		);
		await page.setViewportSize({ width: 720, height: 900 });
		// WordPress versions before 7.1 use the desktop layout at every width.
		expect((await paragraph.boundingBox()).width).toBe(
			(await title.boundingBox()).width
		);
	} finally {
		await requestUtils.rest({
			method: 'POST',
			path,
			data: { content: article.content.raw },
		});
	}
});

test('collection cards respect the saved minimum width and zero gap', async ({
	page,
	requestUtils,
}) => {
	await page.setViewportSize({ width: 1440, height: 900 });
	await saveArticleTemplate(
		requestUtils,
		'<!-- wp:docspress/collections-index {"align":"wide","minimumCardWidth":"400px","cardGap":"0px"} /-->'
	);
	await page.goto(ARTICLE);
	const cards = page.locator('.docspress-cols');
	await expect(cards).toHaveCSS('gap', '0px');
	await expect(
		page.locator('.wp-block-docspress-collections-index')
	).toHaveClass(/alignwide/);
	expect(
		(await cards.locator('section').first().boundingBox()).width
	).toBeGreaterThanOrEqual(400);
	await saveArticleTemplate(
		requestUtils,
		'<!-- wp:docspress/collections-index {"minimumCardWidth":"0px","cardGap":"30%"} /-->'
	);
	await page.goto(ARTICLE);
	await expect(cards).toHaveCSS('gap', '16px');
	expect(
		(await cards.locator('section').first().boundingBox()).width
	).toBeGreaterThanOrEqual(272);
});
