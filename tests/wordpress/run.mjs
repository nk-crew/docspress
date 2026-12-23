#!/usr/bin/env node

/**
 * Runs the PHP and browser tests in WordPress containers of their own.
 *
 * wp-env builds its images from the official WordPress image on every machine, which takes longer than the tests, and
 * adds nothing the tests use. This runs the same official images as they are, with the database in memory.
 *
 *   node tests/wordpress/run.mjs prepare                 downloads everything and starts the database
 *   node tests/wordpress/run.mjs phpunit [PHPUnit args]  runs every PHPUnit suite
 *   node tests/wordpress/run.mjs e2e [Playwright args]   runs Playwright, each worker on its own site
 *
 * WP_VERSION picks the WordPress version, DOCSPRESS_ZIP a packaged plugin instead of the checkout, and
 * DOCSPRESS_WORKERS the number of browsers.
 */

import { execFile, spawn } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, readFileSync } from 'node:fs';
import { cp, mkdir, mkdtemp, rename, rm, writeFile } from 'node:fs/promises';
import { createServer } from 'node:net';
import { availableParallelism, homedir, tmpdir } from 'node:os';
import path from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import { promisify } from 'node:util';

const exec = promisify(execFile);
const root = path.resolve(import.meta.dirname, '../..');
const wpEnv = JSON.parse(readFileSync(path.join(root, '.wp-env.json')));
const images = {
	db: 'mariadb:lts',
	wordpress: `wordpress:php${wpEnv.phpVersion}-apache`,
};
const cache = path.join(homedir(), '.cache/docspress-tests');
const name = `docspress-tests-${createHash('sha256').update(root).digest('hex').slice(0, 12)}`;
const database = `${name}-db`;
const user = `${process.getuid()}:${process.getgid()}`;
const maxBuffer = 64 * 1024 * 1024;

const docker = async (...args) =>
	(await exec('docker', args, { maxBuffer })).stdout.trim();

function run(command, args, options) {
	return new Promise((resolve, reject) => {
		const child = spawn(command, args, { stdio: 'inherit', ...options });
		child.on('error', reject);
		child.on('close', (code) => resolve(code ?? 1));
	});
}

/** Downloads into a cache that every checkout shares. A half-finished download never gets the final name. */
async function cached(target, download) {
	const directory = path.join(cache, target);
	if (!existsSync(directory)) {
		await mkdir(cache, { recursive: true });
		const temporary = await mkdtemp(path.join(cache, '.incoming-'));
		try {
			await download(temporary);
			await rename(temporary, directory);
		} catch (error) {
			await rm(temporary, { recursive: true, force: true });
			if (!existsSync(directory)) {
				throw error;
			}
		}
	}
	return directory;
}

const shell = (script, ...args) =>
	exec('bash', ['-euo', 'pipefail', '-c', script, 'bash', ...args], {
		maxBuffer,
	});

async function wordpressVersion() {
	if (process.env.WP_ENV_CORE && !process.env.WP_VERSION) {
		throw new Error(
			'WP_ENV_CORE is for wp-env. Pick the version with WP_VERSION=6.9.'
		);
	}
	const version = process.env.WP_VERSION || 'latest';
	if (version !== 'latest') {
		return version;
	}
	const response = await fetch(
		'https://api.wordpress.org/core/version-check/1.7/'
	);
	return (await response.json()).offers[0].version;
}

async function sources() {
	const version = await wordpressVersion();
	const importer = wpEnv.mappings['wp-content/plugins/wordpress-importer'];
	const [core, library, importerDirectory] = await Promise.all([
		cached(`wordpress-${version}`, (directory) =>
			shell(
				'curl -fsSL --retry 3 "$1" | tar xz --strip-components=1 -C "$2"',
				`https://wordpress.org/wordpress-${version}.tar.gz`,
				directory
			)
		),
		cached(`phpunit-${version}`, (directory) =>
			// The tags always have three numbers.
			shell(
				`git clone --quiet --depth 1 --filter=blob:none --no-checkout --branch "$1" https://github.com/WordPress/wordpress-develop.git "$2/git"
				git -C "$2/git" sparse-checkout set --cone tests/phpunit
				git -C "$2/git" checkout --quiet
				mv "$2/git/tests/phpunit/"{includes,data} "$2"
				rm -rf "$2/git"
				touch "$2/wp-tests-config.php"`,
				/^\d+\.\d+$/.test(version) ? `${version}.0` : version,
				directory
			)
		),
		cached(path.basename(importer, '.zip'), (directory) =>
			shell(
				'curl -fsSL --retry 3 "$1" -o "$2/plugin.zip" && unzip -q "$2/plugin.zip" -d "$2" && rm "$2/plugin.zip"',
				importer,
				directory
			)
		),
	]);
	const installed = readFileSync(
		path.join(core, 'wp-includes/version.php'),
		'utf8'
	).match(/^\$wp_version = '(.+)';$/m)?.[1];
	if (installed !== version) {
		throw new Error(`Expected WordPress ${version}, got ${installed}.`);
	}
	return {
		version,
		core,
		library,
		importer: path.join(importerDirectory, 'wordpress-importer'),
	};
}

/** The directory of the plugin under test. */
async function plugin(folder) {
	const zip = process.env.DOCSPRESS_ZIP;
	if (!zip) {
		return root;
	}
	await exec('unzip', ['-q', path.resolve(zip), '-d', folder]);
	return path.join(folder, 'docspress');
}

async function image(tag) {
	try {
		await docker('image', 'inspect', tag);
	} catch {
		await docker('pull', '--quiet', tag);
	}
}

const sql = (statement) =>
	docker('exec', database, 'mariadb', '-uroot', '-e', statement);

/** The data lives in memory and goes with the container, so nothing has to reach a disk. */
async function startDatabase() {
	await image(images.db);
	try {
		await sql('SELECT 1');
		return;
	} catch {
		await docker('rm', '--force', '--volumes', database);
	}
	await docker('network', 'create', name).catch((error) => {
		if (!/already exists/.test(error.stderr)) {
			throw error;
		}
	});
	// The image's own entrypoint starts the server twice.
	await docker(
		...['run', '--detach', '--name', database],
		...['--network', name, '--network-alias', 'db'],
		...['--tmpfs', '/var/lib/mysql:mode=1777', '--user', 'mysql'],
		...['--entrypoint', 'bash', images.db, '-euc'],
		`mariadb-install-db --datadir=/var/lib/mysql --skip-test-db --auth-root-authentication-method=normal >/dev/null
		echo "GRANT ALL ON *.* TO root@'%' IDENTIFIED BY 'password' WITH GRANT OPTION;" > /tmp/init.sql
		exec mariadbd --init-file=/tmp/init.sql --skip-innodb-doublewrite --innodb-flush-log-at-trx-commit=0`
	);
	for (let attempt = 0; ; attempt++) {
		try {
			await sql('SELECT 1');
			return;
		} catch (error) {
			if (attempt === 300) {
				throw error;
			}
			await delay(200);
		}
	}
}

async function prepare() {
	const [files] = await Promise.all([
		sources(),
		startDatabase(),
		image(images.wordpress),
	]);
	return files;
}

/** The Docker arguments of a container with its own copy of WordPress and its own database. */
async function site(files, folder, id, port) {
	const directory = path.join(folder, id);
	// cp clones the files where the file system can.
	await exec('cp', ['-R', files.core, directory]);
	const content = path.join(directory, 'wp-content');
	await Promise.all([
		cp(
			path.join(root, 'tests/wordpress/htaccess'),
			path.join(directory, '.htaccess')
		),
		writeFile(
			path.join(directory, 'wp-config.php'),
			"<?php\nrequire '/wordpress-phpunit/wp-tests-config.php';\nrequire_once ABSPATH . 'wp-settings.php';\n"
		),
		...[
			'docspress-repository',
			'plugins/docspress',
			'plugins/wordpress-importer',
			'themes/docspress-2x',
			'uploads',
		].map((target) =>
			mkdir(path.join(content, target), { recursive: true })
		),
		sql(
			`DROP DATABASE IF EXISTS \`${id}\`; CREATE DATABASE \`${id}\` CHARACTER SET utf8mb4;`
		),
	]);
	const mounts = {
		'/var/www/html': directory,
		'/var/www/html/wp-content/docspress-repository': root,
		'/var/www/html/wp-content/plugins/docspress': files.plugin,
		'/var/www/html/wp-content/plugins/wordpress-importer': files.importer,
		'/var/www/html/wp-content/themes/docspress-2x': path.join(
			root,
			'tests/themes/docspress-2x'
		),
		'/wordpress-phpunit': files.library,
		'/wordpress-phpunit/wp-tests-config.php': path.join(
			root,
			'tests/wordpress/wp-tests-config.php'
		),
	};
	return [
		...['--name', `${name}-${id}`, '--network', name],
		...Object.entries(mounts).flatMap(([target, source]) => [
			'--volume',
			`${source}:${target}`,
		]),
		...['--env', `DOCSPRESS_TEST_DB=${id}`],
		...['--env', `DOCSPRESS_TEST_PORT=${port}`],
		...['--env', 'WP_TESTS_DIR=/wordpress-phpunit'],
	];
}

async function removeSites() {
	const containers = await docker(
		'ps',
		'--all',
		'--quiet',
		'--filter',
		`name=^${name}-(phpunit|e2e)`
	);
	if (containers) {
		await docker('rm', '--force', ...containers.split('\n'));
	}
}

async function stop() {
	await removeSites();
	await docker('rm', '--force', '--volumes', database);
	await docker('network', 'rm', '--force', name);
}

async function phpunit(files, folder, args) {
	const suites = {
		roles: 'phpunit.xml.dist',
		docspress: 'phpunit.xml.dist',
		'docspress-multisite': 'phpunit-multisite.xml.dist',
	};
	const results = await Promise.all(
		Object.entries(suites).map(async ([suite, configuration]) => {
			const options = await site(files, folder, `phpunit-${suite}`, 8889);
			const command = [
				...['run', '--rm', '--user', user, ...options],
				...[
					'--workdir',
					'/var/www/html/wp-content/docspress-repository',
				],
				...[images.wordpress, 'vendor/bin/phpunit'],
				...['-c', configuration, '--testsuite', suite],
				// A filter leaves suites without a test. Otherwise that means a wrong suite name.
				...(args.length ? args : ['--fail-on-empty-test-suite']),
			];
			// All run at once, so each prints its output when it is done.
			const { stdout, stderr, code } = await exec('docker', command, {
				maxBuffer,
			}).catch((error) => error);
			process.stdout.write(stdout + stderr);
			return code === undefined ? 0 : 1;
		})
	);
	return Math.max(...results);
}

function freePort() {
	return new Promise((resolve, reject) => {
		const server = createServer();
		server.on('error', reject);
		server.listen(0, '127.0.0.1', () => {
			const { port } = server.address();
			server.close(() => resolve(port));
		});
	});
}

async function startSite(files, folder, index) {
	const port = await freePort();
	const id = `e2e-${index}`;
	const options = await site(files, folder, id, port);
	await docker(
		...['run', '--detach', '--user', user, ...options],
		...['--publish', `127.0.0.1:${port}:${port}`],
		'--volume',
		`${path.join(root, 'tests/wordpress/apache.conf')}:/etc/apache2/sites-enabled/docspress.conf`,
		// The entrypoint of the image only prepares WordPress files.
		...['--entrypoint', 'apache2-foreground', images.wordpress]
	);
	await docker(
		...['exec', `${name}-${id}`],
		...[
			'php',
			'wp-content/docspress-repository/tests/wordpress/install.php',
		]
	);
	return port;
}

function playwright(args, ports = []) {
	return run(
		path.join(root, 'node_modules/.bin/playwright'),
		['test', '--config', 'tests/e2e/playwright.config.js', ...args],
		{
			cwd: root,
			env: { ...process.env, DOCSPRESS_TEST_PORTS: ports.join(',') },
		}
	);
}

async function e2e(files, folder, args) {
	const count = Number(
		// More browsers than this only wait for each other.
		process.env.DOCSPRESS_WORKERS ||
			Math.min(4, Math.ceil(availableParallelism() * 0.75))
	);
	const ports = await Promise.all(
		Array.from({ length: count }, (_, index) =>
			startSite(files, folder, index)
		)
	);
	return playwright(args, ports);
}

const [command, ...args] = process.argv.slice(2);
if (command === 'prepare') {
	await prepare();
} else if (command === 'e2e' && args.includes('--list')) {
	process.exitCode = await playwright(args);
} else if (command === 'phpunit' || command === 'e2e') {
	// Ctrl-C stops the child processes, and that ends the run below with its cleanup.
	for (const signal of ['SIGINT', 'SIGTERM']) {
		process.on(signal, () => {});
	}
	const folder = await mkdtemp(path.join(tmpdir(), `${name}-`));
	try {
		// A killed run leaves its containers behind.
		await removeSites();
		const [files, directory] = await Promise.all([
			prepare(),
			plugin(folder),
		]);
		files.plugin = directory;
		console.log(`WordPress ${files.version}, DocsPress from ${directory}`);
		process.exitCode = await { phpunit, e2e }[command](files, folder, args);
	} finally {
		await stop();
		await rm(folder, { recursive: true, force: true });
	}
} else {
	console.error('Use prepare, phpunit or e2e.');
	process.exitCode = 1;
}
