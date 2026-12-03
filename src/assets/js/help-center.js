/**
 * DocsPress help center: phone menu, product and copy menus, copy page, feedback,
 * table of contents, search dialog, heading anchors and AJAX page loading.
 */
const { trigger } = window.ivent;
const vars = window.docspress_vars || {};

const ROOT = '.docspress-help-center';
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
const post = (data) =>
  fetch(vars.ajaxurl, { method: 'POST', body: new URLSearchParams(data) })
    .then((response) => response.json())
    .catch(() => false);
const responseMessage = (resp) => (resp && resp.data ? resp.data : vars.error_message);

let menuOpener = null;

// Scroll the sidebar, not the page, so the open article shows.
function revealCurrent(side) {
  const link = side?.querySelector('[aria-current="page"]');
  if (!link || side.scrollHeight <= side.clientHeight) {
    return;
  }
  const top = link.getBoundingClientRect().top - side.getBoundingClientRect().top + side.scrollTop;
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
  const root = document.querySelector(`${ROOT}.is-menu-open`);
  if (!root) {
    return;
  }
  root.classList.remove('is-menu-open');
  document.body.classList.remove('docspress-menu-open');
  root.querySelectorAll('[aria-controls="docspress-side"]').forEach((btn) => {
    btn.setAttribute('aria-expanded', 'false');
  });
  root.querySelector('.docspress-main')?.removeAttribute('inert');
  root.querySelector('.docspress-toc')?.removeAttribute('inert');
  if (restoreFocus && menuOpener && menuOpener.isConnected) {
    menuOpener.focus();
  }
  menuOpener = null;
}

function openMenu(opener, focusSearch) {
  const root = opener.closest(ROOT);
  const side = root?.querySelector('.docspress-side');
  if (!side) {
    return;
  }
  menuOpener = opener;
  root.classList.add('is-menu-open');
  document.body.classList.add('docspress-menu-open');
  root.querySelectorAll('[aria-controls="docspress-side"]').forEach((btn) => {
    btn.setAttribute('aria-expanded', 'true');
  });
  root.querySelector('.docspress-main')?.setAttribute('inert', '');
  root.querySelector('.docspress-toc')?.setAttribute('inert', '');

  const search = side.querySelector('.docspress-search-field');
  if (focusSearch && search) {
    search.focus();
  } else {
    side.querySelector('.docspress-side-close')?.focus();
  }
  revealCurrent(side);
}

function trapFocus(e) {
  const side = document.querySelector(`${ROOT}.is-menu-open .docspress-side`);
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
  document
    .querySelectorAll('.docspress-switcher[open], .docspress-copy-menu[open]')
    .forEach((details) => {
      if (details !== except) {
        details.open = false;
      }
    });
}

function inlineMarkdown(node) {
  let out = '';
  node.childNodes.forEach((child) => {
    if (child.nodeType === Node.TEXT_NODE) {
      out += child.textContent.replace(/\s+/g, ' ');
      return;
    }
    if (child.nodeType !== Node.ELEMENT_NODE || child.classList.contains('anchorjs-link')) {
      return;
    }
    const text = inlineMarkdown(child);
    switch (child.tagName) {
      case 'STRONG':
      case 'B':
        out += text.trim() ? `**${text.trim()}**` : '';
        break;
      case 'EM':
      case 'I':
        out += text.trim() ? `*${text.trim()}*` : '';
        break;
      case 'CODE':
        out += `\`${child.textContent}\``;
        break;
      case 'A':
        out += child.href ? `[${text.trim()}](${child.href})` : text;
        break;
      case 'IMG':
        out += `![${child.alt || ''}](${child.src})`;
        break;
      case 'BR':
        out += '  \n';
        break;
      default:
        out += text;
    }
  });
  return out;
}

function blockMarkdown(node, depth = 0) {
  const blocks = [];
  node.childNodes.forEach((child) => {
    if (child.nodeType === Node.TEXT_NODE) {
      if (child.textContent.trim()) {
        blocks.push(child.textContent.trim());
      }
      return;
    }
    if (child.nodeType !== Node.ELEMENT_NODE) {
      return;
    }
    const tag = child.tagName;
    if (/^H[1-6]$/.test(tag)) {
      blocks.push(`${'#'.repeat(Number(tag[1]))} ${inlineMarkdown(child).trim()}`);
    } else if (tag === 'P') {
      const text = inlineMarkdown(child).trim();
      if (text) {
        blocks.push(text);
      }
    } else if (tag === 'PRE') {
      const code = child.querySelector('code') || child;
      const lang = (code.className.match(/language-(\S+)/) || [])[1] || '';
      blocks.push(`\`\`\`${lang}\n${code.textContent.replace(/\n$/, '')}\n\`\`\``);
    } else if (tag === 'UL' || tag === 'OL') {
      const pad = '  '.repeat(depth);
      const items = Array.from(child.children).map((li, i) => {
        const marker = tag === 'OL' ? `${i + 1}.` : '-';
        const own = Array.from(li.childNodes)
          .filter((n) => !(n.nodeType === Node.ELEMENT_NODE && /^(UL|OL)$/.test(n.tagName)))
          .map((n) =>
            n.nodeType === Node.TEXT_NODE ? n.textContent : inlineMarkdown({ childNodes: [n] })
          )
          .join('')
          .replace(/\s+/g, ' ')
          .trim();
        const nested = Array.from(li.children)
          .filter((n) => /^(UL|OL)$/.test(n.tagName))
          .map((list) => blockMarkdown({ childNodes: [list] }, depth + 1))
          .join('\n');
        return `${pad}${marker} ${own}${nested ? `\n${nested}` : ''}`;
      });
      blocks.push(items.join('\n'));
    } else if (tag === 'BLOCKQUOTE') {
      blocks.push(
        blockMarkdown(child)
          .split('\n')
          .map((line) => `> ${line}`)
          .join('\n')
      );
    } else if (tag === 'TABLE') {
      const rows = Array.from(child.querySelectorAll('tr')).map(
        (tr) =>
          `| ${Array.from(tr.children)
            .map((cell) => inlineMarkdown(cell).trim().replace(/\|/g, '\\|'))
            .join(' | ')} |`
      );
      if (rows.length) {
        const cols = child.querySelector('tr').children.length;
        rows.splice(1, 0, `|${' --- |'.repeat(cols)}`);
        blocks.push(rows.join('\n'));
      }
    } else if (tag === 'HR') {
      blocks.push('---');
    } else if (tag === 'IMG') {
      blocks.push(inlineMarkdown({ childNodes: [child] }));
    } else if (!/^(SCRIPT|STYLE|NOSCRIPT|BUTTON|FORM|svg)$/i.test(tag)) {
      const inner = blockMarkdown(child, depth);
      if (inner) {
        blocks.push(inner);
      }
    }
  });
  return blocks.join('\n\n');
}

function pageMarkdown(button) {
  const article = button.closest(ROOT)?.querySelector('.docspress-article') || document;
  // Outside the help center, skip post blocks inside query loops such as related posts.
  const find = (ours, block) =>
    article.querySelector(ours) ||
    Array.from(article.querySelectorAll(block)).find((el) => !el.closest('.wp-block-query'));
  const title =
    find('.docspress-title', '.wp-block-post-title')?.textContent.trim() || document.title;
  const lead = find('.docspress-lead', '.wp-block-post-excerpt')?.textContent.trim();
  const content = find('.docspress-content', '.wp-block-post-content');
  return `# ${title}\n\n${lead ? `${lead}\n\n` : ''}${content ? blockMarkdown(content) : ''}\n`;
}

function showMarkdown(text, returnFocus) {
  const dialog = document.createElement('dialog');
  dialog.className = 'docspress-md';
  dialog.setAttribute('aria-label', vars.markdown || 'Markdown');
  dialog.innerHTML =
    '<header><strong class="docspress-meta"></strong><button type="button" class="docspress-textbtn"></button></header><pre tabindex="0"></pre>';
  dialog.querySelector('strong').textContent = vars.markdown || 'Markdown';
  dialog.querySelector('button').textContent = vars.close || 'Close';
  dialog.querySelector('pre').textContent = text;
  dialog.querySelector('button').addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => {
    dialog.remove();
    returnFocus?.focus();
  });
  (document.querySelector(ROOT) || document.body).appendChild(dialog);
  dialog.showModal();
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

function onCopy(button) {
  const text = pageMarkdown(button);
  const mainButton = button
    .closest('.docspress-copy')
    ?.querySelector(':scope > .docspress-textbtn');
  closeDetails();

  if (button.dataset.docspressCopy === 'view' || !navigator.clipboard) {
    showMarkdown(text, mainButton);
    return;
  }

  navigator.clipboard.writeText(text).then(
    () => mainButton && flashLabel(mainButton, vars.copied || 'Copied'),
    () => showMarkdown(text, mainButton)
  );
}

let pendingFeedback = false;

function onVote(button) {
  const section = button.closest('.docspress-feedback');
  const status = section.querySelector('.docspress-feedback-status');
  const form = section.querySelector('.docspress-feedback-form');
  const { type } = button.dataset;

  if (pendingFeedback) {
    return;
  }
  pendingFeedback = true;
  section.querySelectorAll('[data-type]').forEach((b) => {
    b.disabled = true;
  });

  post({
    post_id: section.dataset.id,
    type,
    action: 'docspress_ajax_feedback',
    _wpnonce: vars.nonce,
  }).then((resp) => {
    pendingFeedback = false;
    status.textContent = responseMessage(resp);

    if (!resp || !resp.success) {
      section.querySelectorAll('[data-type]').forEach((b) => {
        b.disabled = false;
      });
      return;
    }

    button.setAttribute('aria-pressed', 'true');

    if (form) {
      const label = form.querySelector('.docspress-field > span[data-positive]');
      if (label) {
        label.textContent = label.dataset[type === 'positive' ? 'positive' : 'negative'];
      }
      form.querySelector('textarea').required = type !== 'positive';
      form.dataset.type = type;
      form.hidden = false;
      form.querySelector('textarea').focus();
    }
  });
}

function onSuggestion(form) {
  const section = form.closest('.docspress-feedback');
  const status = section.querySelector('.docspress-feedback-status');
  const data = new FormData(form);
  const name = (data.get('name') || '').trim();
  const email = (data.get('email') || '').trim();
  const button = form.querySelector('[type="submit"]');

  if (pendingFeedback) {
    return;
  }
  if (!(data.get('suggestion') || '').trim()) {
    form.hidden = true;
    return;
  }
  pendingFeedback = true;
  button.disabled = true;

  post({
    post_id: section.dataset.id,
    name,
    email,
    suggestion: data.get('suggestion'),
    feedback_type: form.dataset.type || 'negative',
    docspress_website: data.get('docspress_website') || '',
    action: 'docspress_ajax_feedback_suggestion',
    _wpnonce: vars.nonce,
  }).then((resp) => {
    pendingFeedback = false;
    button.disabled = false;
    status.textContent = responseMessage(resp);
    if (resp && resp.success) {
      form.remove();
    }
  });
}

let tocObserver = null;

function initToc() {
  tocObserver?.disconnect();
  const links = Array.from(document.querySelectorAll('.docspress-toc a[href^="#"]'));
  if (!links.length || !('IntersectionObserver' in window)) {
    return;
  }
  const headings = links
    .map((link) => document.getElementById(decodeHash(link.hash)))
    .filter(Boolean);
  const visible = new Set();

  tocObserver = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          visible.add(entry.target);
        } else {
          visible.delete(entry.target);
        }
      });
      const active =
        headings.find((h) => visible.has(h)) ||
        headings.filter((h) => h.getBoundingClientRect().top < 0).pop();
      links.forEach((link) => {
        if (active && decodeHash(link.hash) === active.id) {
          link.setAttribute('aria-current', 'true');
        } else {
          link.removeAttribute('aria-current');
        }
      });
    },
    { rootMargin: '0px 0px -60% 0px' }
  );
  headings.forEach((h) => tocObserver.observe(h));
}

function initAnchors() {
  if (!window.AnchorJS) {
    return;
  }
  const anchors = new window.AnchorJS();
  anchors.options = { placement: 'right', visible: 'hover', icon: '#' };
  anchors.add('.docspress-content h2, .docspress-content h3, .docspress-content h4');
}

function initDocSearch() {
  if (typeof window.docsearch === 'undefined') {
    return;
  }
  document.querySelectorAll('.docspress-docsearch').forEach((element) => {
    const appId = element.getAttribute('data-docsearch-app-id');
    const apiKey = element.getAttribute('data-docsearch-api-key');
    const indexName = element.getAttribute('data-docsearch-index-name');
    if (appId && apiKey && indexName && !element.childElementCount) {
      window.docsearch({ appId, apiKey, indexName, container: element, debug: false });
    }
  });
}

const cache = new Map();
let navigation = null;
let currentPath = window.location.pathname + window.location.search;

function loadStyles(html, base) {
  const selector = 'link[rel="stylesheet"][href], style[id]';
  const page = new DOMParser().parseFromString(html, 'text/html');
  const pending = [];
  const existing = Array.from(document.querySelectorAll(selector));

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
  await loadStyles(entry.html, entry.url);
  if (navigation !== token) {
    return;
  }

  const root = document.querySelector(ROOT);
  if (!root) {
    window.location = href;
    return;
  }
  closeMenu(false);
  const holder = document.createElement('div');
  holder.innerHTML = entry.root;
  const next = holder.firstElementChild;
  root.replaceWith(next);
  document.title = entry.title;
  if (entry.editHref) {
    document.querySelector('#wp-admin-bar-edit .ab-item')?.setAttribute('href', entry.editHref);
  }
  if (push) {
    window.history.pushState(null, entry.title, href);
  }
  currentPath = window.location.pathname + window.location.search;

  const target = window.location.hash && document.getElementById(decodeHash(window.location.hash));
  if (target) {
    target.scrollIntoView();
  } else if (next.getBoundingClientRect().top < 0) {
    next.scrollIntoView();
  }
  const title = next.querySelector('.docspress-title');
  if (title) {
    title.setAttribute('tabindex', '-1');
    title.focus({ preventScroll: true });
  }
  revealCurrent(next.querySelector('.docspress-side'));
  initAnchors();
  initToc();
  initDocSearch();
  trigger(document, 'docspress_ajax_loaded', {
    data: { href, title: entry.title, doc: entry.root, html: entry.html },
  });
}

function load(href) {
  const root = document.querySelector(ROOT);
  const cached = cache.get(href);
  if (cached) {
    render(href, cached, true);
    return;
  }

  const token = Symbol(href);
  navigation = token;
  root?.setAttribute('aria-busy', 'true');

  fetch(href, { credentials: 'same-origin' })
    .then((response) =>
      response.ok ? response.text().then((html) => ({ html, url: response.url })) : null
    )
    .then((result) => {
      if (navigation !== token) {
        return;
      }
      const page = result && new DOMParser().parseFromString(result.html, 'text/html');
      const next = page && page.querySelector(`${ROOT}[data-docspress-ajax]`);
      if (!next) {
        window.location = href;
        return;
      }
      const entry = {
        html: result.html,
        url: result.url,
        root: next.outerHTML,
        title: page.querySelector('title')?.textContent || document.title,
        editHref: page.querySelector('#wp-admin-bar-edit .ab-item')?.getAttribute('href'),
      };
      cache.set(href, entry);
      render(href, entry, true);
    })
    .catch(() => {
      if (navigation === token) {
        window.location = href;
      }
    });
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
  cache.set(window.location.href, {
    html: document.documentElement.outerHTML,
    url: window.location.href,
    root: root.outerHTML,
    title: document.title,
    editHref: document.querySelector('#wp-admin-bar-edit .ab-item')?.getAttribute('href'),
  });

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
  opener: null,
  product: 0,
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
  const root = make('div', 'docspress-search-dialog');
  root.hidden = true;
  root.innerHTML = `<div class="docspress-search-overlay" data-docspress-search-close></div>
    <div class="docspress-search-box" role="dialog" aria-modal="true">
      <div class="docspress-search-input">${
        searchVars.icon || ''
      }<input type="search" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="docspress-search-list" autocomplete="off" spellcheck="false" maxlength="200"><button type="button" class="docspress-search-close" data-docspress-search-close>${
    searchVars.close || ''
  }</button></div>
      <div class="docspress-search-body"><div id="docspress-search-list" role="listbox"></div><div class="docspress-search-status" role="status"></div></div>
      <div class="docspress-search-foot" aria-hidden="true"><span><kbd>↑</kbd><kbd>↓</kbd> </span><span><kbd>↵</kbd> </span><span><kbd>Esc</kbd> </span></div>
    </div>`;
  const hints = [searchVars.move, searchVars.open, searchVars.esc];
  root
    .querySelectorAll('.docspress-search-foot > span')
    .forEach((span, i) => span.append(hints[i]));
  root.querySelector('[role="dialog"]').setAttribute('aria-label', searchVars.label);
  search.input = root.querySelector('input');
  search.input.setAttribute('aria-label', searchVars.label);
  search.input.placeholder = searchVars.label;
  root.querySelector('.docspress-search-close').setAttribute('aria-label', searchVars.dismiss);
  search.list = root.querySelector('[role="listbox"]');
  search.list.setAttribute('aria-label', searchVars.results);
  search.status = root.querySelector('.docspress-search-status');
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
  return !!search.el && !search.el.hidden;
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
  search.el.removeAttribute('aria-busy');
  search.el.hidden = true;
  document.body.classList.remove('docspress-search-open');
  if (restoreFocus && search.opener && search.opener.isConnected) {
    search.opener.focus();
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

function drawResults(data, query) {
  const terms = query.toLowerCase().split(/\s+/).filter(Boolean);
  const groups = (data && data.groups) || [];
  search.list.textContent = '';
  search.status.textContent = '';
  search.options = [];

  groups.forEach((group, g) => {
    const box = make('div', 'docspress-search-group');
    const label = make(
      'div',
      'docspress-search-group-label',
      group.current ? format(searchVars.in, group.product.title) : group.product.title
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

  search.fallback = '';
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
  } else if (!groups.length && query) {
    search.status.appendChild(make('p', 'docspress-search-none', format(searchVars.none, query)));
    const browse = data.browse || { title: '', items: [] };
    if (browse.items.length) {
      search.status.appendChild(
        make('p', '', browse.title ? format(searchVars.browse, browse.title) : searchVars.anywhere)
      );
      const list = make('ul');
      browse.items.forEach((item) => {
        const link = make('a', '', item.title);
        link.href = item.url;
        list.appendChild(make('li')).appendChild(link);
      });
      search.status.appendChild(list);
    }
  }
  search.el.classList.toggle('is-empty', !search.options.length && !search.status.firstChild);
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
  search.el.removeAttribute('aria-busy');
  if (!query) {
    drawResults({ groups: [] }, '');
    return;
  }

  const url = new URL(vars.search_url);
  url.searchParams.set('s', query);
  url.searchParams.set('format', 'json');
  if (search.product) {
    url.searchParams.set('product', search.product);
  }
  const controller = new AbortController();
  search.request = controller;
  search.el.setAttribute('aria-busy', 'true');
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
      search.el.removeAttribute('aria-busy');
      drawResults(data && Array.isArray(data.groups) ? data : null, query);
    });
}

function openSearch(opener) {
  if (!search.el) {
    buildSearch();
  }
  const source = opener || document.querySelector('[data-docspress-search]');
  if (document.querySelector(`${ROOT}.is-menu-open`)) {
    closeMenu();
    search.opener = document.activeElement;
  } else {
    search.opener = opener || document.activeElement;
  }
  search.product = parseInt(source?.getAttribute('data-docspress-search'), 10) || 0;
  search.el.hidden = false;
  document.body.classList.add('docspress-search-open');
  const query = source?.getAttribute('data-query') || '';
  if (query && !search.input.value) {
    search.input.value = query;
  }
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
    const items = focusables(search.el.querySelector('[role="dialog"]')).filter(
      (node) => !node.matches('[role="option"]')
    );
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
      if (search.fallback) {
        search.fallback = '';
        search.status.textContent = '';
      }
      search.request?.abort();
      search.request = null;
      search.enter = false;
      clearTimeout(search.timer);
      search.timer = setTimeout(runSearch, 150);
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

  const searchOpener = searchVars.mode === 'dialog' && target.closest('[data-docspress-search]');
  if (searchOpener) {
    openSearch(searchOpener);
    return;
  }

  const opener = target.closest('.docspress-menubtn, .docspress-bar-search');
  if (opener) {
    if (opener.closest(ROOT)?.classList.contains('is-menu-open')) {
      closeMenu();
    } else {
      openMenu(opener, opener.classList.contains('docspress-bar-search'));
    }
    return;
  }
  if (target.closest('.docspress-side-close')) {
    closeMenu();
    return;
  }

  const openRoot = document.querySelector(`${ROOT}.is-menu-open`);
  if (openRoot && !target.closest('.docspress-side')) {
    closeMenu();
  }

  const summary = target.closest('.docspress-switcher > summary, .docspress-copy-menu > summary');
  closeDetails(summary ? summary.parentElement : target.closest('details'));

  const copy = target.closest('[data-docspress-copy]');
  if (copy) {
    onCopy(copy);
    return;
  }

  const vote = target.closest('.docspress-feedback button[data-type]');
  if (vote) {
    onVote(vote);
    return;
  }

  if (target.closest('[data-docspress-feedback-cancel]')) {
    const form = target.closest('.docspress-feedback-form');
    form.hidden = true;
    form.closest('.docspress-feedback')?.querySelector('[aria-pressed="true"]')?.focus();
    return;
  }

  const otpLink = target.closest('.docspress-otp a');
  if (otpLink) {
    otpLink.closest('details').open = false;
  }

  const link = target.closest(NAV_LINKS);
  if (link) {
    onNavClick(e, link);
  }
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    const open = document.querySelector('.docspress-switcher[open], .docspress-copy-menu[open]');
    if (open) {
      open.open = false;
      open.querySelector('summary').focus();
      return;
    }
    if (document.querySelector(`${ROOT}.is-menu-open`)) {
      closeMenu();
    }
    return;
  }
  trapFocus(e);
});

document.addEventListener('submit', (e) => {
  const form = e.target;
  if (form.classList?.contains('docspress-feedback-form')) {
    e.preventDefault();
    onSuggestion(form);
  }
});

function init() {
  initAnchors();
  initToc();
  initDocSearch();
  initAjax();
  revealCurrent(document.querySelector('.docspress-side'));
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
