import { lockPageForDocSearch } from './page-lock';
import { restoreScroll, scrollToStart } from './page-scroll';

const { on, trigger } = window.ivent;

class DocsPress {
	constructor() {
		this.cache = {};
		this.assets = new Map();
		this.pendingStylesheets = new WeakMap();
		this.pendingAjax = false;
		this.xhrAjaxSearch = false;

		this.$preloader = document.createElement('div');
		this.$preloader.className = 'docspress-preloader';
		this.$preloader.innerHTML = '<span><span></span></span>';

		this.$singleAjax = document.querySelector('.docspress-single-ajax');

		this.initEarlier();

		on(document, 'ready', () => {
			this.init();
		});
	}

	stripHash(href) {
		return href.replace(/#.*/, '');
	}

	// Plain permalinks name the article in the query, and a shared article its documentation.
	articleOf(href) {
		const { pathname, searchParams } = new URL(href);
		return [pathname]
			.concat(
				['docs', 'p', 'docs_documentation'].map((name) =>
					searchParams.get(name)
				)
			)
			.join();
	}

	initEarlier() {
		this.initSidebarScroll();
	}

	init() {
		this.initSearch();
		this.initDocSearch();
		this.initAnchors();
		this.initFeedbacks();
		this.initAjax();
	}

	initSearch() {
		let timeout = false;

		on(document, 'input', '.docspress-search-form', (e) => {
			e.preventDefault();

			clearTimeout(timeout);
			timeout = setTimeout(() => {
				this.prepareSearchResults(e.delegateTarget);
			}, 500);
		});
	}

	prepareSearchResults($form) {
		const searchField = $form.querySelector('.docspress-search-field');
		const query = searchField?.value;
		const $resultEl = $form.parentElement.querySelector(
			':scope > .docspress-search-form-result'
		);

		// abort if any request is in process already
		if (this.xhrAjaxSearch) {
			this.xhrAjaxSearch.abort();
		}

		// if empty search field.
		if (!query) {
			if ($resultEl) {
				$resultEl.innerHTML = '';
			}
			$form.classList.remove('docspress-search-form-existence');
			return;
		}

		const { search_url: searchUrl, search_nonce: searchNonce } =
			window.docspress_vars;
		const url = new URL(searchUrl);
		const parent = new FormData($form).get('child_of');

		url.searchParams.set('s', query);
		if (parent) {
			url.searchParams.set('child_of', parent);
		}

		this.xhrAjaxSearch = new XMLHttpRequest();
		this.xhrAjaxSearch.open('GET', url);
		this.xhrAjaxSearch.responseType = 'json';
		if (searchNonce) {
			this.xhrAjaxSearch.setRequestHeader('X-WP-Nonce', searchNonce);
		}

		this.xhrAjaxSearch.onload = () => {
			if (!$form.isConnected || searchField.value !== query) {
				return;
			}

			if (this.xhrAjaxSearch.status === 200) {
				const { response } = this.xhrAjaxSearch;
				const parser = new DOMParser();
				const data = parser.parseFromString(
					typeof response === 'string' ? response : '',
					'text/html'
				);
				const result = data.querySelector('.docspress-search-list');

				if ($resultEl) {
					$resultEl.innerHTML = result?.outerHTML || '';
				}
				$form.classList.toggle(
					'docspress-search-form-existence',
					!!result
				);
			} else {
				console.log('Error:', this.xhrAjaxSearch.status);
			}
		};
		this.xhrAjaxSearch.onerror = () => {
			console.log('Request failed');
			this.xhrAjaxSearch = false;
		};

		this.xhrAjaxSearch.send();
	}

	initDocSearch() {
		if (typeof window.docsearch === 'undefined') {
			return;
		}

		const docsearchElements = document.querySelectorAll(
			'.docspress-docsearch'
		);
		if (!docsearchElements.length) {
			return;
		}
		lockPageForDocSearch();
		const instances = [];
		docsearchElements.forEach((element) => {
			const appId = element.getAttribute('data-docsearch-app-id');
			const apiKey = element.getAttribute('data-docsearch-api-key');
			const indexName = element.getAttribute('data-docsearch-index-name');

			if (appId && apiKey && indexName) {
				instances.push(
					window.docsearch({
						appId,
						apiKey,
						indexName,
						container: element,
					})
				);
			}
		});
		window.addEventListener('popstate', () => {
			for (const instance of instances) {
				if (instance.isOpen) {
					instance.close();
				}
			}
		});
	}

	initAnchors() {
		const anchors = window.AnchorJS ? new window.AnchorJS() : false;

		if (!anchors) {
			return;
		}

		anchors.options = {
			placement: 'right',
			visible: 'hover',
			icon: '#',
		};
		anchors.add(
			'.docspress-single-content .entry-content h2, .docspress-single-content .entry-content h3, .docspress-single-content .entry-content h4'
		);
	}

	initFeedbacks() {
		// feedback links click
		on(document, 'click', '.docspress-single-feedback a', (e) => {
			this.onFeedbackClick(e);
		});

		// feedback suggestion form send
		on(
			document,
			'submit',
			'.docspress-single-feedback + .docspress-single-feedback-suggestion',
			(e) => {
				this.onFeedbackSuggestionSend(e);
			}
		);
	}

	initSidebarScroll() {
		const sidebar = document.querySelector(
			'.docspress-single-sidebar-wrap'
		);

		// Skip if no sidebar available or it is not scrollable.
		if (!sidebar || sidebar.scrollHeight <= sidebar.clientHeight) {
			return;
		}

		const item = sidebar.querySelector('.current_page_item');

		if (!item) {
			return;
		}

		const link = item.querySelector(':scope > a');
		const linkTop = link.getBoundingClientRect().top;
		const sidebarTop = sidebar.getBoundingClientRect().top;
		const sidebarScrollTop = sidebar.scrollTop;

		const sidebarHeight = sidebar.clientHeight;
		const linkOffsetTop = linkTop + sidebarScrollTop - sidebarTop;
		const linkHeight = link.clientHeight;
		const a = linkOffsetTop - sidebarHeight + linkHeight;

		if (sidebar.scrollTop > linkOffsetTop || sidebar.scrollTop < a) {
			sidebar.scrollTop =
				linkOffsetTop - sidebarHeight / 2 + linkHeight / 2;
		}
	}

	initAjax() {
		if (!this.$singleAjax) {
			return;
		}

		this.$docSearch = this.$singleAjax.querySelector(
			'.docspress-docsearch'
		);

		// save current page data
		this.setCache(window.location.href, {
			href: window.location.href,
			editHref: document
				.querySelector('#wp-admin-bar-edit .ab-item')
				?.getAttribute('href'),
			title: document.title,
			doc: this.$singleAjax.innerHTML,
			html: document.documentElement.outerHTML,
		});

		// click on links
		on(
			this.$singleAjax,
			'click',
			'.docspress-nav-list a, .docspress-single-breadcrumbs a, .docspress-single-articles a, .docspress-single-adjacent-nav a, .docspress-search-form-result a',
			(e) => {
				this.onDocLinksClick(e);
			}
		);

		this.address = this.stripHash(window.location.href);

		// Back can show this page again as it was left.
		on(window, 'pagehide', () => {
			this.leaving = false;
			this.navigation = null;
			this.$singleAjax.classList.remove('docspress-single-ajax-loading');
			this.$singleAjax
				.querySelector(
					'.docspress-single-content > .docspress-preloader'
				)
				?.remove();
		});

		on(window, 'popstate', () => {
			const { href } = window.location;
			const address = this.stripHash(href);
			const cached = this.getCache(href);

			// A hash change fires popstate too, and another script may have changed the query of this article.
			if (
				address === this.address ||
				(!cached &&
					this.articleOf(address) === this.articleOf(this.address))
			) {
				return;
			}

			this.address = address;

			if (cached) {
				this.renderDoc(href, restoreScroll());
			} else {
				window.location.reload();
			}
		});
	}

	onFeedbackClick(e) {
		e.preventDefault();
		const $button = e.delegateTarget;

		// return if any request is in process already
		if (this.pendingAjax) {
			return;
		}

		this.pendingAjax = true;

		const $wrap = $button.closest('.docspress-single-feedback');
		const $suggestionForm = $button
			.closest('.docspress-single-content')
			.querySelector('.docspress-single-feedback-suggestion');

		$wrap.classList.add('docspress-single-feedback-loading');

		const feedbackType = $button.getAttribute('data-type');

		const data = {
			post_id: $button.getAttribute('data-id'),
			type: feedbackType,
			action: 'docspress_ajax_feedback',
			_wpnonce: window.docspress_vars.nonce,
		};

		$wrap.appendChild(this.$preloader.cloneNode(true));

		fetch(window.docspress_vars.ajaxurl, {
			method: 'POST',
			body: new URLSearchParams(data),
		})
			.then((response) => response.json())
			.catch(() => false)
			.then((resp) => {
				const shouldFocusSuggestion = $wrap.contains(
					document.activeElement
				);
				$wrap.innerHTML = `<div>${this.getResponseMessage(resp)}</div>`;

				if (resp && resp.success && $suggestionForm) {
					$suggestionForm.style.display = 'block';
					$suggestionForm.innerHTML += `<input type="hidden" name="feedback_type" value="${feedbackType}">`;
					if (shouldFocusSuggestion) {
						$suggestionForm.querySelector('textarea')?.focus();
					}
				}

				$wrap.classList.remove('docspress-single-feedback-loading');

				this.pendingAjax = false;
			});
	}

	// A stale nonce makes check_ajax_referer() answer -1, which has no message to show.
	getResponseMessage(resp) {
		return resp && resp.data
			? resp.data
			: window.docspress_vars.error_message;
	}

	onFeedbackSuggestionSend(e) {
		e.preventDefault();
		const form = e.delegateTarget;

		// return if any request is in process already
		if (this.pendingAjax) {
			return;
		}

		this.pendingAjax = true;

		const wrap = form.closest('.docspress-single-feedback-suggestion');
		const button = form.querySelector('button');

		wrap.classList.add('docspress-single-feedback-suggestion-loading');

		const formData = Array.from(new FormData(form)).reduce(
			(obj, [key, value]) => {
				obj[key] = value;
				return obj;
			},
			{}
		);

		const data = {
			post_id: formData.id,
			name: formData.name || '',
			email: formData.email || '',
			// Theme overrides of the form template send one field with a name or an email.
			from: formData.from || '',
			suggestion: formData.suggestion,
			feedback_type: formData.feedback_type,
			// Theme overrides of the form template may lack the honeypot field.
			docspress_website: formData.docspress_website || '',
			action: 'docspress_ajax_feedback_suggestion',
			_wpnonce: window.docspress_vars.nonce,
		};

		wrap.appendChild(this.$preloader.cloneNode(true));

		button.disabled = true;

		fetch(window.docspress_vars.ajaxurl, {
			method: 'POST',
			body: new URLSearchParams(data),
		})
			.then((response) => response.json())
			.catch(() => false)
			.then((resp) => {
				wrap.classList.remove(
					'docspress-single-feedback-suggestion-loading'
				);
				this.pendingAjax = false;

				if (resp && resp.success) {
					wrap.innerHTML = `<div>${this.getResponseMessage(resp)}</div>`;
					return;
				}

				// Keep what the reader wrote, so they can fix the field and send again.
				const preloader = wrap.querySelector('.docspress-preloader');
				if (preloader) {
					preloader.remove();
				}
				let error = form.querySelector(
					'.docspress-single-feedback-suggestion-error'
				);
				if (!error) {
					error = document.createElement('p');
					error.className =
						'docspress-single-feedback-suggestion-error';
					error.setAttribute('role', 'alert');
					button.before(error);
				}
				error.textContent = this.getResponseMessage(resp);
				button.disabled = false;
			});
	}

	// cache ajax pages
	setCache(key, data) {
		key = key || false;
		data = data || false;
		if (!key || !data || this.cache[key]) {
			return;
		}
		this.cache[key] = data;
	}

	getCache(key) {
		key = key || false;
		if (!key || !this.cache[key]) {
			return false;
		}
		return this.cache[key];
	}

	queryDocAssets(page) {
		return Array.from(
			page.querySelectorAll('link[rel="stylesheet"][href], style[id]')
		).filter((asset) => !asset.closest('.docspress-single-ajax'));
	}

	// Copies leave the parsed page free to be discarded.
	setDocAssets(html, page) {
		const assets = this.queryDocAssets(page).map((asset) =>
			document.importNode(asset, true)
		);
		this.assets.set(html, assets);
		return assets;
	}

	loadDocStyles(html, href) {
		const assets =
			this.assets.get(html) ||
			this.setDocAssets(
				html,
				new DOMParser().parseFromString(html, 'text/html')
			);
		const existingAssets = this.queryDocAssets(document);
		const pending = [];
		const updates = [];
		let nextAsset = null;

		assets
			.map((asset) => asset.cloneNode(true))
			.reverse()
			.forEach((asset) => {
				const isStylesheet = asset.tagName === 'LINK';
				if (isStylesheet) {
					asset.href = new URL(asset.getAttribute('href'), href).href;
				}

				const existing = existingAssets.find(
					(element) =>
						element.tagName === asset.tagName &&
						(isStylesheet
							? element.href === asset.href &&
								element.media === asset.media
							: element.id === asset.id)
				);

				if (existing) {
					if (
						!isStylesheet &&
						existing.textContent !== asset.textContent
					) {
						updates.push([existing, asset.textContent]);
					}

					const loading = this.pendingStylesheets.get(existing);
					if (loading) {
						pending.push(loading);
					}
					nextAsset = existing;
					return;
				}

				if (
					isStylesheet &&
					!asset.disabled &&
					(!asset.media || window.matchMedia(asset.media).matches)
				) {
					const loading = new Promise((resolve) => {
						asset.addEventListener('load', resolve, { once: true });
						asset.addEventListener('error', resolve, {
							once: true,
						});
					});
					this.pendingStylesheets.set(asset, loading);
					pending.push(loading);
				}

				if (nextAsset) {
					nextAsset.before(asset);
				} else {
					document.head.appendChild(asset);
				}
				existingAssets.push(asset);
				nextAsset = asset;
			});

		return { loading: Promise.all(pending), updates };
	}

	async renderDoc(href, restore) {
		const cached = this.getCache(href);
		if (!cached) {
			return;
		}

		const navigation = Symbol(href);
		this.navigation = navigation;
		const { loading, updates } = this.loadDocStyles(
			cached.html,
			cached.responseUrl || href
		);
		await loading;
		if (this.navigation !== navigation) {
			return;
		}

		updates.forEach(([style, content]) => {
			style.textContent = content;
		});

		// replace content.
		this.$singleAjax.innerHTML = cached.doc;

		// DocSearch listens to the keyboard until the page unloads, so one copy moves between articles.
		if (this.$docSearch) {
			this.$singleAjax
				.querySelector('.docspress-docsearch')
				?.replaceWith(this.$docSearch);
		}

		document.title = cached.title;

		if (cached.editHref) {
			document
				.querySelector('#wp-admin-bar-edit .ab-item')
				?.setAttribute('href', cached.editHref);
		}

		// init new anchors.
		this.initAnchors();

		trigger(document, 'docspress_ajax_loaded', { data: cached });

		if (restore) {
			restore();
		} else {
			window.history.pushState(null, cached.title, href);
			this.address = this.stripHash(href);
			scrollToStart(window.location.hash);
		}
		this.$singleAjax.classList.remove('docspress-single-ajax-loading');
	}

	onDocLinksClick(e) {
		const link = e.delegateTarget;

		// Middle click, cmd click, and ctrl click should open
		// links in a new tab as normal.
		if (e.which > 1 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
			return;
		}

		// Ignore cross origin links
		if (
			window.location.protocol !== link.protocol ||
			window.location.hostname !== link.hostname
		) {
			return;
		}

		// Ignore case when a hash is being tacked on the current URL
		if (
			link.href.indexOf('#') > -1 &&
			this.stripHash(link.href) === this.stripHash(window.location.href)
		) {
			return;
		}

		// Ignore if local file protocol
		if (window.location.protocol === 'file:') {
			return;
		}

		// Ignore e with default prevented
		if (e.defaultPrevented) {
			return;
		}

		e.preventDefault();

		this.loadDocPage(link.href);
	}

	leave(href) {
		this.leaving = true;
		window.location = href;
	}

	loadDocPage(href) {
		href = href || false;

		// stop when the same urls
		if (
			!href ||
			this.stripHash(href) === this.stripHash(window.location.href)
		) {
			return;
		}

		// WordPress starts interactive blocks while a page loads, never in replaced markup.
		const interactive = '[data-wp-interactive]';
		// A page load already on its way would replace an article shown in the meantime.
		if (this.leaving || this.$singleAjax.querySelector(interactive)) {
			this.leave(href);
			return;
		}

		if (this.xhr) {
			this.xhr.abort();
		}

		if (this.getCache(href)) {
			this.renderDoc(href);
			return;
		}

		const xhr = new XMLHttpRequest();
		this.xhr = xhr;
		this.navigation = xhr;

		if (
			!this.$singleAjax.classList.contains(
				'docspress-single-ajax-loading'
			)
		) {
			this.$singleAjax.classList.add('docspress-single-ajax-loading');
			this.$singleAjax
				.querySelector('.docspress-single-content')
				.appendChild(this.$preloader.cloneNode(true));
		}

		xhr.open('GET', href);
		xhr.onload = () => {
			if (this.navigation !== xhr) {
				return;
			}

			if (xhr.status === 200) {
				const responseHtml = xhr.responseText;

				if (!responseHtml) {
					window.location = href;
					return;
				}

				const page = new DOMParser().parseFromString(
					responseHtml,
					'text/html'
				);
				const title =
					page.querySelector('title').textContent || document.title;
				const editHref = page
					.querySelector('#wp-admin-bar-edit .ab-item')
					?.getAttribute('href');
				let $newDoc = page.querySelector('.docspress-single-ajax');

				// DOMParser reads <noscript> as markup, which can move its content out into the article.
				if (
					page.querySelector(
						'.docspress-single-ajax noscript, noscript .docspress-single-ajax'
					)
				) {
					const $HTML = document.createElement('div');
					$HTML.innerHTML = responseHtml;
					$newDoc = $HTML.querySelector('.docspress-single-ajax');
				}
				const newDocContent = $newDoc?.innerHTML;

				if (!newDocContent || $newDoc.querySelector(interactive)) {
					this.leave(href);
					return;
				}

				this.setDocAssets(responseHtml, page);

				// save cache
				this.setCache(href, {
					href,
					editHref,
					title,
					doc: newDocContent,
					html: responseHtml,
					responseUrl: xhr.responseURL,
				});

				this.renderDoc(href);
			} else {
				if (xhr.status !== 0) {
					console.log('error', xhr);
				} else {
					window.location = href;
				}

				this.$singleAjax.classList.remove(
					'docspress-single-ajax-loading'
				);
			}
		};

		xhr.send();
	}
}
new DocsPress();
