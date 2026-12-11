const SCROLL_KEYS = {
	ArrowUp: -1,
	ArrowDown: 1,
	PageUp: -1,
	PageDown: 1,
	Home: -1,
	End: 1,
	' ': 1,
};

function createPageLock() {
	const { documentElement: root, body } = document;
	const windows = new Set();
	let positions = [];

	const isScroller = (overflow) => ['auto', 'scroll'].includes(overflow);

	function canScroll(target, axis, direction) {
		const [size, client, position] =
			axis === 'x'
				? ['scrollWidth', 'clientWidth', 'scrollLeft']
				: ['scrollHeight', 'clientHeight', 'scrollTop'];
		for (
			let el = target;
			el instanceof Element && el !== body && el !== root;
			el = el.parentElement
		) {
			const style = window.getComputedStyle(el);
			const room = el[size] - el[client];
			// Right to left, the position counts down from zero.
			const passed = Math.abs(el[position]);
			const forward =
				axis === 'x' && style.direction === 'rtl'
					? direction < 0
					: direction > 0;
			if (
				isScroller(axis === 'x' ? style.overflowX : style.overflowY) &&
				(forward ? passed < room - 1 : passed > 0)
			) {
				return true;
			}
		}
		return false;
	}

	function onWheel(event) {
		// The browser zooms with the same gesture.
		if (event.ctrlKey) {
			return;
		}
		const { deltaX, deltaY } = event;
		const sideways = Math.abs(deltaX) > Math.abs(deltaY);
		if (
			!canScroll(
				event.target,
				sideways ? 'x' : 'y',
				sideways ? deltaX : deltaY
			)
		) {
			event.preventDefault();
		}
	}

	let touch;
	function onTouchStart(event) {
		touch = event.touches.length === 1 ? event.touches[0] : undefined;
	}

	function onTouchMove(event) {
		if (!touch || event.touches.length !== 1) {
			return;
		}
		const [{ clientX, clientY }] = event.touches;
		const deltaX = touch.clientX - clientX;
		const deltaY = touch.clientY - clientY;
		const sideways = Math.abs(deltaX) > Math.abs(deltaY);
		if (
			event.cancelable &&
			!canScroll(
				event.target,
				sideways ? 'x' : 'y',
				sideways ? deltaX : deltaY
			)
		) {
			event.preventDefault();
		}
	}

	function onKeyDown(event) {
		const { key, target } = event;
		const direction = SCROLL_KEYS[key];
		if (
			!direction ||
			event.defaultPrevented ||
			target.closest('textarea, select, [contenteditable]') ||
			(target.closest('input') && !key.startsWith('Page')) ||
			(key === ' ' && target.closest('button, summary'))
		) {
			return;
		}
		if (!canScroll(target, 'y', event.shiftKey ? -direction : direction)) {
			event.preventDefault();
		}
	}

	// What the events above cannot stop, such as a dragged scrollbar or a search of the browser.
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
		['keydown', onKeyDown, {}],
		['scroll', onScroll, { capture: true }],
	];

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
				window.innerWidth > root.clientWidth ||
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
 * DocSearch reports no opening and closing, and its own lock moves the page: it hides the overflow of the body and
 * puts a margin there in place of the scrollbar.
 */
export function lockPageForDocSearch() {
	if (docSearchWatched) {
		return;
	}
	docSearchWatched = true;
	const { body } = document;
	new window.MutationObserver(() => {
		const open = !!body.querySelector(':scope > .DocSearch-Container');
		if (open === docSearchOpen) {
			return;
		}
		docSearchOpen = open;
		body.style.removeProperty('margin-right');
		if (!open) {
			body.style.removeProperty('overflow');
			unlockPage('docsearch');
			return;
		}
		// DocSearch hides it a moment later.
		const { overflow } = window.getComputedStyle(body);
		lockPage('docsearch');
		if (!body.classList.contains('docspress-page-locked')) {
			body.style.setProperty('overflow', overflow, 'important');
		}
	}).observe(body, { childList: true });
}
