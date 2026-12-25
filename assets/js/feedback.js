/**
 * Send a vote or a suggestion. The nonce comes from the server right before, because a page from a cache can hold an
 * expired one.
 *
 * @param {string} url  Address of admin-ajax.php.
 * @param {Object} data Fields to send.
 *
 * @return {Promise<Object|boolean>} Reply of the server, or false without one.
 */
export async function sendFeedback(url, data) {
	const post = async (fields) => {
		const response = await fetch(url, {
			method: 'POST',
			body: new URLSearchParams(fields),
		});

		return response.json();
	};

	try {
		const nonce = await post({ action: 'docspress_ajax_nonce' });

		return await post({ ...data, _wpnonce: nonce.data });
	} catch {
		return false;
	}
}
