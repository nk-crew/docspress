const { documentElement } = document;
const positions = new Map();
let frame;

// In a browser without the Navigation API its own restored position stays.
const entryKey = () => window.navigation?.currentEntry?.key;

function remember() {
	const key = entryKey();
	if (key) {
		positions.set(key, { left: window.scrollX, top: window.scrollY });
	}
}

remember();
window.addEventListener('scroll', remember, { passive: true });

/**
 * Turn the theme's smooth scrolling off until the browser has finished a scroll of its own.
 */
function scrollInstantly() {
	documentElement.style.setProperty('scroll-behavior', 'auto', 'important');
	window.cancelAnimationFrame(frame);
	frame = window.requestAnimationFrame(() => {
		frame = window.requestAnimationFrame(() =>
			documentElement.style.removeProperty('scroll-behavior')
		);
	});
}

/**
 * Put the reader where a loaded page starts.
 *
 * @param {string} hash Hash of the opened address, if any.
 */
export function scrollToStart(hash) {
	// In some themes the body scrolls in place of the window.
	for (const scroller of [window, document.body]) {
		scroller.scrollTo({ left: 0, top: 0, behavior: 'instant' });
	}
	if (hash) {
		scrollInstantly();
		// Themes keep a heading clear of a sticky header with :target, which only a fragment navigation sets.
		window.location.replace(new URL(hash, window.location.href));
	}
	remember();
}

/**
 * Call on popstate. Browsers animate the restored position, or cut it to the height of the article still shown.
 *
 * @return {Function} Scrolls to the position of the opened history entry, once its article is in the page.
 */
export function restoreScroll() {
	const position = positions.get(entryKey());
	scrollInstantly();
	const scroll = () =>
		position && window.scrollTo({ ...position, behavior: 'instant' });
	return () => {
		scroll();
		// Chrome moves to the hash of the address after popstate.
		window.requestAnimationFrame(scroll);
	};
}
