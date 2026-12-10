import { DataViews } from '@wordpress/dataviews/wp';
import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';

import App from '../../../manager/app';
import {
	registerScreen,
	registerSettingsSection,
} from '../../../manager/screens';

window.docspress = window.docspress || {};
window.docspress.manager = {
	DataViews,
	registerScreen,
	registerSettingsSection,
};

domReady(() => {
	const root = document.getElementById('docspress-manager');

	if (root) {
		createRoot(root).render(<App />);
	}
});
