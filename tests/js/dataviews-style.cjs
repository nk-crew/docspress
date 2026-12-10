const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');

const root = join(__dirname, '../..');

test('the DataViews stylesheet address changes with the installed package', () => {
	const { version } = JSON.parse(
		readFileSync(
			join(root, 'node_modules/@wordpress/dataviews/package.json'),
			'utf8'
		)
	);
	const admin = readFileSync(
		join(root, 'src/includes/admin/class-admin.php'),
		'utf8'
	);
	assert.equal(
		/dataviews\/build-style\/style\.css'.*'([\d.]+)' \)/.exec(admin)?.[1],
		version
	);
});
