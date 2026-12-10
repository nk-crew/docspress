const assert = require('node:assert/strict');
const { readdirSync, readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const root = join(__dirname, '../..');
const blocksPath = join(root, 'src/gutenberg/blocks');

test('Docs blocks use their metadata when the manager has no editor preload', () => {
	const registered = [];
	const icons = [];
	const createElement = (type, props) => ({ type, props });
	const wp = {
		blocks: {
			registerBlockType(metadata, settings) {
				const definition =
					typeof metadata === 'string'
						? { name: metadata }
						: metadata;
				const {
					name,
					apiVersion = 1,
					title,
				} = { ...definition, ...settings };
				registered.push([name, apiVersion, title]);
				icons.push(settings.icon.src);
			},
			updateCategory: (slug, { icon }) => icons.push(icon),
		},
		element: {
			cloneElement: (icon) => icon,
			forwardRef: (component) => component,
		},
		primitives: {},
	};

	runInNewContext(
		readFileSync(
			join(root, 'build/gutenberg/blocks/help-center/script.js'),
			'utf8'
		),
		{
			window: {
				wp,
				ReactJSXRuntime: { jsx: createElement, jsxs: createElement },
			},
		}
	);

	const expected = readdirSync(blocksPath)
		.map((directory) => require(join(blocksPath, directory, 'block.json')))
		.filter(
			({ editorScript }) =>
				editorScript === 'docspress-help-center-editor'
		)
		.map(({ name, apiVersion, title }) => [name, apiVersion, title]);
	assert.deepEqual(registered.sort(), expected.sort());

	const drawn = icons.filter((icon) => icon?.type === 'svg');
	assert.equal(drawn.length, 2);
	assert.deepEqual(
		drawn.map(({ props }) => props['aria-hidden']),
		['true', 'true'],
		'screen readers skip the icon beside a block or category name'
	);
});
