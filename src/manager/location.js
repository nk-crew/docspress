// eslint-disable-next-line import/extensions -- The routing tests import this module directly in Node.
import { canOpenDocs, canOpenScreen, screenForLocation, screenForView } from './screens.js';

export const settingsFragment = (hash) =>
  /^#docspress-settings-([a-z][a-z0-9_-]*)$/.exec(hash)?.[1];
export const feedbackEmailSetting = 'articles:feedback-email';

export const opensCanvas = (view) => !!screenForView(view);

export const isUtilityView = (view) => view !== 'shared' && opensCanvas(view);

export function readLocation(search, defaultView = null, hash = '') {
  const params = new URLSearchParams(search);
  const target = params.get('view');
  const view = opensCanvas(target) ? target : parseInt(target, 10) || defaultView;
  const collection =
    typeof view === 'number' ? parseInt(params.get('collection'), 10) || null : null;
  const focus = opensCanvas(view) ? null : parseInt(params.get('focus'), 10) || null;
  const setting = settingsFragment(hash) ?? params.get('setting');
  const validSetting = setting === feedbackEmailSetting || /^[a-z][a-z0-9_-]*$/.test(setting);

  return {
    view,
    collection,
    canvas: !!(collection || opensCanvas(view) || focus || params.get('canvas') === 'list'),
    focus,
    ...(view === 'settings' && setting && validSetting ? { setting } : {}),
  };
}

export function locationFor(href, { view, collection, canvas, setting }) {
  const url = new URL(href);
  if (settingsFragment(url.hash)) {
    url.hash = '';
  }
  ['view', 'collection', 'canvas', 'focus', 'setting'].forEach((key) =>
    url.searchParams.delete(key)
  );
  if (view !== 'feedback') {
    ['status', 'id'].forEach((key) => url.searchParams.delete(key));
  }
  if (view !== 'categories') {
    ['s', 'term'].forEach((key) => url.searchParams.delete(key));
  }
  if (view) {
    url.searchParams.set('view', view);
  }
  if (view === 'settings' && setting) {
    url.searchParams.set('setting', setting);
  }
  if (view && collection) {
    url.searchParams.set('collection', collection);
  }
  if (canvas && !collection && !opensCanvas(view)) {
    url.searchParams.set('canvas', 'list');
  }
  return url.href;
}

export function writeLocation(place, push) {
  const href = locationFor(window.location.href, place);
  if (href !== window.location.href) {
    window.history[push ? 'pushState' : 'replaceState'](null, '', href);
  }

  const screen = screenForLocation(place);
  const canHighlight = screen ? canOpenScreen(screen) : canOpenDocs;
  const activeView = screen?.view ?? null;
  document.querySelectorAll('#toplevel_page_docspress .wp-submenu a').forEach((item) => {
    const params = new URL(item.href).searchParams;
    const current =
      canHighlight &&
      params.get('page') === 'docspress' &&
      params.get('view') === activeView &&
      params.get('setting') === (screen?.setting ?? null);
    item.classList.toggle('current', current);
    item.parentElement.classList.toggle('current', current);
    if (current) {
      item.setAttribute('aria-current', 'page');
    } else {
      item.removeAttribute('aria-current');
    }
  });
}
