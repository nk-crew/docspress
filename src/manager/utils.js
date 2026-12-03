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

// The address holds the open documentation (or the shared library) and collection, so Back, reload
// and the editor's back button return to the same panel. See DocsPress_Admin::return_to_manager().
export function readLocation() {
  const params = new URLSearchParams(window.location.search);
  const view = params.get('view');
  const documentation = view === 'shared' ? 'shared' : parseInt(view, 10) || null;
  const collection =
    typeof documentation === 'number' ? parseInt(params.get('collection'), 10) || null : null;
  const focus = parseInt(params.get('focus'), 10) || null;

  return {
    view: documentation,
    collection,
    canvas: !!(
      collection ||
      documentation === 'shared' ||
      focus ||
      params.get('canvas') === 'list'
    ),
    focus,
  };
}

export function writeLocation({ view, collection, canvas }, push) {
  const url = new URL(window.location.href);
  ['view', 'collection', 'canvas', 'focus'].forEach((key) => url.searchParams.delete(key));
  if (view) {
    url.searchParams.set('view', view);
  }
  if (view && collection) {
    url.searchParams.set('collection', collection);
  }
  if (canvas && !collection && view !== 'shared') {
    url.searchParams.set('canvas', 'list');
  }
  if (url.toString() !== window.location.href) {
    window.history[push ? 'pushState' : 'replaceState'](null, '', url.toString());
  }
}

export function fromView({ view, collection }) {
  if (view === 'shared') {
    return 'shared';
  }
  return collection ? `${view}_${collection}` : String(view || '');
}
