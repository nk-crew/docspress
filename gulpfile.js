const { execFileSync } = require('node:child_process');

const del = require('del');
const gulp = require('gulp');
const changeFileContent = require('gulp-change-file-content');
const zip = require('gulp-zip');
const semver = require('semver');
const yargs = require('yargs');

const pkg = require('./package.json');

const bumpFiles = {
	'package.json': /^(\t"version": ").+(",)$/m,
	// The package itself, not its dependencies.
	'package-lock.json': /("name": "docspress",\s+"version": ").+(",)$/gm,
	'readme.txt': /^(\* Stable tag: ).+()$/m,
	'docspress.php': /^( \* Version: +).+()$/m,
	'class-docspress.php': /('Plugin: ).+( WP: ')/,
	'gutenberg/blocks/*/block.json': /^(\t"version": ").+(",)$/m,
};

const zipPluginName = 'docspress';
const zipDist = 'dist-zip';
const zipFiles = [
	'assets/**/*',
	'build/**/*',
	'gutenberg/**/*',
	'includes/**/*',
	'templates/**/*',
	'class-docspress.php',
	'docspress.php',
	'index.php',
	'LICENSE.txt',
	'readme.txt',
	'uninstall.php',

	// The sources of build/.
	'!assets/{admin/css,admin/js,css,js}{,/**}',
	'!gutenberg/{editor,page-options}{,/**}',
	'!gutenberg/blocks/*/*.js',
];

function getNewVersion() {
	const { type } = yargs(process.argv.slice(2)).argv;
	return semver.inc(pkg.version, type || 'patch', 'alpha', '1');
}

// Bump current version number.
//  gulp bump --type major       : bumps 1.0.0
//  gulp bump --type minor       : bumps 0.1.0
//  gulp bump --type patch       : bumps 0.0.1
//  gulp bump --type prerelease  : bumps 0.0.1-alpha.1
gulp.task(
	'bump',
	gulp.parallel(
		Object.entries(bumpFiles).map(
			([src, version]) =>
				() =>
					gulp
						.src(src, { base: './' })
						.pipe(
							changeFileContent((content) =>
								content.replace(
									version,
									`$1${getNewVersion()}$2`
								)
							)
						)
						.pipe(gulp.dest('./'))
		)
	)
);

gulp.task('zip-clean', () => del(zipDist));

gulp.task('zip-copy-files', () =>
	gulp
		.src(zipFiles, { base: './', encoding: false })
		.pipe(gulp.dest(`${zipDist}/${zipPluginName}`))
);

// The template refers to the files that ship.
gulp.task('zip-make-pot', (done) => {
	execFileSync('npm', ['run', 'make-pot'], { stdio: 'inherit' });
	done();
});

gulp.task('zip-pack', () =>
	gulp
		.src(`${zipDist}/**/*`, {
			base: zipDist,
			encoding: false,
		})
		.pipe(zip(`${zipPluginName}.zip`))
		.pipe(gulp.dest(zipDist))
);

gulp.task(
	'zip',
	gulp.series('zip-clean', 'zip-copy-files', 'zip-make-pot', 'zip-pack')
);
