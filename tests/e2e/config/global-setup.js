import path from 'node:path';
import { request } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { createDocs, deleteAllDocs } from '../utils/docs';

async function setUpSite(baseURL, storageStatePath) {
	const requestContext = await request.newContext({ baseURL });
	const requestUtils = new RequestUtils(requestContext, {
		baseURL,
		storageStatePath,
	});

	await requestUtils.setupRest();
	await requestUtils.activatePlugin('docspress');
	await requestUtils.activateTheme('twentytwentyfive');
	await requestUtils.deleteAllTemplates('wp_template');
	await deleteAllDocs(requestUtils);
	await createDocs(requestUtils);

	await requestContext.dispose();
}

export default async function globalSetup(config) {
	const { storageState, baseURL } = config.projects[0].use;
	const ports = process.env.DOCSPRESS_TEST_PORTS?.split(',');

	await (ports
		? Promise.all(
				ports.map((port) =>
					setUpSite(
						`http://localhost:${port}`,
						path.join(path.dirname(storageState), `${port}.json`)
					)
				)
			)
		: setUpSite(baseURL, storageState));
}
