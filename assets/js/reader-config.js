/**
 * Settings that the server printed for the reader.
 *
 * getConfig() of WordPress before 6.9.11, 7.0.8 and 7.1.4 reads the first element with this ID, and an article can
 * have one of its own. Only the server prints a script.
 */
export function readerConfig() {
	const data = document.querySelector(
		'script[id="wp-script-module-data-@wordpress/interactivity"]'
	);
	return JSON.parse(data?.textContent || '{}').config?.['docspress/reader'];
}
