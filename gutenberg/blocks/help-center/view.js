import { getElement, store, withSyncEvent } from '@wordpress/interactivity';

import { drawDocSearchButtons } from '../../../assets/js/docsearch.js';
import { readerConfig } from '../../../assets/js/reader-config.js';
// Browser modules resolve the full relative filename.
import { initializeReader } from './view-reader.js';

const namespace = 'docspress/reader';
const vars = readerConfig() || {};
let router;
let controller;
let pendingNavigation;
let activeCommit;

const stripHash = (href) => href.replace(/#.*/, '');

function refresh(readerState, url) {
	if (url && stripHash(url) !== stripHash(readerState.currentURL)) {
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
			drawDocSearchButtons();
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

const announcement = document.createElement('span');
if (routerReady) {
	announcement.className = 'screen-reader-text';
	announcement.setAttribute('role', 'status');
	document.body.append(announcement);
}

controller = initializeReader({
	vars,
	navigate: routerReady
		? async (href, html, deadline, ready) => {
				const navigation = Symbol(href);
				pendingNavigation = navigation;
				state.navigating = true;
				let timer;
				announcement.textContent = '';
				const announceTimer = setTimeout(() => {
					if (pendingNavigation === navigation) {
						announcement.textContent = vars.navigationLoading;
					}
				}, 400);
				try {
					const preparation = routerReady.then(async (loaded) => {
						await loaded.actions.prefetch(href, { html });
						return loaded;
					});
					const timeout = new Promise((_, reject) => {
						timer = setTimeout(
							() =>
								reject(
									new Error('DocsPress navigation timed out.')
								),
							Math.max(0, deadline - Date.now())
						);
					});
					const loaded = await Promise.race([preparation, timeout]);
					// WordPress can await script module execution after its last cancellation check.
					if (activeCommit) {
						await Promise.race([
							activeCommit.catch(() => {}),
							timeout,
						]);
					}
					if (!ready()) {
						return;
					}
					clearTimeout(announceTimer);
					announcement.textContent = '';
					activeCommit = loaded.actions.navigate(href);
					try {
						await activeCommit;
					} catch (error) {
						// The router looks the hash up as a selector, which fails on "#1-install" once the article is in place.
						if (window.location.href !== href) {
							throw error;
						}
					} finally {
						activeCommit = undefined;
					}
					if (pendingNavigation === navigation) {
						refresh(state, loaded.state.url);
					}
				} catch (error) {
					if (pendingNavigation === navigation) {
						throw error;
					}
				} finally {
					clearTimeout(timer);
					clearTimeout(announceTimer);
					if (pendingNavigation === navigation) {
						announcement.textContent = '';
						state.navigating = false;
					}
				}
			}
		: undefined,
	emit(target, type, detail) {
		target.dispatchEvent(
			Object.assign(
				new Event(type, { bubbles: true, cancelable: true }),
				detail
			)
		);
	},
	moduleBase: new URL('../../../', import.meta.url),
	state,
});
