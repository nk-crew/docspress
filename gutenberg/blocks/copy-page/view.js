import { getElement, store, withSyncEvent } from '@wordpress/interactivity';

// Browser modules resolve the full relative filename.
import { lockPage, unlockPage } from '../../../assets/js/page-lock.js';
import { readerConfig } from '../../../assets/js/reader-config.js';
import { dismissOnBackdrop } from './view-dialog.js';

function readMarkdown(control, signal) {
	return fetch(control.dataset.markdownUrl, { signal }).then((response) => {
		if (
			!response.ok ||
			!response.headers.get('Content-Type')?.startsWith('text/markdown')
		) {
			throw new Error('Markdown unavailable');
		}
		return response.text();
	});
}

// For sites without HTTPS and browsers that refuse the Clipboard API.
function copySelection(text, host) {
	const area = document.createElement('textarea');
	area.value = text;
	area.readOnly = true;
	area.setAttribute('aria-hidden', 'true');
	area.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
	const focused = document.activeElement;
	const selection = document.getSelection();
	const range = selection.rangeCount ? selection.getRangeAt(0) : null;
	// An open dialog makes the rest of the page inert.
	(host.closest('dialog') || document.body).append(area);
	area.focus({ preventScroll: true });
	if (document.activeElement !== area) {
		area.remove();
		return false;
	}
	area.select();
	const copied = document.execCommand('copy');
	area.remove();
	if (range) {
		selection.removeAllRanges();
		selection.addRange(range);
	}
	focused?.focus({ preventScroll: true });
	return copied;
}

async function copyText(text, host) {
	try {
		if (window.ClipboardItem && navigator.clipboard.write) {
			// Safari allows a write after the click only for a promise.
			const content = text.then(
				(value) => new Blob([value], { type: 'text/plain' })
			);
			await navigator.clipboard.write([
				new window.ClipboardItem({ 'text/plain': content }),
			]);
		} else {
			await navigator.clipboard.writeText(await text);
		}
	} catch (error) {
		if (!copySelection(await text, host)) {
			throw error;
		}
	}
}

const resultTimers = new WeakMap();

function showResult(button, status, copied, control) {
	clearTimeout(resultTimers.get(button));
	button.dataset.copy = copied ? 'copied' : 'failed';
	status.textContent = copied
		? control.dataset.copied
		: control.dataset.copyFailed || 'Copy failed';
	resultTimers.set(
		button,
		setTimeout(() => {
			delete button.dataset.copy;
			status.textContent = '';
		}, 1600)
	);
}

let readerDialogOpens = 0;

function showMarkdown(control, returnFocus, markdown, copyFailed) {
	const dialog = document.createElement('dialog');
	dialog.className = 'docspress-dialog docspress-md';
	dialog.setAttribute(
		'aria-label',
		control.dataset.markdownLabel || 'Markdown'
	);
	dialog.innerHTML = `<header><strong class="docspress-meta"></strong><span class="docspress-md-result" role="status"></span><button type="button" class="docspress-iconbtn docspress-md-copy" disabled></button><button type="button" class="docspress-iconbtn docspress-md-close">${
		readerConfig().search.close
	}</button></header>
    <div class="docspress-md-skeleton" aria-busy="true" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
    <p class="docspress-md-status screen-reader-text" role="status"></p><pre hidden tabindex="0"></pre>`;
	const request = new AbortController();
	const skeleton = dialog.querySelector('.docspress-md-skeleton');
	const status = dialog.querySelector('.docspress-md-status');
	const content = dialog.querySelector('pre');
	const result = dialog.querySelector('.docspress-md-result');
	const copy = dialog.querySelector('.docspress-md-copy');
	const close = dialog.querySelector('.docspress-md-close');
	dialog.querySelector('strong').textContent =
		control.dataset.markdownLabel || 'Markdown';
	copy.append(
		// A cached page of 3.0.0 has the copy icon alone.
		control.querySelector('.docspress-copy-icon, svg').cloneNode(true)
	);
	copy.setAttribute(
		'aria-label',
		control.dataset.markdownCopy || 'Copy as Markdown'
	);
	close.setAttribute('aria-label', control.dataset.markdownClose || 'Close');
	close.addEventListener('click', () => dialog.close());
	status.textContent = control.dataset.markdownLoading || 'Loading Markdown…';
	dismissOnBackdrop(dialog, () => dialog.close());
	dialog.addEventListener('close', () => {
		request.abort();
		dialog.remove();
		unlockPage('markdown');
		returnFocus.focus({ preventScroll: true });
	});
	document.body.appendChild(dialog);
	lockPage('markdown');
	dialog.showModal();
	readerDialogOpens += 1;

	(markdown || readMarkdown(control, request.signal)).then(
		(text) => {
			if (dialog.isConnected && dialog.open) {
				skeleton.remove();
				status.textContent = '';
				content.hidden = false;
				content.textContent = text;
				copy.disabled = false;
				copy.addEventListener('click', () =>
					copyText(Promise.resolve(text), copy).then(
						() => showResult(copy, result, true, control),
						() => showResult(copy, result, false, control)
					)
				);
				if (copyFailed) {
					// Screen readers miss a status that arrives together with its window.
					setTimeout(
						() => showResult(copy, result, false, control),
						150
					);
				}
			}
		},
		() => {
			if (dialog.isConnected && dialog.open) {
				skeleton.remove();
				status.classList.remove('screen-reader-text');
				status.textContent =
					control.dataset.markdownError ||
					'Could not load the Markdown version. Try again.';
			}
		}
	);
}

async function onCopy(button) {
	const control = button.closest('.docspress-copy');
	const mainButton = control.querySelector(':scope > .docspress-textbtn');
	const menu = button.closest('.docspress-copy-menu');
	const returnFocus = menu?.querySelector('summary') || mainButton;
	menu?.removeAttribute('open');

	if (button.dataset.docspressCopy === 'view') {
		showMarkdown(control, returnFocus);
		return;
	}

	if (control.getAttribute('aria-busy') === 'true') {
		return;
	}
	control.setAttribute('aria-busy', 'true');

	const dialogOpensAtCopy = readerDialogOpens;
	const markdown = readMarkdown(control);
	const copied = await copyText(markdown, control).then(
		() => true,
		() => false
	);
	control.removeAttribute('aria-busy');

	if (!control.isConnected) {
		return;
	}
	showResult(
		mainButton,
		// A cached page of 3.0.0 has no status.
		control.querySelector(':scope > [role="status"]') || {},
		copied,
		control
	);
	if (
		!copied &&
		dialogOpensAtCopy === readerDialogOpens &&
		!document.querySelector('.docspress-dialog[open]')
	) {
		showMarkdown(control, returnFocus, markdown, true);
	}
}

document.addEventListener('click', (event) => {
	const target = event.target instanceof Element ? event.target : null;
	if (!target || target.closest('.docspress-dialog')) {
		return;
	}

	const details = target.closest('.docspress-copy-menu');
	document.querySelectorAll('.docspress-copy-menu[open]').forEach((menu) => {
		if (menu !== details) {
			menu.open = false;
		}
	});

	const button = target.closest('[data-docspress-copy]');
	if (button && !button.closest('[data-wp-interactive="docspress/copy"]')) {
		onCopy(button);
	}
});

document.addEventListener('keydown', (event) => {
	if (
		event.key !== 'Escape' ||
		event.target.closest?.('.docspress-dialog[open]')
	) {
		return;
	}

	const menu = document.querySelector('.docspress-copy-menu[open]');
	if (menu) {
		menu.open = false;
		menu.querySelector('summary').focus();
	}
});

document.addEventListener('docspress_search_opened', () => {
	readerDialogOpens += 1;
});

store('docspress/copy', {
	actions: {
		copy: withSyncEvent(() => onCopy(getElement().ref)),
	},
});
