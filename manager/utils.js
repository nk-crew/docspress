import { dateI18n, getSettings } from '@wordpress/date';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

export const config = window.docspressManager || {};

export const title = (text) =>
	decodeEntities(text || '') || __('(no title)', 'docspress');

// The editor's back button returns to this view and row, see DocsPress_Admin::return_to_manager().
export const editLink = (link, from) =>
	link ? addQueryArgs(link, { docspress_from: from }) : '';

export const formatDate = (iso) =>
	iso ? dateI18n(getSettings().formats.date, iso) : '';

export const STATUS_LABELS = {
	draft: __('Draft', 'docspress'),
	pending: __('Pending', 'docspress'),
	private: __('Private', 'docspress'),
	future: __('Scheduled', 'docspress'),
};

export function host(url) {
	try {
		return new URL(url, window.location.origin).host;
	} catch {
		return url;
	}
}

export function errorMessage(error) {
	return (
		(error && error.message) ||
		__('Something went wrong. Reload the page and try again.', 'docspress')
	);
}

export function fromView({ view, collection }) {
	if (view === 'shared') {
		return 'shared';
	}
	return collection ? `${view}_${collection}` : String(view || '');
}
