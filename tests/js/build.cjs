const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { mkdtempSync, readdirSync, readFileSync, rmSync } = require('node:fs');
const { tmpdir } = require('node:os');
const { basename, join, relative } = require('node:path');
const { after, test } = require('node:test');
const { po } = require('gettext-parser');

const root = join(__dirname, '../..');
// What ships to WordPress.org. "npm run build:prod" assembles it.
const plugin = join(root, 'dist-zip/docspress');
const temporary = mkdtempSync(join(tmpdir(), 'docspress-strings-'));
after(() => rmSync(temporary, { recursive: true }));

// WordPress.org runs the same command on the released plugin, with PHP's default memory limit.
function strings(directory, exclude = 'vendor') {
	const template = join(temporary, 'docspress.pot');
	execFileSync(
		'php',
		[
			'-d',
			'memory_limit=128M',
			join(root, 'vendor/wp-cli/wp-cli/php/boot-fs.php'),
			'i18n',
			'make-pot',
			directory,
			template,
			'--skip-audit',
			`--exclude=${exclude}`,
		],
		{ stdio: 'pipe' }
	);

	return Object.values(po.parse(readFileSync(template)).translations)
		.flatMap(Object.values)
		.filter(({ msgid }) => msgid)
		.map(({ msgctxt, msgid, msgid_plural, comments }) =>
			[msgctxt, msgid, msgid_plural, comments?.extracted]
				.filter(Boolean)
				.join(' | ')
		)
		.sort();
}

test('WordPress.org finds every string of the sources in the package', () => {
	const expected = strings(root, 'vendor,build,dist,dist-zip');
	assert.ok(
		expected.length > 500,
		`${expected.length} strings in the sources`
	);
	const found = new Set(strings(plugin));
	assert.deepEqual(
		expected.filter((string) => !found.has(string)),
		[]
	);
});

const entries = readdirSync(plugin, { recursive: true, withFileTypes: true });
const paths = (kind) =>
	entries
		.filter((entry) => entry[kind]())
		.map((entry) => relative(plugin, join(entry.parentPath, entry.name)));
const files = paths('isFile');

test('no line of the package is longer than 500,000 characters', () => {
	assert.ok(files.length > 300, `${files.length} files in the package`);
	assert.deepEqual(
		files.filter((file) =>
			readFileSync(join(plugin, file), 'utf8')
				.split('\n')
				.some((line) => line.length > 500_000)
		),
		[]
	);
});

test('the package holds the plugin without its sources and development files', () => {
	assert.deepEqual(readdirSync(plugin).sort(), [
		'LICENSE.txt',
		'assets',
		'build',
		'class-docspress.php',
		'docspress.php',
		'gutenberg',
		'includes',
		'index.php',
		'languages',
		'readme.txt',
		'templates',
		'uninstall.php',
	]);
	assert.deepEqual(
		files.filter(
			(file) =>
				/\.(js|scss)$/.test(file) &&
				!/^(build|assets\/vendor)\//.test(file)
		),
		[]
	);
	assert.deepEqual(
		paths('isDirectory').filter(
			(directory) => readdirSync(join(plugin, directory)).length === 0
		),
		[]
	);
});

test('every version is the one in package.json', () => {
	const { name, version } = require('../../package.json');
	const lock = require('../../package-lock.json');
	const versions = {
		'package-lock.json': lock.version,
		[`package-lock.json, ${name}`]: lock.packages[''].version,
	};
	for (const file of files) {
		const pattern = {
			'docspress.php': /^ \* Version: +(.+)$/m,
			'readme.txt': /^\* Stable tag: (.+)$/m,
			'class-docspress.php': /'Plugin: (.+?) WP: '/,
			'block.json': /^\t"version": "(.+)"/m,
		}[basename(file)];
		const found = pattern?.exec(readFileSync(join(plugin, file), 'utf8'));
		if (found) {
			versions[file] = found[1];
		}
	}
	assert.deepEqual(
		versions,
		Object.fromEntries(
			[
				'package-lock.json',
				`package-lock.json, ${name}`,
				'class-docspress.php',
				'docspress.php',
				'gutenberg/blocks/copy-page/block.json',
				'gutenberg/blocks/feedback/block.json',
				'gutenberg/blocks/table-of-contents/block.json',
				'readme.txt',
			].map((file) => [file, version])
		)
	);
});
