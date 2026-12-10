const assert = require('node:assert/strict');
const { readdirSync } = require('node:fs');
const { createRequire } = require('node:module');
const { join } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');
const { transformFileSync } = require('@babel/core');

const blocksPath = join(__dirname, '../../src/gutenberg/blocks');

test('Docs blocks use their metadata when the manager has no editor preload', () => {
	const registered = [];
	const icons = [];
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
			createElement: (type, props) => ({ type, props }),
		},
	};

	const modules = new Map();
	function loadSource(filename) {
		if (modules.has(filename)) {
			return modules.get(filename).exports;
		}

		const localRequire = createRequire(filename);
		const module = { exports: {} };
		modules.set(filename, module);
		const { code } = transformFileSync(filename);
		const loadModule = (request) => {
			if (request.startsWith('@wordpress/')) {
				return wp[request.slice('@wordpress/'.length)] ?? {};
			}
			const resolved = localRequire.resolve(request);
			return resolved.endsWith('.js')
				? loadSource(resolved)
				: localRequire(resolved);
		};

		runInNewContext(
			code,
			{
				exports: module.exports,
				module,
				require: loadModule,
				window: {},
				wp,
			},
			{ filename }
		);
		return module.exports;
	}

	loadSource(join(blocksPath, 'help-center/script.js'));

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
