const path = require('node:path');

const pkg = require('./package.json');

const cfg = {};

// Build Paths.
cfg.name = 'docspress';
cfg.src = './src';
cfg.dist_root = './dist';
cfg.dist = '{dist_root}/{name}';

// Docker loses the mounted directory when it is deleted, so a running wp-env keeps it and gets new files.
cfg.clean_files = '{dist}/*';

// Template variables that will be automatically replaced.
cfg.template_files_src = '{dist}/**/*.{md,php,js,css,json}';
cfg.template_files_variables = {
	text_domain: pkg.name,
	plugin_version: pkg.version,
	plugin_name: pkg.name,
	plugin_title: pkg.title,
	plugin_author: pkg.author,
};

// Copy files. wp-scripts compiles the scripts and styles into ./build.
cfg.copy_files_src = [
	'{src}/**/!(*.js|*.scss)',
	'./build/**/*',
	'./node_modules/@wordpress/*dataviews/build-style/*.css',
	'./node_modules/*anchor-js/anchor.min.js',
	'./node_modules/*ivent/dist/ivent.min.js',
	'./node_modules/*ivent/dist/ivent.min.js.map',
];

cfg.copy_files_dist = (file) => {
	const destPath = `${cfg.dist_root}/${cfg.name}`;
	const [root] = path.relative(process.cwd(), file.path).split(path.sep);

	if (root === 'node_modules') {
		return `${destPath}/assets/vendor`;
	}

	return root === 'build' ? `${destPath}/build` : destPath;
};

// Correct line endings files.
cfg.correct_line_endings_files_src = '{dist}/**/*.{js,css}';

// ZIP files.
cfg.zip_files = [
	{
		src: '{dist}/**/*',
		src_opts: {
			base: '{dist_root}',
		},
		dist: '{dist_root}/{name}.zip',
	},
];

// Watch files.
cfg.watch_files = ['{src}/**/!(*.js|*.scss)', './build/**/*'];

module.exports = cfg;
