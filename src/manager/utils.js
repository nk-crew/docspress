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

const EXPANDED_KEY = 'docspress-manager-expanded';

export function loadExpanded() {
  try {
    return new Set(JSON.parse(window.localStorage.getItem(EXPANDED_KEY)) || []);
  } catch (e) {
    return new Set();
  }
}

export function saveExpanded(set) {
  try {
    window.localStorage.setItem(EXPANDED_KEY, JSON.stringify([...set]));
  } catch (e) {
    // Storage can be off in private windows; the tree then starts collapsed.
  }
}

export function readLocation() {
  const params = new URLSearchParams(window.location.search);
  const view = params.get('view');

  return {
    view: view === 'shared' ? 'shared' : parseInt(view, 10) || null,
    focus: parseInt(params.get('focus'), 10) || null,
  };
}

export function writeLocation(view) {
  const url = new URL(window.location.href);
  url.searchParams.set('view', view);
  url.searchParams.delete('focus');
  window.history.replaceState(null, '', url.toString());
}
