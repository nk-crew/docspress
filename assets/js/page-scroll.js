const { documentElement } = document;
const positions = new Map();
let frame;

// Safari before 26.2 has no Navigation API. It restores the position right by itself.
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
	window.scrollTo({ left: 0, top: 0, behavior: 'instant' });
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
	return () => {
		if (position) {
			window.scrollTo({ ...position, behavior: 'instant' });
		}
	};
}
