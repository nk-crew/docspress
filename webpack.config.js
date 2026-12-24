const { createHash } = require('node:crypto');
const { readFileSync } = require('node:fs');
const path = require('node:path');

const { parse } = require('acorn');
const DependencyExtractionWebpackPlugin = require('@wordpress/dependency-extraction-webpack-plugin');
const CopyPlugin = require('copy-webpack-plugin');
const TerserPlugin = require('terser-webpack-plugin');
const RemoveEmptyScriptsPlugin = require('webpack-remove-empty-scripts');

// Makes the default config export a second compilation, for script modules.
process.env.WP_EXPERIMENTAL_MODULES = 'true';

const [scripts, modules] = require('@wordpress/scripts/config/webpack.config');

const entries = (names, extension = 'js') =>
	Object.fromEntries(
		names.map((name) => [
			name,
			path.resolve(__dirname, `${name}.${extension}`),
		])
	);

const moduleNames = [
	'copy-page',
	'feedback',
	'help-center',
	'table-of-contents',
].map((block) => `gutenberg/blocks/${block}/view`);

const without = (plugins, ...names) =>
	plugins.filter((plugin) => !names.includes(plugin.constructor.name));

// PHP registers these files from node_modules.
const vendorDirectory = path.resolve(__dirname, 'assets/vendor');
const vendorFiles = new CopyPlugin({
	patterns: [
		{
			context: 'node_modules',
			from: '{anchor-js/anchor.min.js,ivent/dist/ivent.min.js*}',
		},
		{
			context: 'node_modules/@wordpress',
			from: 'dataviews/build-style/*.css',
		},
		{
			context: 'node_modules/@docsearch',
			from: 'js/dist/{esm,umd}/index.js',
			to: 'docsearch',
		},
		{
			context: 'node_modules/@docsearch',
			from: 'css/dist/style.css',
			to: 'docsearch/css/dist/style.css',
			// DocsPress locks its own page so theme overflow and classic scrollbars stay in place.
			transform: (content) =>
				content
					.toString()
					.replace(/\.DocSearch--active\{[^}]*\}/, '')
					.replace(/body:has\(\.DocSearch-Container\)\{[^}]*\}/, ''),
		},
	].map(({ to = '', ...pattern }) => ({
		...pattern,
		to: path.resolve(vendorDirectory, to),
		info: { minimized: true },
	})),
});

// Apache's mod_substitute breaks a response with a line above 1 MB.
const maxLineLength = 250_000;

// SWC ignores its own max_line_len. A break after a comma or semicolon token is never inside a string.
const breakLongLines = (code) => {
	const lines = [];
	let start = 0;
	let end = 0;

	parse(code, {
		ecmaVersion: 'latest',
		sourceType: 'module',
		onToken: (token) => {
			if (token.end - start > maxLineLength && end > start) {
				lines.push(code.slice(start, end));
				start = end;
			}
			if ([',', ';'].includes(token.type.label)) {
				end = token.end;
			}
		},
	});
	return [...lines, code.slice(start)].join('\n');
};

const minimizer = [
	new TerserPlugin({
		minify: async (...args) => {
			const result = await TerserPlugin.swcMinify(...args);
			return result.code?.length > maxLineLength
				? { ...result, code: breakLongLines(result.code) }
				: result;
		},
		// SWC runs in threads of its own.
		parallel: false,
		terserOptions: {
			// Keeps SWC from adding newer syntax. The default follows .browserslistrc and turns `catch (e) {}` into `catch {}`.
			ecma: 5,
			compress: { passes: 2 },
			format: { comments: { regex: '[Tt]ranslators:' } },
			// WordPress.org finds translatable strings by these names.
			mangle: { reserved: ['__', '_n', '_nx', '_x'] },
		},
	}),
];

const cache = {
	type: 'filesystem',
	// Everything outside the sources that changes the output. Not buildDependencies, because webpack stores the cache of
	// a failed build without them and later takes it for a valid one.
	version: ['.browserslistrc', 'pnpm-lock.yaml', 'webpack.config.js']
		.reduce(
			(hash, file) =>
				hash.update(readFileSync(path.resolve(__dirname, file))),
			createHash('sha256')
		)
		.digest('hex'),
};

// An import of a name that the other file does not export stops the build.
const exportsPresence = 'error';

module.exports = [
	{
		...scripts,
		cache,
		entry: {
			...entries([
				'assets/admin/js/manager',
				'assets/js/script',
				'gutenberg/blocks/help-center/script',
				'gutenberg/page-options/script',
			]),
			...entries(
				[
					'assets/admin/css/feedback',
					'assets/admin/css/manager',
					'assets/css/help-center',
					'assets/css/style',
					'gutenberg/page-options/style',
				],
				'scss'
			),
		},
		output: {
			...scripts.output,
			allowOutside: [vendorDirectory],
			clean: {
				// The second compilation writes these.
				keep: (file) =>
					moduleNames.some((name) =>
						[`${name}.js`, `${name}.asset.php`].includes(file)
					),
			},
		},
		optimization: {
			...scripts.optimization,
			minimizer,
			splitChunks: {
				cacheGroups: {
					default: false,
					managerVendor: {
						// WordPress.org skips *.min.js when it collects strings. It has too little memory to parse these libraries.
						name: 'assets/admin/js/manager-vendor.min',
						test: /[\\/]node_modules[\\/]/,
						chunks: ({ name }) =>
							name === 'assets/admin/js/manager',
						enforce: true,
					},
				},
			},
		},
		module: {
			...scripts.module,
			parser: { javascript: { exportsPresence } },
		},
		plugins: [
			// WordPress reads block.json and render.php from gutenberg/blocks, not from the build.
			...without(scripts.plugins, 'CopyPlugin', 'PhpFilePathsPlugin'),
			vendorFiles,
			new RemoveEmptyScriptsPlugin({
				// Runs after the .asset.php files with the stylesheet versions are written.
				stage: RemoveEmptyScriptsPlugin.STAGE_AFTER_PROCESS_PLUGINS,
			}),
		],
		// The Docs app bundles DataViews, which WordPress does not register.
		performance: { hints: false },
		stats: 'minimal',
	},
	{
		...modules,
		cache,
		entry: entries(moduleNames),
		module: {
			...modules.module,
			parser: {
				javascript: {
					exportsPresence,
					// The reader resolves the other view modules from its own address in the browser.
					importMeta: false,
					url: false,
				},
			},
		},
		optimization: { ...modules.optimization, minimizer },
		plugins: [
			...without(modules.plugins, 'DependencyExtractionWebpackPlugin'),
			new DependencyExtractionWebpackPlugin({
				requestToExternalModule: (request) =>
					request === 'docspress/docsearch-provider'
						? request
						: undefined,
			}),
		],
		stats: 'minimal',
	},
];
