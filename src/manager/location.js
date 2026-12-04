const utilityViews = ['feedback', 'categories', 'settings'];

export const isUtilityView = (view) => utilityViews.includes(view);

export const opensCanvas = (view) => view === 'shared' || isUtilityView(view);

export function readLocation(search, defaultView = null) {
  const params = new URLSearchParams(search);
  const target = params.get('view');
  const view = opensCanvas(target) ? target : parseInt(target, 10) || defaultView;
  const collection =
    typeof view === 'number' ? parseInt(params.get('collection'), 10) || null : null;
  const focus = opensCanvas(view) ? null : parseInt(params.get('focus'), 10) || null;

  return {
    view,
    collection,
    canvas: !!(collection || opensCanvas(view) || focus || params.get('canvas') === 'list'),
    focus,
    ...(view === 'settings' && params.get('setting') === 'feedback' ? { setting: 'feedback' } : {}),
  };
}

export function locationFor(href, { view, collection, canvas, setting }) {
  const url = new URL(href);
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
}
