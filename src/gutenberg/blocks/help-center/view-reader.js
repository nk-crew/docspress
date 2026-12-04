// eslint-disable-next-line import/extensions -- Browser modules resolve the full relative filename.
import { dismissOnBackdrop } from '../copy-page/view-dialog.js';

export function initializeReader({ vars, emit, moduleBase, state, navigate, loadDocSearch }) {
  const ROOT = '.docspress-help-center';
  const navigationTimeout = 10000;
  const MENU_OPEN = ':is(.docspress-help-center, .docspress-sidebar).is-menu-open';
  const menuRoot = (el) =>
    el.closest('.docspress-sidebar-composed') ||
    el.closest(ROOT) ||
    el.closest('.docspress-sidebar');
  const NAV_LINKS = [
    '.docspress-nav a',
    '.docspress-breadcrumbs a',
    '.docspress-children a',
    '.docspress-pager a',
    '.docspress-cols a',
    '.docspress-switcher a',
  ].join(',');

  const stripHash = (href) => href.replace(/#.*/, '');
  const decodeHash = (hash) => {
    try {
      return decodeURIComponent(hash.slice(1));
    } catch (e) {
      return hash.slice(1);
    }
  };
  let menuOpener = null;
  let inertNodes = [];
  const menuScroll = new Map();

  function setOutsideInert(root, side) {
    inertNodes.forEach((node) => node.removeAttribute('inert'));
    inertNodes = [];
    if (!side) {
      return;
    }
    const outside = [];
    for (let node = side; node && node !== root && node.parentElement; node = node.parentElement) {
      const kept = node;
      outside.push(
        ...Array.from(node.parentElement.children).filter((sibling) => sibling !== kept)
      );
    }
    inertNodes = outside.filter((node) => !node.hasAttribute('inert'));
    inertNodes.forEach((node) => node.setAttribute('inert', ''));
  }

  // Scroll the sidebar, not the page, so the open article shows.
  function revealCurrent(side) {
    const link = side?.querySelector('[aria-current="page"]');
    if (!link || side.scrollHeight <= side.clientHeight) {
      return;
    }
    const top =
      link.getBoundingClientRect().top - side.getBoundingClientRect().top + side.scrollTop;
    if (top < side.scrollTop || top > side.scrollTop + side.clientHeight - link.offsetHeight) {
      side.scrollTop = top - side.clientHeight / 2;
    }
  }

  function focusables(el) {
    return Array.from(
      el.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]), summary')
    ).filter((node) => node.offsetParent !== null);
  }

  function closeMenu(restoreFocus = true) {
    const root = document.querySelector(MENU_OPEN);
    document.body.classList.remove('docspress-menu-open');
    setOutsideInert(root, null);
    if (!root) {
      menuOpener = null;
      return;
    }
    const side = root.querySelector('.docspress-side');
    if (side?.dataset.docspressSidebar) {
      menuScroll.set(side.dataset.docspressSidebar, side.scrollTop);
    }
    root.classList.remove('is-menu-open');
    menuOpener
      ?.closest('.docspress-bar')
      ?.querySelector('.docspress-menubtn')
      ?.setAttribute('aria-expanded', 'false');
    if (restoreFocus && menuOpener && menuOpener.isConnected) {
      menuOpener.focus();
    }
    menuOpener = null;
  }

  function openMenu(opener, focusSearch) {
    const root = menuRoot(opener);
    const side = root?.querySelector('.docspress-side');
    if (!side) {
      return;
    }
    menuOpener = opener;
    root.classList.add('is-menu-open');
    document.body.classList.add('docspress-menu-open');
    opener
      .closest('.docspress-bar')
      .querySelector('.docspress-menubtn')
      ?.setAttribute('aria-expanded', 'true');
    setOutsideInert(root.closest(ROOT) || root, side);

    const search = side.querySelector('.docspress-search-field');
    if (focusSearch && search) {
      search.focus({ preventScroll: true });
    } else {
      side.querySelector('.docspress-side-close')?.focus({ preventScroll: true });
    }
    const scrollTop = menuScroll.get(side.dataset.docspressSidebar);
    if (scrollTop === undefined) {
      revealCurrent(side);
    } else {
      side.scrollTop = scrollTop;
    }
  }

  function trapFocus(e) {
    const side = document.querySelector(`${MENU_OPEN} .docspress-side`);
    if (!side || e.key !== 'Tab') {
      return;
    }
    const items = focusables(side);
    if (!items.length) {
      return;
    }
    const first = items[0];
    const last = items[items.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first.focus();
    } else if (!side.contains(document.activeElement)) {
      e.preventDefault();
      first.focus();
    }
  }

  function closeDetails(except) {
    document.querySelectorAll('.docspress-switcher[open]').forEach((details) => {
      if (details !== except) {
        details.open = false;
      }
    });
  }

  function initAnchors() {
    if (!vars.anchorLinks) {
      return;
    }

    const base = document.querySelector('base')
      ? window.location.pathname + window.location.search
      : '';
    document
      .querySelectorAll('.docspress-content :is(h2, h3, h4)[id]:not([data-docspress-nav-label])')
      .forEach((heading) => {
        if (heading.querySelector('.anchorjs-link')) {
          return;
        }

        const anchor = document.createElement('a');
        anchor.className = 'anchorjs-link';
        anchor.href = `${base}#${heading.id}`;
        anchor.setAttribute('aria-label', vars.anchorLabel);
        anchor.setAttribute('data-anchorjs-icon', '#');
        heading.appendChild(anchor);
      });
  }

  function initDocSearch() {
    const containers = document.querySelectorAll('.docspress-docsearch');
    if (!containers.length || !loadDocSearch) {
      return;
    }

    loadDocSearch()
      .then((docsearch) => {
        containers.forEach((element) => {
          const {
            docsearchAppId: appId,
            docsearchApiKey: apiKey,
            docsearchIndexName: indexName,
          } = element.dataset;
          if (appId && apiKey && indexName && element.isConnected && !element.childElementCount) {
            docsearch({ appId, apiKey, indexName, container: element, debug: false });
          }
        });
      })
      .catch(() => undefined);
  }

  const cache = new Map();
  let navigation = null;
  let currentPath = window.location.pathname + window.location.search;
  let pendingSidebar;
  let nativeNavigation;

  function loadAssets(html, base) {
    const selector = 'link[rel="stylesheet"][href], style[id]';
    const page = new DOMParser().parseFromString(html, 'text/html');
    const pending = [];
    const existing = Array.from(document.querySelectorAll(selector));
    ['table-of-contents', 'feedback', 'copy-page'].forEach((name) => {
      const view = page.getElementById(`docspress-${name}-view-script-module-js-module`);
      if (view?.getAttribute('src') && !view.closest(ROOT)) {
        const source = new URL(view.getAttribute('src'), base);
        const expected = moduleBase && new URL(`gutenberg/blocks/${name}/view.js`, moduleBase);
        if (
          expected &&
          source.origin === expected.origin &&
          source.pathname === expected.pathname
        ) {
          pending.push(import(/* webpackIgnore: true */ source.href));
        } else {
          pending.push(
            Promise.reject(new Error('DocsPress module URL did not match the reader assets.'))
          );
        }
      }
    });

    page.querySelectorAll(selector).forEach((asset) => {
      if (asset.closest(ROOT)) {
        return;
      }
      const isLink = asset.tagName === 'LINK';
      const href = isLink ? new URL(asset.getAttribute('href'), base).href : '';
      const found = existing.find((el) =>
        isLink
          ? el.tagName === 'LINK' && el.href === href
          : el.tagName === 'STYLE' && el.id === asset.id
      );
      if (found) {
        if (!isLink && found.textContent !== asset.textContent) {
          found.textContent = asset.textContent;
        }
        return;
      }
      const clone = isLink ? document.createElement('link') : document.createElement('style');
      if (isLink) {
        clone.rel = 'stylesheet';
        clone.href = href;
        if (asset.media) {
          clone.media = asset.media;
        }
        pending.push(
          new Promise((resolve) => {
            clone.addEventListener('load', resolve, { once: true });
            clone.addEventListener('error', resolve, { once: true });
          })
        );
      } else {
        clone.id = asset.id;
        clone.textContent = asset.textContent;
      }
      document.head.appendChild(clone);
    });

    return Promise.all(pending);
  }

  async function render(href, entry, push) {
    const token = Symbol(href);
    navigation = token;
    state.navigating = true;
    try {
      await loadAssets(entry.html, entry.url);
    } catch {
      if (navigation === token) {
        if (window.location.href === href) {
          window.location.reload();
        } else {
          window.location.href = href;
        }
      }
      return;
    }
    if (navigation !== token) {
      return;
    }

    const root = document.querySelector(ROOT);
    if (!root) {
      state.navigating = false;
      window.location = href;
      return;
    }
    const side = root.querySelector('.docspress-side');
    const sideScroll = side?.getClientRects().length ? side.scrollTop : undefined;
    document.querySelector('.docspress-md[open]')?.close();
    closeMenu(false);
    const holder = document.createElement('div');
    holder.innerHTML = entry.root;
    const next = holder.firstElementChild;
    root.replaceWith(next);
    state.navigating = false;
    document.title = entry.title;
    if (entry.editHref) {
      document.querySelector('#wp-admin-bar-edit .ab-item')?.setAttribute('href', entry.editHref);
    }
    if (push) {
      window.history.pushState(null, entry.title, href);
    }
    currentPath = window.location.pathname + window.location.search;

    const target =
      window.location.hash && document.getElementById(decodeHash(window.location.hash));
    if (target) {
      target.scrollIntoView();
    } else if (next.getBoundingClientRect().top < 0) {
      next.scrollIntoView();
    }
    const title = next.querySelector('.docspress-title, h1');
    if (title) {
      title.setAttribute('tabindex', '-1');
      title.focus({ preventScroll: true });
    }
    const nextSide = next.querySelector('.docspress-side');
    if (
      nextSide &&
      sideScroll !== undefined &&
      nextSide.dataset.docspressSidebar === side.dataset.docspressSidebar
    ) {
      nextSide.scrollTop = sideScroll;
    } else {
      revealCurrent(nextSide);
    }
    initAnchors();
    initDocSearch();
    emit(document, 'docspress_ajax_loaded', {
      data: { href, title: entry.title, doc: entry.root, html: entry.html },
    });
  }

  function renderNative(href, entry, token, deadline) {
    const side = document.querySelector(`${ROOT} .docspress-side`);
    pendingSidebar = side?.getClientRects().length
      ? { id: side.dataset.docspressSidebar, scrollTop: side.scrollTop }
      : undefined;
    document.querySelector('.docspress-md[open]')?.close();
    closeMenu(false);
    navigate(href, entry.html, deadline, () => {
      if (navigation !== token) {
        return false;
      }
      nativeNavigation = token;
      return true;
    })
      .catch(() => {
        if (navigation === token) {
          window.location = href;
        }
      })
      .finally(() => {
        if (nativeNavigation === token) {
          nativeNavigation = undefined;
        }
      });
  }

  function load(href) {
    const root = document.querySelector(ROOT);
    const native = navigate && root?.hasAttribute('data-wp-router-region');
    const key = native ? stripHash(href) : href;
    const token = Symbol(href);
    const deadline = Date.now() + navigationTimeout;
    navigation = token;
    const cached = cache.get(key);
    if (cached) {
      if (native) {
        renderNative(href, cached, token, deadline);
      } else {
        render(href, cached, true);
      }
      return;
    }

    root?.setAttribute('aria-busy', 'true');
    const request = new AbortController();
    const timeout = setTimeout(() => request.abort(), navigationTimeout);
    fetch(href, { credentials: 'same-origin', signal: request.signal })
      .then((response) =>
        response.ok ? response.text().then((html) => ({ html, url: response.url })) : null
      )
      .then((result) => {
        if (navigation !== token) {
          return;
        }
        const page = result && new DOMParser().parseFromString(result.html, 'text/html');
        const next = page && page.querySelector(`${ROOT}[data-docspress-ajax]`);
        if (
          !next ||
          (native &&
            next.getAttribute('data-wp-router-region') !==
              root.getAttribute('data-wp-router-region'))
        ) {
          window.location = href;
          return;
        }
        const edit = page.querySelector('#wp-admin-bar-edit .ab-item');
        const entry = {
          html: result.html,
          url: result.url,
          root: next.outerHTML,
          title: page.querySelector('title')?.textContent || document.title,
          editHref: edit?.getAttribute('href'),
          editText: edit?.textContent,
        };
        cache.set(key, entry);
        if (native) {
          renderNative(href, entry, token, deadline);
        } else {
          render(href, entry, true);
        }
      })
      .catch(() => {
        if (navigation === token) {
          window.location = href;
        }
      })
      .finally(() => clearTimeout(timeout));
  }

  function onNavClick(e, link) {
    if (
      e.defaultPrevented ||
      e.button > 0 ||
      e.metaKey ||
      e.ctrlKey ||
      e.shiftKey ||
      e.altKey ||
      link.target === '_blank' ||
      link.origin !== window.location.origin ||
      !link.closest(`${ROOT}[data-docspress-ajax]`)
    ) {
      return;
    }
    if (stripHash(link.href) === stripHash(window.location.href)) {
      return;
    }
    e.preventDefault();
    load(link.href);
  }

  function initAjax() {
    const root = document.querySelector(`${ROOT}[data-docspress-ajax]`);
    if (!root) {
      return;
    }
    window.addEventListener('pagehide', () => {
      navigation = null;
    });
    const edit = document.querySelector('#wp-admin-bar-edit .ab-item');
    const native = navigate && root.hasAttribute('data-wp-router-region');
    cache.set(native ? stripHash(window.location.href) : window.location.href, {
      html: document.documentElement.outerHTML,
      url: window.location.href,
      root: root.outerHTML,
      title: document.title,
      editHref: edit?.getAttribute('href'),
      editText: edit?.textContent,
    });
    if (navigate && root.hasAttribute('data-wp-router-region')) {
      window.addEventListener('popstate', () => {
        navigation = null;
        if (nativeNavigation) {
          window.location.reload();
        } else {
          document.querySelector(ROOT)?.removeAttribute('aria-busy');
        }
      });
      return;
    }
    // Back and Forward fire popstate for hash changes too; only a new page re-renders.
    window.addEventListener('popstate', () => {
      if (window.location.pathname + window.location.search === currentPath) {
        return;
      }
      const entry = cache.get(window.location.href) || cache.get(stripHash(window.location.href));
      if (entry) {
        render(window.location.href, entry, false);
      } else {
        window.location.reload();
      }
    });
  }

  const searchVars = vars.search || {};
  const isMac = /Mac|iPhone|iPad|iPod/.test(navigator.platform || navigator.userAgent);
  const search = {
    el: null,
    input: null,
    list: null,
    status: null,
    body: null,
    foot: null,
    progress: null,
    opener: null,
    documentation: 0,
    options: [],
    sel: -1,
    timer: 0,
    request: null,
    enter: false,
    fallback: '',
  };

  const format = (text, value) => text.replace('%s', () => value);

  function make(tag, className, text) {
    const node = document.createElement(tag);
    if (className) {
      node.className = className;
    }
    if (text) {
      node.textContent = text;
    }
    return node;
  }

  // Text with each search word in bold, built as nodes so result text is never parsed as HTML.
  function marked(text, terms) {
    const frag = document.createDocumentFragment();
    const words = terms.map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).filter(Boolean);
    if (!words.length) {
      frag.append(text);
      return frag;
    }
    text.split(new RegExp(`(${words.join('|')})`, 'gi')).forEach((part, i) => {
      frag.append(i % 2 ? make('mark', '', part) : part);
    });
    return frag;
  }

  function buildSearch() {
    const root = make('dialog', 'docspress-dialog docspress-search-dialog');
    root.innerHTML = `<div class="docspress-search-input">${
      searchVars.icon || ''
    }<input type="search" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="docspress-search-list" autocomplete="off" spellcheck="false" maxlength="200" autofocus><span class="docspress-search-progress" role="status" hidden><span class="screen-reader-text"></span></span><button type="button" class="docspress-search-close" data-docspress-search-close>${
      searchVars.close || ''
    }</button></div>
        <div class="docspress-search-body" hidden><div id="docspress-search-list" role="listbox"></div><div class="docspress-search-status" role="status"></div></div>
        <div class="docspress-search-foot" aria-hidden="true" hidden><span><kbd>↑</kbd><kbd>↓</kbd> </span><span><kbd>↵</kbd> </span><span><kbd>Esc</kbd> </span></div>`;
    const hints = [searchVars.move, searchVars.open, searchVars.esc];
    root
      .querySelectorAll('.docspress-search-foot > span')
      .forEach((span, i) => span.append(hints[i]));
    root.setAttribute('aria-label', searchVars.label);
    search.input = root.querySelector('input');
    search.input.setAttribute('aria-label', searchVars.label);
    search.input.placeholder = searchVars.label;
    root.querySelector('.docspress-search-close').setAttribute('aria-label', searchVars.dismiss);
    search.list = root.querySelector('[role="listbox"]');
    search.list.setAttribute('aria-label', searchVars.results);
    search.status = root.querySelector('.docspress-search-status');
    search.body = root.querySelector('.docspress-search-body');
    search.foot = root.querySelector('.docspress-search-foot');
    search.progress = root.querySelector('.docspress-search-progress');
    search.progress.firstElementChild.textContent = searchVars.loading || 'Searching…';
    document.body.appendChild(root);
    search.el = root;
  }

  function selectOption(index) {
    const { options } = search;
    if (!options.length) {
      search.sel = -1;
      search.input.removeAttribute('aria-activedescendant');
      return;
    }
    search.sel = (index + options.length) % options.length;
    options.forEach((option, i) => option.setAttribute('aria-selected', String(i === search.sel)));
    const current = options[search.sel];
    search.input.setAttribute('aria-activedescendant', current.id);
    current.scrollIntoView({ block: 'nearest' });
  }

  function isSearchOpen() {
    return !!search.el?.open;
  }

  function closeSearch(restoreFocus = true) {
    if (!isSearchOpen()) {
      return;
    }
    clearTimeout(search.timer);
    search.timer = 0;
    search.enter = false;
    search.request?.abort();
    search.request = null;
    search.progress.hidden = true;
    search.el.close();
    state.searchOpen = false;
    document.body.classList.remove('docspress-search-open');
    if (restoreFocus && search.opener && search.opener.isConnected) {
      search.opener.focus({ preventScroll: true });
    }
    search.opener = null;
  }

  function goTo(link) {
    const { href } = link;
    closeSearch(false);
    if (stripHash(href) === stripHash(window.location.href)) {
      window.location.hash = new URL(href).hash;
      return;
    }
    if (
      document.querySelector(`${ROOT}[data-docspress-ajax]`) &&
      link.origin === window.location.origin
    ) {
      load(href);
      return;
    }
    window.location.href = href;
  }

  function clearSearchResults() {
    search.list.textContent = '';
    search.status.textContent = '';
    search.options = [];
    search.fallback = '';
    search.body.hidden = true;
    search.foot.hidden = true;
    search.input.setAttribute('aria-expanded', 'false');
    selectOption(0);
  }

  function drawResults(data, query) {
    const terms = query.toLowerCase().split(/\s+/).filter(Boolean);
    const groups = data?.groups || [];
    groups.forEach((group, g) => {
      const box = make('div', 'docspress-search-group');
      const label = make(
        'div',
        'docspress-search-group-label',
        group.current ? format(searchVars.in, group.documentation.title) : group.documentation.title
      );
      label.id = `docspress-search-g${g}`;
      box.setAttribute('role', 'group');
      box.setAttribute('aria-labelledby', label.id);
      box.appendChild(label);

      group.items.forEach((item) => {
        const option = make('a', 'docspress-search-option');
        option.href = item.url;
        option.id = `docspress-search-o${search.options.length}`;
        option.setAttribute('role', 'option');
        option.setAttribute('aria-selected', 'false');
        option.tabIndex = -1;
        const title = make('b');
        title.appendChild(marked(item.title, terms));
        if (item.heading) {
          const heading = make('span', 'docspress-search-heading', ' › ');
          heading.appendChild(marked(item.heading.text, terms));
          title.appendChild(heading);
        }
        option.appendChild(title);
        const meta = [item.collection, item.excerpt].filter(Boolean).join(' · ');
        if (meta) {
          const small = make('small');
          small.appendChild(marked(meta, terms));
          option.appendChild(small);
        }
        box.appendChild(option);
        search.options.push(option);
      });
      search.list.appendChild(box);
    });

    search.input.setAttribute('aria-expanded', String(search.options.length > 0));

    if (!data) {
      // Without the search route the results page still answers.
      const page = new URL(searchVars.page);
      page.searchParams.set('s', query);
      page.searchParams.set('post_type', 'docs');
      search.fallback = page.href;
      const link = make('a', '', format(searchVars.fallback, query));
      link.href = search.fallback;
      search.status.appendChild(make('p', 'docspress-search-error', vars.error_message));
      search.status.appendChild(make('p')).appendChild(link);
    } else if (!search.options.length) {
      search.status.appendChild(make('p', 'docspress-search-none', format(searchVars.none, query)));
    }
    search.body.hidden = false;
    search.foot.hidden = !search.options.length;
    selectOption(0);
    // Enter pressed before these results arrived opens the first of them, not a stale one.
    if (search.enter) {
      search.enter = false;
      if (search.options[0]) {
        goTo(search.options[0]);
      } else if (search.fallback) {
        window.location.href = search.fallback;
      }
    }
  }

  function runSearch() {
    clearTimeout(search.timer);
    search.timer = 0;
    const query = search.input.value.trim();
    search.request?.abort();
    search.request = null;
    search.progress.hidden = !query;
    if (!query) {
      return;
    }

    const url = new URL(vars.search_url);
    url.searchParams.set('s', query);
    url.searchParams.set('format', 'json');
    if (search.documentation) {
      url.searchParams.set('documentation', search.documentation);
    }
    const controller = new AbortController();
    search.request = controller;
    fetch(url, {
      signal: controller.signal,
      headers: vars.search_nonce ? { 'X-WP-Nonce': vars.search_nonce } : {},
    })
      .then((response) => (response.ok ? response.json() : null))
      .catch((error) => (error.name === 'AbortError' ? undefined : null))
      .then((data) => {
        if (search.request !== controller || data === undefined) {
          return;
        }
        search.request = null;
        search.progress.hidden = true;
        drawResults(data && Array.isArray(data.groups) ? data : null, query);
      });
  }

  function openSearch(opener) {
    if (!search.el) {
      buildSearch();
      dismissOnBackdrop(search.el, () => closeSearch());
      search.el.addEventListener('cancel', (event) => {
        event.preventDefault();
        closeSearch();
      });
    }
    const source = opener || document.querySelector('[data-docspress-search]');
    if (document.querySelector(MENU_OPEN)) {
      closeMenu();
      search.opener = document.activeElement;
    } else {
      search.opener = opener || document.activeElement;
    }
    search.documentation = parseInt(source?.getAttribute('data-docspress-search'), 10) || 0;
    clearSearchResults();
    search.input.value = source?.getAttribute('data-query') || '';
    search.el.showModal();
    state.searchOpen = true;
    document.dispatchEvent(new Event('docspress_search_opened'));
    document.body.classList.add('docspress-search-open');
    search.input.focus();
    search.input.select();
    runSearch();
  }

  function onSearchKey(e) {
    if (e.target === search.input) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        selectOption(search.sel + (e.key === 'ArrowDown' ? 1 : -1));
        return;
      }
      if (e.key === 'Enter' && !e.isComposing) {
        e.preventDefault();
        if (search.timer || search.request) {
          search.enter = true;
          if (search.timer) {
            runSearch();
          }
        } else if (search.options[search.sel]) {
          goTo(search.options[search.sel]);
        } else if (search.fallback) {
          window.location.href = search.fallback;
        }
        return;
      }
    }
    if (e.key === 'Tab') {
      const items = focusables(search.el).filter((node) => !node.matches('[role="option"]'));
      const first = items[0];
      const last = items[items.length - 1];
      if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
      }
    }
  }

  if (searchVars.mode === 'dialog') {
    document.documentElement.classList.add('docspress-js');
    if (isMac) {
      document.documentElement.classList.add('docspress-mac');
    }

    document.addEventListener('keydown', (e) => {
      if (e.target.closest?.('.docspress-md[open]')) {
        return;
      }
      const shortcut =
        (isMac ? e.metaKey && !e.ctrlKey : e.ctrlKey && !e.metaKey) &&
        !e.altKey &&
        !e.shiftKey &&
        e.key.toLowerCase() === 'k';
      if (shortcut) {
        e.preventDefault();
        if (isSearchOpen()) {
          closeSearch();
        } else {
          openSearch();
        }
        return;
      }
      if (isSearchOpen()) {
        if (e.key === 'Escape') {
          e.preventDefault();
          e.stopImmediatePropagation();
          closeSearch();
          return;
        }
        onSearchKey(e);
        return;
      }
      const typing = e.target.closest?.('input, textarea, select, [contenteditable]');
      if (e.key === '/' && !typing && !e.metaKey && !e.ctrlKey && !e.altKey) {
        e.preventDefault();
        openSearch();
      }
    });

    // Back and Forward can bring another page in under the open dialog.
    window.addEventListener('popstate', () => closeSearch());

    document.addEventListener('input', (e) => {
      if (search.input && e.target === search.input && isSearchOpen()) {
        search.request?.abort();
        search.request = null;
        search.enter = false;
        clearTimeout(search.timer);
        clearSearchResults();
        const hasQuery = !!search.input.value.trim();
        search.progress.hidden = !hasQuery;
        search.timer = hasQuery ? setTimeout(runSearch, 150) : 0;
      }
    });
  }

  document.addEventListener('click', (e) => {
    const target = e.target instanceof Element ? e.target : null;
    if (!target) {
      return;
    }

    if (search.el?.contains(target)) {
      if (target.closest('[data-docspress-search-close]')) {
        closeSearch();
        return;
      }
      const link = target.closest('a[href]');
      if (link && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey && e.button === 0) {
        e.preventDefault();
        goTo(link);
      }
      return;
    }

    if (target.closest('.docspress-md')) {
      return;
    }

    if (
      target.closest(
        ':is(.docspress-menubtn, .docspress-bar-search, .docspress-side-close, [data-docspress-search])[data-wp-on--click]'
      )
    ) {
      return;
    }

    const searchOpener =
      searchVars.mode === 'dialog' &&
      target.closest('[data-docspress-search]:not([data-wp-on--click])');
    if (searchOpener) {
      openSearch(searchOpener);
      return;
    }

    const opener = target.closest(
      ':is(.docspress-menubtn, .docspress-bar-search):not([data-wp-on--click])'
    );
    if (opener) {
      if (menuRoot(opener)?.classList.contains('is-menu-open')) {
        closeMenu();
      } else {
        openMenu(opener, opener.classList.contains('docspress-bar-search'));
      }
      return;
    }
    if (target.closest('.docspress-side-close:not([data-wp-on--click])')) {
      closeMenu();
      return;
    }

    const openRoot = document.querySelector(MENU_OPEN);
    if (openRoot && !target.closest('.docspress-side')) {
      closeMenu();
    }

    const summary = target.closest('.docspress-switcher > summary');
    closeDetails(summary ? summary.parentElement : target.closest('details'));

    const link = target.closest(NAV_LINKS);
    if (link) {
      onNavClick(e, link);
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.target.closest?.('.docspress-dialog[open]')) {
      return;
    }
    if (e.key === 'Escape') {
      const open = document.querySelector('.docspress-switcher[open]');
      if (open) {
        if (!open.hasAttribute('data-wp-on-document--keydown')) {
          open.open = false;
          open.querySelector('summary').focus();
        }
        return;
      }
      if (document.querySelector(MENU_OPEN)) {
        closeMenu();
      }
      return;
    }
    trapFocus(e);
  });

  function init() {
    initAnchors();
    initDocSearch();
    initAjax();
    revealCurrent(document.querySelector('.docspress-side'));
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  function syncEditLink() {
    const toolbar = document.querySelector('#wp-admin-bar-root-default');
    const entry = cache.get(stripHash(window.location.href));
    if (!toolbar || !entry) {
      return;
    }
    const item = toolbar.querySelector('#wp-admin-bar-edit');
    if (!entry.editHref) {
      item?.remove();
      return;
    }
    const link = item?.querySelector('.ab-item') || document.createElement('a');
    link.className = 'ab-item';
    link.href = entry.editHref;
    link.textContent = entry.editText;
    if (!item) {
      const field = document.createElement('li');
      field.id = 'wp-admin-bar-edit';
      field.setAttribute('role', 'group');
      link.setAttribute('role', 'menuitem');
      field.append(link);
      toolbar.append(field);
    }
  }

  return {
    openSearch,
    closeMenu,
    toggleMenu(opener) {
      if (menuRoot(opener)?.classList.contains('is-menu-open')) {
        closeMenu();
      } else {
        openMenu(opener, opener.classList.contains('docspress-bar-search'));
      }
    },
    scrollToReader() {
      const root = document.querySelector(ROOT);
      if (!window.location.hash && root?.getBoundingClientRect().top < 0) {
        root.scrollIntoView();
      }
    },
    refresh() {
      const root = document.querySelector(ROOT);
      if (!root) {
        return;
      }

      currentPath = window.location.pathname + window.location.search;
      closeMenu(false);
      closeSearch(false);
      syncEditLink();
      const heading = root.querySelector('.docspress-title, h1');
      heading?.setAttribute('tabindex', '-1');
      heading?.focus({ preventScroll: true });
      initAnchors();
      initDocSearch();
      const side = root.querySelector('.docspress-side');
      if (pendingSidebar && side?.dataset.docspressSidebar === pendingSidebar.id) {
        side.scrollTop = pendingSidebar.scrollTop;
      } else {
        revealCurrent(side);
      }
      pendingSidebar = undefined;
      emit(document, 'docspress_ajax_loaded', {
        data: {
          href: window.location.href,
          title: document.title,
          doc: root.outerHTML,
          html: document.documentElement.outerHTML,
        },
      });
    },
  };
}
