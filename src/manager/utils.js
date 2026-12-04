import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { decodeEntities } from '@wordpress/html-entities';
import { dateI18n, getSettings } from '@wordpress/date';

export const config = window.docspressManager || {};

export const title = (text) => decodeEntities(text || '') || __('(no title)', '@@text_domain');

// The editor's back button returns to this view and row, see DocsPress_Admin::return_to_manager().
export const editLink = (link, from) => (link ? addQueryArgs(link, { docspress_from: from }) : '');

export const formatDate = (iso) => (iso ? dateI18n(getSettings().formats.date, iso) : '');

export const STATUS_LABELS = {
  draft: __('Draft', '@@text_domain'),
  pending: __('Pending', '@@text_domain'),
  private: __('Private', '@@text_domain'),
  future: __('Scheduled', '@@text_domain'),
};

export function host(url) {
  try {
    return new URL(url, window.location.origin).host;
  } catch (e) {
    return url;
  }
}

export function errorMessage(error) {
  return (
    (error && error.message) ||
    __('Something went wrong. Reload the page and try again.', '@@text_domain')
  );
}

export function fromView({ view, collection }) {
  if (view === 'shared') {
    return 'shared';
  }
  return collection ? `${view}_${collection}` : String(view || '');
}
