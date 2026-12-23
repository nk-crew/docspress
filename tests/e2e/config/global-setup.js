import path from 'node:path';
import { request } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { createDocs } from '../utils/docs';

async function setUpSite(port, storageStates) {
	const baseURL = `http://localhost:${port}`;
	const requestContext = await request.newContext({ baseURL });
	const requestUtils = new RequestUtils(requestContext, {
		baseURL,
		storageStatePath: path.join(storageStates, `${port}.json`),
	});

	await requestUtils.setupRest();
	await requestUtils.activateTheme('twentytwentyfive');
	await createDocs(requestUtils);

	await requestContext.dispose();
}

export default async function globalSetup(config) {
	const { storageState } = config.projects[0].use;

	await Promise.all(
		process.env.DOCSPRESS_TEST_PORTS.split(',').map((port) =>
			setUpSite(port, path.dirname(storageState))
		)
	);
}
