const isScroller = (overflow) => ['auto', 'scroll'].includes(overflow);

function createPageLock() {
	const { documentElement: root, body } = document;
	const windows = new Set();
	let positions = [];

	// The shadow DOM hides the scrolled element from `event.target`.
	function scrollsInside(event, deltaX, deltaY) {
		return event.composedPath().some((el) => {
			if (!(el instanceof Element) || el === body || el === root) {
				return false;
			}
			const { overflowX, overflowY } = window.getComputedStyle(el);
			return (
				(deltaX &&
					isScroller(overflowX) &&
					el.scrollWidth > el.clientWidth) ||
				(deltaY &&
					isScroller(overflowY) &&
					el.scrollHeight > el.clientHeight)
			);
		});
	}

	function keepPage(event, deltaX, deltaY) {
		if (
			event.cancelable &&
			// A zoomed page moves on the screen with the same gestures.
			!(window.visualViewport?.scale > 1) &&
			!scrollsInside(event, deltaX, deltaY)
		) {
			event.preventDefault();
		}
	}

	function onWheel(event) {
		// The browser zooms with Ctrl and the wheel.
		if (!event.ctrlKey) {
			keepPage(event, event.deltaX, event.deltaY);
		}
	}

	let touch;
	function onTouchStart(event) {
		touch = event.touches.length === 1 ? event.touches[0] : undefined;
	}

	function onTouchMove(event) {
		if (touch && event.touches.length === 1) {
			const [{ clientX, clientY }] = event.touches;
			keepPage(event, clientX - touch.clientX, clientY - touch.clientY);
		}
	}

	// Keys, a dragged scrollbar and a search of the browser still move the page.
	function onScroll() {
		for (const { el, left, top } of positions) {
			if (el.scrollLeft !== left || el.scrollTop !== top) {
				el.scrollTo({ left, top, behavior: 'instant' });
			}
		}
	}

	const listeners = [
		['wheel', onWheel, { passive: false }],
		['touchstart', onTouchStart, { passive: true }],
		['touchmove', onTouchMove, { passive: false }],
		['scroll', onScroll, { capture: true }],
	];

	// Content wider than a phone makes `innerWidth` larger too, and touch screens lay scrollbars over the page.
	const takesSpace = () =>
		(window.innerWidth > root.clientWidth ||
			window.innerHeight > root.clientHeight) &&
		!window.matchMedia('(hover: none)').matches;

	/**
	 * Without its scrollbar the page gets wider, and everything in it moves. No replacement holds the place in every
	 * browser: next to `scrollbar-gutter` Chrome counts `vw` units anew, and Safari ignores it on a locked page.
	 */
	function hold() {
		positions = [root, body].map((el) => ({
			el,
			left: el.scrollLeft,
			top: el.scrollTop,
		}));
		for (const listener of listeners) {
			window.addEventListener(...listener);
		}
	}

	function release() {
		positions = [];
		for (const listener of listeners) {
			window.removeEventListener(...listener);
		}
		for (const el of [root, body]) {
			el.classList.remove('docspress-page-locked');
		}
	}

	return {
		lock(name) {
			const first = !windows.size;
			windows.add(name);
			if (!first) {
				return;
			}
			const own = window.getComputedStyle(root);
			const bodyStyle = window.getComputedStyle(body);
			// Without an overflow of its own the page takes the one of the body.
			const bodyScrollsPage =
				own.overflowX === 'visible' && own.overflowY === 'visible';
			const bodyScrolls =
				!bodyScrollsPage && isScroller(bodyStyle.overflowY);
			if (
				takesSpace() ||
				(bodyScrolls && body.offsetWidth > body.clientWidth)
			) {
				hold();
				return;
			}
			root.classList.toggle('docspress-page-locked', !bodyScrollsPage);
			body.classList.toggle(
				'docspress-page-locked',
				bodyScrollsPage || bodyScrolls
			);
		},
		unlock(name) {
			if (windows.delete(name) && !windows.size) {
				release();
			}
		},
	};
}

// Each script bundles its own copy of this module, and a page has one lock.
window.docspressPageLock ??= createPageLock();

/**
 * Stop the page from scrolling under a window, with everything in it left in its place.
 *
 * @param {string} name Window that opens.
 */
export function lockPage(name) {
	window.docspressPageLock.lock(name);
}

/**
 * Let the page scroll again once its last window is closed.
 *
 * @param {string} name Window that closes.
 */
export function unlockPage(name) {
	window.docspressPageLock.unlock(name);
}

let docSearchWatched = false;
let docSearchOpen = false;

/**
 * Use the DocsPress lock as soon as DocSearch inserts its modal, before the browser paints.
 *
 * @param {Function} [onToggle] Gets whether DocSearch has opened.
 */
export function lockPageForDocSearch(onToggle) {
	if (docSearchWatched) {
		return;
	}
	docSearchWatched = true;
	const { body } = document;
	const previous = document.createElement('div').style;
	new window.MutationObserver((changes) => {
		const open = !!body.querySelector(':scope > .DocSearch-Container');
		if (open === docSearchOpen) {
			return;
		}
		docSearchOpen = open;

		// DocSearch sets an inline margin at mount and unmount, even without its scrollbar rules.
		const styleChange = changes.find(({ type }) => type === 'attributes');
		if (styleChange) {
			const margin = 'margin-inline-end';
			previous.cssText = styleChange.oldValue ?? '';
			body.style.setProperty(
				margin,
				previous.getPropertyValue(margin),
				previous.getPropertyPriority(margin)
			);
		}

		if (open) {
			lockPage('docsearch');
		} else {
			unlockPage('docsearch');
		}
		onToggle?.(open);
	}).observe(body, {
		childList: true,
		attributeFilter: ['style'],
		attributeOldValue: true,
	});
}
