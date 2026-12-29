/**
 * Whether a response is a page of this site, which can replace the article on screen.
 *
 * Any other address, such as a text file or a redirect to another site, belongs to the browser.
 *
 * @param {?string} contentType Content-Type header.
 * @param {string}  url         Address of the response after redirects.
 */
export function isSitePage(contentType, url) {
	return (
		/^text\/html\s*(;|$)/i.test(contentType) &&
		new URL(url).origin === window.location.origin
	);
}
