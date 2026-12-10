const heading = (text) =>
	`<!-- wp:heading --><h2 class="wp-block-heading">${text}</h2><!-- /wp:heading -->`;
const paragraph = (text) =>
	`<!-- wp:paragraph --><p>${text}</p><!-- /wp:paragraph -->`;

export const ARTICLE = '/docs/acme-widget/getting-started/install-the-widget/';
export const ARTICLE_WITHOUT_HEADINGS =
	'/docs/acme-widget/getting-started/configure-the-widget/';

export async function deleteAllDocs(requestUtils) {
	let docs;

	do {
		docs = await requestUtils.rest({
			path: '/wp/v2/docs',
			params: {
				per_page: 100,
				status: 'publish,draft,private,trash',
				_fields: 'id',
			},
		});

		for (const { id } of docs) {
			await requestUtils.rest({
				method: 'DELETE',
				path: `/wp/v2/docs/${id}`,
				params: { force: true },
			});
		}
	} while (docs.length);
}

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
	await requestUtils.rest({
		method: 'POST',
		path: '/docspress/v1/feedback',
		data: {
			article: article.id,
			comment: 'Explain how to move the widget.',
		},
	});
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
