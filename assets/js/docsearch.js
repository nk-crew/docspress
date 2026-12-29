import { lockPageForDocSearch } from './page-lock.js';

const BUTTON = '.docspress-docsearch-button';

const isApple = /Mac|iPhone|iPod|iPad/i.test(window.navigator.platform);

// The button DocSearch draws itself, so its styles fit.
const buttonHTML = `<button type="button" class="DocSearch DocSearch-Button docspress-docsearch-button" aria-label="Search (${isApple ? 'Meta' : 'Control'}+k)" aria-keyshortcuts="${isApple ? 'Meta' : 'Control'}+k">
	<span class="DocSearch-Button-Container">
		<svg width="20" height="20" class="DocSearch-Search-Icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="8" stroke="currentColor" fill="none" stroke-width="1.4"></circle><path d="m21 21-4.3-4.3" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"></path></svg>
		<span class="DocSearch-Button-Placeholder">Search</span>
	</span>
	<span class="DocSearch-Button-Keys"><kbd class="DocSearch-Button-Key${isApple ? '' : ' DocSearch-Button-Key--ctrl'}">${isApple ? '⌘' : 'Ctrl'}</kbd><kbd class="DocSearch-Button-Key">K</kbd></span>
</button>`;

/**
 * Put the search button into the DocSearch containers that have none, such as those of a new article.
 */
export function drawDocSearchButtons() {
	// The router does not know the button, and leaves it in an element it takes for another part of the page.
	for (const button of document.querySelectorAll(BUTTON)) {
		if (!button.closest('.docspress-docsearch')) {
			button.remove();
		}
	}
	for (const container of document.querySelectorAll('.docspress-docsearch')) {
		const { docsearchAppId, docsearchApiKey, docsearchIndexName } =
			container.dataset;
		if (
			docsearchAppId &&
			docsearchApiKey &&
			docsearchIndexName &&
			!container.querySelector(BUTTON)
		) {
			container.innerHTML = buttonHTML;
		}
	}
}

// Unlike an import, a script that failed to load can be asked for again.
function loadScript(src) {
	return new Promise((resolve, reject) => {
		const script = document.createElement('script');
		script.src = src;
		script.onload = resolve;
		script.onerror = reject;
		document.head.append(script);
	});
}

// The index of a theme template, and of a page cached before the settings came with the script data.
function containerIndex(button) {
	const { docsearchAppId, docsearchApiKey, docsearchIndexName } =
		button.closest('.docspress-docsearch').dataset;
	return {
		appId: docsearchAppId,
		apiKey: docsearchApiKey,
		indexName: docsearchIndexName,
	};
}

function createDocSearch(src, index) {
	let instance;
	let listening = false;
	let loading = false;
	let pressed;
	let opener;
	let address;

	// DocSearch leaves the focus to the page.
	function onToggle(open) {
		if (!open) {
			// The focus returns after a press next to the window has moved it there, and stays with a chosen result.
			setTimeout(() => {
				if (window.location.href === address) {
					opener?.focus({ preventScroll: true });
				}
			});
			return;
		}
		search.onOpen?.();
		address = window.location.href;
		// Safari does not focus a pressed button.
		opener =
			document.activeElement === document.body
				? document.querySelector(BUTTON)
				: document.activeElement;
		document
			.querySelector('.DocSearch-Input')
			?.focus({ preventScroll: true });
	}

	async function load({ appId, apiKey, indexName }) {
		await loadScript(src);
		lockPageForDocSearch(onToggle);
		instance = window.docsearch({
			appId,
			apiKey,
			indexName,
			// The page keeps its own buttons, because every article brings new ones.
			container: document.createElement('div'),
			onReady() {
				listening = true;
			},
		});
	}

	async function openSearch(button) {
		const { activeElement, body } = document;
		pressed = {
			href: window.location.href,
			focus: activeElement === body ? button : activeElement,
		};
		if (!instance) {
			button.setAttribute('aria-busy', 'true');
			if (loading) {
				return;
			}
			loading = true;
			try {
				await load(index ?? containerIndex(button));
			} catch {
				// The next press tries again.
				return;
			} finally {
				loading = false;
				for (const busy of document.querySelectorAll(BUTTON)) {
					busy.removeAttribute('aria-busy');
				}
			}
			// The reader may have opened another article meanwhile, and pressed the button there.
			if (window.location.href !== pressed?.href) {
				return;
			}
		}
		pressed.focus.focus({ preventScroll: true });
		instance.open();
	}

	document.addEventListener('click', (e) => {
		const button = e.target.closest(BUTTON);
		if (button) {
			openSearch(button);
		}
	});

	// The shortcuts of DocSearch, which listens to them itself a few milliseconds after it is loaded.
	window.addEventListener('keydown', (e) => {
		const button = !listening && document.querySelector(BUTTON);
		if (!button) {
			return;
		}
		const [target] = e.composedPath();
		const typing =
			target.isContentEditable ||
			['INPUT', 'SELECT', 'TEXTAREA', 'BUTTON'].includes(target.tagName);
		if (
			((e.metaKey || e.ctrlKey) && e.key?.toLowerCase() === 'k') ||
			(e.key === '/' && !typing)
		) {
			e.preventDefault();
			openSearch(button);
		}
	});

	// Back and Forward can bring another page in under an open window.
	window.addEventListener('popstate', closeDocSearch);

	const search = {
		close() {
			pressed = undefined;
			if (instance?.isOpen) {
				instance.close();
			}
		},
	};

	return search;
}

/**
 * Load DocSearch once a reader presses its button or its keys.
 *
 * @param {Object}   vars                   Script data of the page.
 * @param {string}   vars.docsearch         Address of the DocSearch script.
 * @param {Object}   [vars.docsearch_index] Index from the settings. Without it the pressed container names one.
 * @param {Function} [onOpen]               Runs when the search window opens.
 */
export function initDocSearch(vars, onOpen) {
	// Each script bundles its own copy of this module, and a page has one search.
	window.docspressDocSearch ??= createDocSearch(
		vars.docsearch,
		vars.docsearch_index
	);
	window.docspressDocSearch.onOpen ??= onOpen;
}

/**
 * Close the search window, such as before another article takes the place of this one.
 */
export function closeDocSearch() {
	window.docspressDocSearch?.close();
}
