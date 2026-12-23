import { expect } from '@wordpress/e2e-test-utils-playwright';
import { createDoc } from './docs';

const image =
	'<!-- wp:image {"lightbox":{"enabled":true}} --><figure class="wp-block-image"><img src="/wp-includes/images/w-logo-blue.png" alt="Logo"/></figure><!-- /wp:image -->';
const accordion =
	'<!-- wp:accordion --><div role="group" class="wp-block-accordion"><!-- wp:accordion-item --><div class="wp-block-accordion-item"><!-- wp:accordion-heading --><h3 class="wp-block-accordion-heading"><button type="button" class="wp-block-accordion-heading__toggle"><span class="wp-block-accordion-heading__toggle-title">Question</span><span class="wp-block-accordion-heading__toggle-icon" aria-hidden="true">+</span></button></h3><!-- /wp:accordion-heading --><!-- wp:accordion-panel --><div role="region" class="wp-block-accordion-panel"><!-- wp:paragraph --><p>Answer</p><!-- /wp:paragraph --></div><!-- /wp:accordion-panel --></div><!-- /wp:accordion-item --></div><!-- /wp:accordion -->';
const text = Array.from(
	{ length: 30 },
	(_, line) =>
		`<!-- wp:paragraph --><p>Line ${line} of a long article.</p><!-- /wp:paragraph -->`
).join('');
const numbered =
	'<!-- wp:heading --><h2 class="wp-block-heading">2. Connect</h2><!-- /wp:heading -->';

/**
 * A documentation whose articles hold interactive core blocks.
 */
export async function createInteractiveDocs(requestUtils) {
	const documentation = await createDoc(requestUtils, { title: 'Blocks' });
	const articles = {
		'Only text': text + numbered + text,
		'Short text': '<!-- wp:paragraph --><p>Text.</p><!-- /wp:paragraph -->',
		'First blocks': image + accordion + text,
		'Second blocks': image + accordion + text,
	};
	const ids = [];
	for (const [title, content] of Object.entries(articles)) {
		const { id } = await createDoc(requestUtils, {
			title,
			content,
			parent: documentation.id,
			order: ids.length,
		});
		ids.push(id);
	}
	return [...ids, documentation.id];
}

export async function deleteDocs(requestUtils, ids) {
	for (const id of ids) {
		await requestUtils.rest({
			method: 'DELETE',
			path: `/wp/v2/docs/${id}`,
			params: { force: true },
		});
	}
}

/**
 * WordPress 6.9 starts the blocks of a loading page without waiting for their scripts,
 * and a lightbox whose script comes later ignores every click.
 */
export function startBlocksAfterLoad(page) {
	return page.addInitScript(() => {
		const pause = window.scheduler.yield.bind(window.scheduler);
		const loaded = new Promise((resolve) => {
			window.addEventListener('load', resolve);
		});
		window.scheduler.yield = () => loaded.then(pause);
	});
}

// The router shows an article before its blocks react, and a click until then is lost.
async function clickUntil(target, reacted) {
	await expect(async () => {
		if (!(await reacted())) {
			await target.click({ timeout: 1000 });
		}
		expect(await reacted()).toBe(true);
	}).toPass({ timeout: 5000 });
}

export function expectAccordion(question) {
	return clickUntil(
		question,
		async () => (await question.getAttribute('aria-expanded')) === 'true'
	);
}

export async function expectLightbox(page) {
	const overlay = page.locator('.wp-lightbox-overlay');
	await clickUntil(page.locator('.wp-lightbox-container img'), () =>
		overlay.evaluate((element) => element.classList.contains('active'))
	);
	await overlay.getByRole('button', { name: 'Close' }).click();
	await expect(overlay).toBeHidden();
	// WordPress forgets the image after the overlay is gone, also when another lightbox was opened by then.
	await expect(overlay).not.toHaveClass(/\bshow-closing-animation\b/);
}
