const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');
const vm = require('node:vm');

const dialogSource = fs
	.readFileSync(
		path.join(__dirname, '../../gutenberg/blocks/copy-page/view-dialog.js'),
		'utf8'
	)
	.replace('export function ', 'function ');
const readerSource = fs.readFileSync(
	path.join(__dirname, '../../gutenberg/blocks/help-center/view-reader.js'),
	'utf8'
);
const searchSource = readerSource.slice(
	readerSource.indexOf('const ROOT'),
	readerSource.lastIndexOf('return {')
);
const markdownSource = fs
	.readFileSync(
		path.join(__dirname, '../../gutenberg/blocks/copy-page/view.js'),
		'utf8'
	)
	.replace(/^import [^;]*;\n/gm, '');
const flush = () => new Promise((resolve) => setImmediate(resolve));

// Compiling takes most of the time of the thousands of worlds below, so each source is compiled once.
const scripts = new Map();
function runInContext(source, context) {
	if (!scripts.has(source)) scripts.set(source, new vm.Script(source));
	return scripts.get(source).runInContext(context);
}

function runReader(document, vars, clock = {}, source = searchSource) {
	const requests = [];
	const reader = vm.createContext({
		document,
		window: {
			ivent: {},
			location: { pathname: '/', search: '' },
			docspress_vars: vars,
			addEventListener() {},
		},
		navigator: {},
		AbortController,
		Event,
		vars,
		state: {},
		emit() {},
		moduleBase: null,
		store: (_, definition) => definition,
		withSyncEvent: (fn) => fn,
		getElement: () => ({}),
		readerConfig: () => ({ search: { close: '' } }),
		navigate: null,
		scrollToStart() {},
		lockPage() {},
		unlockPage() {},
		closeDocSearch() {},
		initDocSearch() {},
		drawDocSearchButtons() {},
		isSitePage: () => true,
		URL,
		fetch: (url, { signal }) =>
			new Promise((resolve) =>
				requests.push({ url: String(url), signal, resolve })
			),
		clearTimeout: clock.clear,
		setTimeout: clock.set,
	});
	runInContext(dialogSource + source, reader);
	return { reader, requests };
}

function searchWorld() {
	const listeners = new Map();
	const timers = new Map();
	let nextTimer = 0;
	let query = '';
	let expectedOpen = true;
	let expectedStatus = '';
	let expectedProgress = false;
	const input = {
		value: '',
		focus() {},
		select() {},
		setAttribute() {},
		removeAttribute() {},
	};
	const status = {
		textContent: '',
		appendChild(node) {
			this.textContent += node.textContent;
		},
	};
	const el = {
		open: true,
		showModal() {
			this.open = true;
		},
		close() {
			this.open = false;
		},
	};
	const progress = { hidden: true };
	const fixture = {
		el,
		input,
		status,
		progress,
		list: {},
		body: {},
		foot: {},
	};
	const document = {
		readyState: 'loading',
		documentElement: { classList: { add() {} } },
		body: { classList: { add() {}, remove() {} } },
		addEventListener(name, fn) {
			listeners.set(name, [...(listeners.get(name) || []), fn]);
		},
		dispatchEvent(event) {
			for (const fn of listeners.get(event.type) || []) fn(event);
		},
		querySelector() {
			return null;
		},
		createElement() {
			return {};
		},
	};
	const { reader, requests } = runReader(
		document,
		{
			search_url: 'https://example.test/search',
			search: { mode: 'dialog', none: 'No matches for %s' },
		},
		{
			set(fn) {
				timers.set(++nextTimer, fn);
				return nextTimer;
			},
			clear(id) {
				timers.delete(id);
			},
		}
	);
	reader.fixture = fixture;
	runInContext('Object.assign(search, fixture)', reader);

	function type(value) {
		if (!expectedOpen) return;
		input.value = query = value;
		expectedProgress = Boolean(value);
		expectedStatus = '';
		listeners.get('input')[0]({ target: input });
	}

	return {
		events: {
			'type alpha': () => type('alpha'),
			'type beta': () => type('beta'),
			'clear input': () => type(''),
			'debounce expires': () => {
				for (const [id, fn] of [...timers]) {
					timers.delete(id);
					fn();
				}
			},
			'oldest response arrives': async () => {
				const request = requests.shift();
				if (!request) return;
				if (expectedOpen && !request.signal.aborted) {
					expectedStatus =
						'No matches for ' +
						new URL(request.url).searchParams.get('s');
					expectedProgress = false;
				}
				request.resolve({
					ok: true,
					json: async () => ({ groups: [] }),
				});
				await flush();
			},
			Escape: () => {
				expectedOpen = expectedProgress = false;
				listeners.get('keydown')[0]({
					target: input,
					key: 'Escape',
					preventDefault() {},
					stopImmediatePropagation() {},
				});
			},
			'reopen dialog': () => {
				if (expectedOpen) return;
				expectedOpen = true;
				expectedStatus = '';
				runInContext('openSearch()', reader);
			},
		},
		check(label) {
			assert.equal(el.open, expectedOpen, label);
			assert.equal(progress.hidden, !expectedProgress, label);
			assert.equal(status.textContent, expectedStatus, label);
			assert.equal(fixture.foot.hidden === false, false, label);
			if (expectedStatus && expectedOpen)
				assert.equal(expectedStatus, `No matches for ${query}`, label);
		},
	};
}

function markdownWorld(withClipboard = false) {
	const dialogs = [];
	const listeners = new Map();
	const timers = new Map();
	let nextTimer = 0;
	const opener = {
		dataset: {},
		focus() {
			focused = true;
		},
	};
	const pageStatus = { textContent: '' };
	const attributes = new Map();
	const control = {
		dataset: {
			markdownUrl: '/article.md',
			copied: 'Copied',
			copyFailed: 'Copy failed',
		},
		isConnected: true,
		closest: () => null,
		querySelector(selector) {
			if (selector === ':scope > [role="status"]') return pageStatus;
			return selector === '.docspress-copy-icon, svg'
				? { cloneNode: () => ({}) }
				: opener;
		},
		getAttribute(name) {
			return attributes.get(name);
		},
		setAttribute(name, value) {
			attributes.set(name, value);
		},
		removeAttribute(name) {
			attributes.delete(name);
		},
	};
	const surroundingDetails = {
		open: true,
		querySelector() {
			return opener;
		},
		removeAttribute(name) {
			if (name === 'open') this.open = false;
		},
	};
	const button = {
		dataset: { docspressCopy: 'copy' },
		closest(selector) {
			if (selector === '.docspress-copy') return control;
			return selector === 'details' ? surroundingDetails : null;
		},
	};
	let focused = false;
	let expected = '';
	let expectedPageResult;
	let expectedDialogResult;
	let pendingCopy;
	let copySuperseded = false;

	class Dialog extends EventTarget {
		constructor() {
			super();
			this.copy = Object.assign(new EventTarget(), {
				dataset: {},
				disabled: true,
				append() {},
				setAttribute() {},
				closest: () => this,
			});
			this.result = { textContent: '' };
			this.closeButton = Object.assign(new EventTarget(), {
				setAttribute() {},
			});
			this.skeleton = {
				remove() {
					this.removed = true;
				},
			};
			this.status = { classList: { remove() {} } };
			this.pre = { hidden: true };
		}
		querySelector(selector) {
			return {
				'.docspress-md-skeleton': this.skeleton,
				'.docspress-md-status': this.status,
				'.docspress-md-result': this.result,
				'.docspress-md-copy': this.copy,
				'.docspress-md-close': this.closeButton,
				pre: this.pre,
				strong: {},
			}[selector];
		}
		setAttribute() {}
		append() {}
		showModal() {
			this.open = true;
			focused = false;
		}
		remove() {
			this.isConnected = false;
		}
		close() {
			this.open = false;
			this.dispatchEvent(new Event('close'));
		}
	}
	const document = {
		readyState: 'loading',
		addEventListener(name, fn) {
			listeners.set(name, [...(listeners.get(name) || []), fn]);
		},
		dispatchEvent(event) {
			for (const fn of listeners.get(event.type) || []) fn(event);
		},
		querySelector(selector) {
			return selector === '.docspress-dialog[open]'
				? dialogs.find((dialog) => dialog.open)
				: null;
		},
		querySelectorAll() {
			return [];
		},
		createElement(tag) {
			return tag === 'dialog'
				? new Dialog()
				: {
						style: {},
						setAttribute() {},
						focus() {},
						select() {},
						remove() {},
					};
		},
		getSelection: () => ({ rangeCount: 0 }),
		body: {
			append() {},
			appendChild(dialog) {
				dialog.isConnected = true;
				dialogs.push(dialog);
			},
		},
	};
	const { reader, requests } = runReader(
		document,
		{},
		{
			set(fn, delay) {
				if (delay < 1000) {
					fn();
					return undefined;
				}
				timers.set(++nextTimer, fn);
				return nextTimer;
			},
			clear(id) {
				timers.delete(id);
			},
		},
		markdownSource
	);
	Object.assign(reader, { control, opener, button });
	reader.navigator.clipboard = {
		writeText: () =>
			new Promise((resolve, reject) => {
				pendingCopy = { ...pendingCopy, resolve, reject };
			}),
	};

	async function settleCopy(copied) {
		if (!pendingCopy) return;
		const { resolve, reject, dialog } = pendingCopy;
		pendingCopy = undefined;
		const result = copied ? 'copied' : 'failed';
		if (!dialog) {
			expectedPageResult = result;
			if (!copied && !copySuperseded) {
				expected = 'ready';
				expectedDialogResult = result;
			}
		} else if (dialog.open) {
			expectedDialogResult = result;
		}
		if (copied) resolve();
		else reject(new Error('Clipboard permission denied'));
		await flush();
	}

	async function respond(ok) {
		const request = requests.shift();
		if (!request) return;
		if (!request.signal.aborted) expected = ok ? 'ready' : 'error';
		request.resolve({
			ok,
			headers: new Headers({ 'Content-Type': 'text/markdown' }),
			text: async () => '# Article',
		});
		await flush();
	}

	return {
		events: {
			...(withClipboard
				? {
						'copy page': async () => {
							if (expected || pendingCopy) return;
							copySuperseded = false;
							pendingCopy = {};
							runInContext('onCopy(button)', reader);
							requests.pop().resolve({
								ok: true,
								headers: new Headers({
									'Content-Type': 'text/markdown',
								}),
								text: async () => '# Article',
							});
							await flush();
						},
						'search dialog opens': () => {
							copySuperseded = true;
							document.dispatchEvent(
								new Event('docspress_search_opened')
							);
						},
						'copy in Markdown': async () => {
							if (expected !== 'ready' || pendingCopy) return;
							const dialog = dialogs.at(-1);
							pendingCopy = { dialog };
							dialog.copy.dispatchEvent(new Event('click'));
							await flush();
						},
						'clipboard accepts': () => settleCopy(true),
						'clipboard rejects': () => settleCopy(false),
						'results expire': () => {
							expectedPageResult = undefined;
							expectedDialogResult = undefined;
							for (const [id, fn] of [...timers]) {
								timers.delete(id);
								fn();
							}
						},
					}
				: {}),
			'open Markdown': () => {
				if (expected) return;
				copySuperseded = true;
				expected = 'loading';
				expectedDialogResult = undefined;
				runInContext('showMarkdown(control, opener)', reader);
			},
			'dismiss Markdown': () => {
				if (!expected) return;
				expected = '';
				dialogs.at(-1).close();
			},
			'Markdown arrives': () => respond(true),
			'Markdown fails': () => respond(false),
		},
		check(label) {
			const open = dialogs.filter(
				(dialog) => dialog.open && dialog.isConnected
			);
			assert.equal(
				surroundingDetails.open,
				true,
				'Copy preserves an enclosing Details block.'
			);
			const messages = { copied: 'Copied', failed: 'Copy failed' };
			assert.equal(opener.dataset.copy, expectedPageResult, label);
			assert.equal(
				pageStatus.textContent,
				messages[expectedPageResult] || '',
				label
			);
			assert.equal(open.length, expected ? 1 : 0, label);
			if (!expected) {
				if (dialogs.length) assert.equal(focused, true, label);
				return;
			}
			const [dialog] = open;
			assert.equal(
				Boolean(dialog.skeleton.removed),
				expected !== 'loading',
				label
			);
			assert.equal(dialog.pre.hidden, expected !== 'ready', label);
			assert.equal(dialog.copy.disabled, expected !== 'ready', label);
			assert.equal(dialog.copy.dataset.copy, expectedDialogResult, label);
			assert.equal(
				dialog.result.textContent,
				messages[expectedDialogResult] || '',
				label
			);
			if (expected === 'ready')
				assert.equal(dialog.pre.textContent, '# Article', label);
			if (expected === 'error')
				assert.match(
					dialog.status.textContent,
					/Could not load/,
					label
				);
		},
	};
}

async function explore(make, depth) {
	const events = Object.keys(make().events);
	let paths = [[]];
	let visits = 0;
	for (let step = 0; step <= depth; step++) {
		for (const sequence of paths) {
			const world = make();
			for (const event of sequence) await world.events[event]();
			world.check(sequence.join(' → '));
			visits++;
		}
		paths = paths.flatMap((sequence) =>
			events.map((event) => [...sequence, event])
		);
	}
	return visits;
}

test('search never renders a superseded response or leaves a spinner after close', async (t) => {
	t.diagnostic(`${await explore(searchWorld, 4)} state visits to depth 4`);
});

test('Markdown loads immediately, and old responses cannot update a reopened dialog', async (t) => {
	t.diagnostic(`${await explore(markdownWorld, 5)} state visits to depth 5`);
});

test('each copy shows and announces its own result, and a failure opens Markdown unless another dialog did', async (t) => {
	t.diagnostic(
		`${await explore(() => markdownWorld(true), 4)} state visits to depth 4`
	);
});

test('native navigation commits the latest page, reopens cached pages and stops on page hide', async () => {
	const region = 'docspress/reader';
	const root = {
		hasAttribute: (name) => name === 'data-wp-router-region',
		getAttribute: () => region,
		querySelector: () => null,
		setAttribute() {},
		removeAttribute() {},
	};
	const document = {
		readyState: 'loading',
		body: { classList: { remove() {} } },
		documentElement: { outerHTML: 'Starting page' },
		addEventListener() {},
		querySelector(selector) {
			return [
				'.docspress-help-center',
				'.docspress-help-center[data-docspress-ajax]',
			].includes(selector)
				? root
				: null;
		},
	};
	const { reader } = runReader(document, {}, { set: () => 1, clear() {} });
	const browserHandlers = new Map();
	reader.window.location.href = 'https://example.test/docs';
	reader.window.addEventListener = (name, handler) =>
		browserHandlers.set(name, handler);
	const fetched = [];
	const prepared = [];
	const shown = [];
	reader.fetch = (href) =>
		new Promise((resolve) => fetched.push({ href, resolve }));
	reader.DOMParser = class {
		parseFromString(html) {
			return {
				querySelector(selector) {
					if (
						selector ===
						'.docspress-help-center[data-docspress-ajax]'
					) {
						return { outerHTML: html, getAttribute: () => region };
					}
					return selector === 'title' ? { textContent: html } : null;
				},
			};
		}
	};
	reader.navigate = (_, html, _deadline, ready) =>
		new Promise((resolve) => {
			prepared.push(() => {
				if (ready()) shown.push(html);
				resolve();
			});
		});

	runInContext('initAjax()', reader);
	runInContext('load("/first")', reader);
	fetched.shift().resolve({
		ok: true,
		headers: new Headers(),
		url: '/first',
		text: async () => 'First article',
	});
	await flush();
	runInContext('load("/second")', reader);
	prepared.shift()();
	fetched.shift().resolve({
		ok: true,
		headers: new Headers(),
		url: '/second',
		text: async () => 'Second article',
	});
	await flush();
	prepared.shift()();
	assert.deepEqual(shown, ['Second article']);

	runInContext('load("/first")', reader);
	assert.deepEqual(fetched, []);
	prepared.shift()();
	assert.deepEqual(shown, ['Second article', 'First article']);

	runInContext('load("/leaving")', reader);
	browserHandlers.get('pagehide')();
	fetched.shift().resolve({
		ok: true,
		headers: new Headers(),
		url: '/leaving',
		text: async () => 'Abandoned article',
	});
	await flush();
	assert.deepEqual(prepared, []);
});

test('the latest article remains visible when an earlier router commit is delayed', async () => {
	const source = fs
		.readFileSync(
			path.join(__dirname, '../../gutenberg/blocks/help-center/view.js'),
			'utf8'
		)
		.replace(/^import [^;]*;\n/gm, '')
		.replace(
			"import('@wordpress/interactivity-router')",
			'Promise.resolve(routerModule)'
		)
		.replace(
			'import.meta.url',
			"'https://example.test/blocks/help-center/view.js'"
		);
	const routerModule = {
		state: { url: 'https://example.test/docs' },
		actions: {
			prefetch: async () => {},
			async navigate(href) {
				if (href.endsWith('/first')) await firstCommit;
				routerModule.state.url = href;
			},
		},
	};
	let finishFirst;
	const firstCommit = new Promise((resolve) => {
		finishFirst = resolve;
	});
	let navigate;
	vm.runInNewContext(source, {
		document: {
			createElement: () => ({ setAttribute() {} }),
			body: { append() {} },
		},
		window: { location: { href: routerModule.state.url } },
		routerModule,
		readerConfig: () => ({ router: true }),
		store: (_, definition) => definition,
		initializeReader(config) {
			navigate = config.navigate;
		},
		withSyncEvent: (fn) => fn,
		setTimeout,
		clearTimeout,
		URL,
	});

	const deadline = Date.now() + 2000;
	const first = navigate(
		'https://example.test/first',
		'',
		deadline,
		() => true
	);
	await flush();
	const second = navigate(
		'https://example.test/second',
		'',
		deadline,
		() => true
	);
	await flush();
	finishFirst();
	await Promise.all([first, second]);
	assert.equal(routerModule.state.url, 'https://example.test/second');
});
