const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { mkdtempSync, readdirSync, readFileSync, rmSync } = require('node:fs');
const { tmpdir } = require('node:os');
const { join, relative } = require('node:path');
const { after, test } = require('node:test');
const { po } = require('gettext-parser');

const root = join(__dirname, '../..');
const plugin = join(root, 'dist/docspress');
const temporary = mkdtempSync(join(tmpdir(), 'docspress-strings-'));
after(() => rmSync(temporary, { recursive: true }));

// WordPress.org runs the same command on the released plugin, with PHP's default memory limit.
function strings(directory) {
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
			'--exclude=vendor',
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
				.replace('@@plugin_title', 'DocsPress')
		)
		.sort();
}

test('WordPress.org finds every string of the sources in the built plugin', () => {
	const expected = strings(join(root, 'src'));
	assert.ok(expected.length > 500, `${expected.length} strings in src`);
	const found = new Set(strings(plugin));
	assert.deepEqual(
		expected.filter((string) => !found.has(string)),
		[]
	);
});

test('no line of the built plugin is longer than 500,000 characters', () => {
	const files = readdirSync(plugin, { recursive: true, withFileTypes: true })
		.filter((entry) => entry.isFile())
		.map((entry) => join(entry.parentPath, entry.name));
	assert.ok(files.length > 300, `${files.length} files in the build`);
	assert.deepEqual(
		files
			.filter((file) =>
				readFileSync(file, 'utf8')
					.split('\n')
					.some((line) => line.length > 500_000)
			)
			.map((file) => relative(plugin, file)),
		[]
	);
});
