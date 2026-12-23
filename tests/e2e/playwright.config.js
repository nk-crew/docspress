import path from 'node:path';
import { createPlaywrightConfig } from '@nk-crew/plugin-toolkit/playwright';

// tests/wordpress/run.mjs gives every worker a site of its own.
const ports = process.env.DOCSPRESS_TEST_PORTS?.split(',');

if (ports) {
	const port = ports[Number(process.env.TEST_PARALLEL_INDEX || 0)];
	process.env.WP_BASE_URL = `http://localhost:${port}`;
	process.env.STORAGE_STATE_PATH = path.resolve(
		`artifacts/storage-states/${port}.json`
	);
}

export default createPlaywrightConfig({
	testDir: path.join(__dirname, 'specs'),
	globalSetup: path.join(__dirname, 'config/global-setup.js'),
	timeout: 60_000,
	overrides: {
		// A retry records the trace. It does not turn a failure green.
		failOnFlakyTests: true,
		...(ports && {
			workers: ports.length,
			fullyParallel: true,
			webServer: undefined,
		}),
	},
});
