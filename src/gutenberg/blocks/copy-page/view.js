import { getElement, store, withSyncEvent } from '@wordpress/interactivity';

// eslint-disable-next-line import/extensions -- Browser modules resolve the full relative filename.
import { dismissOnBackdrop } from './view-dialog.js';

function readMarkdown(control, signal) {
  return fetch(control.dataset.markdownUrl, { signal }).then((response) => {
    if (!response.ok || !response.headers.get('Content-Type')?.startsWith('text/markdown')) {
      throw new Error('Markdown unavailable');
    }
    return response.text();
  });
}

let readerDialogOpens = 0;

function showMarkdown(control, returnFocus, markdown) {
  const dialog = document.createElement('dialog');
  dialog.className = 'docspress-dialog docspress-md';
  dialog.setAttribute('aria-label', control.dataset.markdownLabel || 'Markdown');
  dialog.innerHTML = `<header><strong class="docspress-meta"></strong><button type="button" class="docspress-textbtn"></button></header>
    <div class="docspress-md-skeleton" aria-busy="true" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
    <p class="docspress-md-status screen-reader-text" role="status"></p><pre hidden tabindex="0"></pre>`;
  const request = new AbortController();
  const skeleton = dialog.querySelector('.docspress-md-skeleton');
  const status = dialog.querySelector('[role="status"]');
  const content = dialog.querySelector('pre');
  dialog.querySelector('strong').textContent = control.dataset.markdownLabel || 'Markdown';
  dialog.querySelector('button').textContent = control.dataset.markdownClose || 'Close';
  status.textContent = control.dataset.markdownLoading || 'Loading Markdown…';
  dialog.querySelector('button').addEventListener('click', () => dialog.close());
  dismissOnBackdrop(dialog, () => dialog.close());
  dialog.addEventListener('close', () => {
    request.abort();
    dialog.remove();
    returnFocus.focus({ preventScroll: true });
  });
  document.body.appendChild(dialog);
  dialog.showModal();
  readerDialogOpens += 1;

  (markdown || readMarkdown(control, request.signal)).then(
    (text) => {
      if (dialog.isConnected && dialog.open) {
        skeleton.remove();
        status.textContent = '';
        content.hidden = false;
        content.textContent = text;
      }
    },
    () => {
      if (dialog.isConnected && dialog.open) {
        skeleton.remove();
        status.classList.remove('screen-reader-text');
        status.textContent =
          control.dataset.markdownError || 'Could not load the Markdown version. Try again.';
      }
    }
  );
}

function flashLabel(button, label) {
  const span = button.querySelector('span');
  if (!span) {
    return;
  }
  if (!span.dataset.label) {
    span.dataset.label = span.textContent;
  }
  span.textContent = label;
  clearTimeout(button.labelTimer);
  button.labelTimer = setTimeout(() => {
    span.textContent = span.dataset.label;
  }, 2000);
}

async function onCopy(button) {
  const control = button.closest('.docspress-copy');
  const mainButton = control.querySelector(':scope > .docspress-textbtn');
  const menu = button.closest('.docspress-copy-menu');
  const returnFocus = menu?.querySelector('summary') || mainButton;
  menu?.removeAttribute('open');

  if (button.dataset.docspressCopy === 'view' || !navigator.clipboard) {
    showMarkdown(control, returnFocus);
    return;
  }

  if (control.getAttribute('aria-busy') === 'true') {
    return;
  }
  control.setAttribute('aria-busy', 'true');

  const dialogOpensAtCopy = readerDialogOpens;
  const markdown = readMarkdown(control);
  try {
    if (window.ClipboardItem && navigator.clipboard.write) {
      const content = markdown.then((text) => new Blob([text], { type: 'text/plain' }));
      await navigator.clipboard.write([new window.ClipboardItem({ 'text/plain': content })]);
    } else {
      await navigator.clipboard.writeText(await markdown);
    }
    flashLabel(mainButton, control.dataset.copied || 'Copied');
  } catch {
    if (
      dialogOpensAtCopy === readerDialogOpens &&
      control.isConnected &&
      !document.querySelector('.docspress-dialog[open]')
    ) {
      showMarkdown(control, returnFocus, markdown);
    }
  } finally {
    control.removeAttribute('aria-busy');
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
  if (event.key !== 'Escape' || event.target.closest?.('.docspress-dialog[open]')) {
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
