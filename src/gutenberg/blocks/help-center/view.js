import { getConfig, getElement, store, withSyncEvent } from '@wordpress/interactivity';

// eslint-disable-next-line import/extensions -- Browser modules resolve the full relative filename.
import { initializeReader } from './view-reader.js';

const namespace = 'docspress/reader';
const vars = getConfig(namespace) || {};
let router;
let controller;
let pendingNavigation;

function refresh(readerState, url) {
  if (url && url !== readerState.currentURL) {
    readerState.currentURL = url;
    controller?.refresh();
  }
}

const { state } = store(namespace, {
  state: {
    navigating: false,
    searchOpen: false,
    currentURL: window.location.href,
    routerReady: false,
  },
  actions: {
    openSearch() {
      controller?.openSearch(getElement().ref);
    },
    toggleMenu() {
      const { ref } = getElement();
      if (ref.hasAttribute('data-docspress-search')) {
        controller?.openSearch(ref);
      } else {
        controller?.toggleMenu(ref);
      }
    },
    closeMenu() {
      controller?.closeMenu();
    },
    dismissSwitcher: withSyncEvent((event) => {
      const { ref } = getElement();
      if (
        event.key === 'Escape' &&
        ref.open &&
        !document.querySelector('.docspress-dialog[open]')
      ) {
        event.stopImmediatePropagation();
        ref.open = false;
        ref.querySelector('summary')?.focus();
      }
    }),
  },
  callbacks: {
    syncNavigation() {
      if (state.routerReady) {
        const { url } = router.state;
        window.requestAnimationFrame(() => {
          if (url === router.state.url) {
            refresh(state, url);
          }
        });
      }
    },
  },
});

const routerReady = vars.router
  ? import('@wordpress/interactivity-router').then((module) => {
      router = module;
      state.routerReady = true;
      return module;
    })
  : null;

controller = initializeReader({
  vars,
  loadDocSearch: () => import('docspress/docsearch-provider').then((module) => module.default),
  navigate: routerReady
    ? async (href, html) => {
        const navigation = Symbol(href);
        pendingNavigation = navigation;
        state.navigating = true;
        try {
          const loaded = await routerReady;
          await loaded.actions.navigate(href, { html, force: true });
          if (pendingNavigation === navigation) {
            refresh(state, loaded.state.url);
            controller?.scrollToReader();
          }
        } catch (error) {
          if (pendingNavigation === navigation) {
            throw error;
          }
        } finally {
          if (pendingNavigation === navigation) {
            state.navigating = false;
          }
        }
      }
    : undefined,
  emit(target, type, detail) {
    target.dispatchEvent(
      Object.assign(new Event(type, { bubbles: true, cancelable: true }), detail)
    );
  },
  moduleBase: new URL('../../../', import.meta.url),
  state,
});
