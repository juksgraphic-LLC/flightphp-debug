/*
|--------------------------------------------------------------------------
| juksgraphic/flightphp-debug — Alpine debug bar (Next.js-style dev tools)
|--------------------------------------------------------------------------
| Uses the page's Alpine instance (no second copy). Registered on
| "alpine:init", or immediately if Alpine is already loaded.
| Preferences use @alpinejs/persist when present.
| htmx partial responses carry an "X-JG-Debug" summary header, collected
| in a store that survives hx-boost body swaps.
*/
(function () {
	'use strict';

	const TABS = [
		{ id: 'issues', label: 'Issues' },
		{ id: 'queries', label: 'Queries' },
		{ id: 'requests', label: 'htmx' },
		{ id: 'request', label: 'Request' },
		{ id: 'app', label: 'App' },
		{ id: 'settings', label: 'Preferences' },
	];
	const POSITIONS = ['bottom-left', 'bottom-right', 'top-left', 'top-right'];
	const NATIVE_COOKIE = 'jg_debug_tracy';
	const MAX_REQUESTS = 20;
	const STORE = 'jgDebugRequests';

	let session;
	try {
		session = window.sessionStorage;
	} catch (e) {
		session = undefined;
	}

	// $persist when the plugin exists, plain value otherwise
	function persisted(ctx, value, key, storage) {
		if (!ctx || typeof ctx.$persist !== 'function') {
			return value;
		}
		const item = ctx.$persist(value).as('jg-debug.' + key);
		return storage ? item.using(storage) : item;
	}

	function component() {
		return {
			data: {
				summary: {},
				queries: null,
				request: { sections: [], empty: [], masked: 0 },
				app: { rows: [], masked: 0 },
				issues: [],
				dumps: 0,
				meta: {},
				unavailable: [],
			},
			tabs: TABS,
			positions: POSITIONS,
			menuOpen: false,
			onlyIssues: false,
			siteDark: false,
			panel: persisted(this, null, 'panel', session),
			position: persisted(this, 'bottom-left', 'position'),
			theme: persisted(this, 'site', 'theme'),
			hidden: persisted(this, false, 'hidden', session),
			expanded: persisted(this, false, 'expanded'),

			init() {
				// One bar per page: an htmx swap may leave an older one behind
				const own = this.$root.closest('#jg-debug');
				document.querySelectorAll('#jg-debug').forEach((bar) => {
					if (bar !== own) {
						bar.remove();
					}
				});

				const source = this.$root.querySelector('script.jg-data');
				try {
					Object.assign(this.data, JSON.parse(source ? source.textContent : '{}'));
				} catch (e) {
					console.warn('[jg-debug] Invalid snapshot data', e);
				}

				if (!POSITIONS.includes(this.position)) {
					this.position = 'bottom-left';
				}
				if (this.panel && !TABS.some((tab) => tab.id === this.panel)) {
					this.panel = null;
				}

				// Follow the kit theme toggle (class "dark" on <html>)
				const html = document.documentElement;
				this.siteDark = html.classList.contains('dark');
				this._observer = new MutationObserver(() => {
					this.siteDark = html.classList.contains('dark');
				});
				this._observer.observe(html, { attributes: true, attributeFilter: ['class'] });

				// New tab starts at the top
				this.$watch('panel', () => {
					const body = this.$root.querySelector('.jg-panel-body');
					if (body) {
						body.scrollTop = 0;
					}
				});

				this.$root.setAttribute('data-jg-ready', '');
			},

			destroy() {
				if (this._observer) {
					this._observer.disconnect();
				}
			},

			get isDark() {
				return this.theme === 'dark' || (this.theme === 'site' && this.siteDark);
			},
			get rootClass() {
				return { 'jg-dark': this.isDark, 'jg-expanded': this.expanded };
			},
			get issueCount() {
				return (this.data.issues || []).length;
			},
			get queryCount() {
				return this.data.queries ? this.data.queries.count : 0;
			},
			get visibleQueries() {
				const queries = this.data.queries;
				if (!queries) {
					return [];
				}
				return this.onlyIssues ? queries.items.filter((q) => q.slow || q.repeats > 1) : queries.items;
			},
			get requests() {
				const store = window.Alpine && window.Alpine.store(STORE);
				return store ? store.items : [];
			},
			get nativeBar() {
				return document.cookie.split('; ').includes(NATIVE_COOKIE + '=1');
			},
			get triggerTitle() {
				const s = this.data.summary || {};
				return [s.method, s.path, s.status, this.ms(s.durationMs)].filter(Boolean).join(' · ') + ' — Alt+Shift+D';
			},

			toggleMenu() {
				this.menuOpen = !this.menuOpen;
				if (this.menuOpen) {
					this.panel = null;
				}
			},
			// The opening click also reaches @click.outside: ignore the trigger
			onMenuOutside(event) {
				const trigger = this.$root.querySelector('.jg-trigger');
				if (trigger && trigger.contains(event.target)) {
					return;
				}
				this.menuOpen = false;
			},
			open(tab) {
				this.panel = tab;
				this.menuOpen = false;
			},
			close() {
				if (this.menuOpen) {
					this.menuOpen = false;
					return;
				}
				this.panel = null;
			},
			moveTab(step) {
				const index = TABS.findIndex((tab) => tab.id === this.panel);
				if (index >= 0) {
					this.panel = TABS[(index + step + TABS.length) % TABS.length].id;
				}
			},
			onKey(event) {
				if (event.altKey && event.shiftKey && event.code === 'KeyD') {
					event.preventDefault();
					this.hidden = false;
					this.toggleMenu();
					return;
				}
				if (event.key === 'Escape' && (this.menuOpen || this.panel)) {
					this.close();
					return;
				}
				const target = event.target || {};
				const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName || '') || target.isContentEditable;
				if (this.panel && !typing && this.$root.contains(document.activeElement)) {
					if (event.key === 'ArrowRight') this.moveTab(1);
					if (event.key === 'ArrowLeft') this.moveTab(-1);
				}
			},
			tabCount(id) {
				if (id === 'issues') return this.issueCount;
				if (id === 'queries') return this.queryCount;
				if (id === 'requests') return this.requests.length;
				return 0;
			},
			hide() {
				this.menuOpen = false;
				this.panel = null;
				this.hidden = true;
			},
			show() {
				this.hidden = false;
			},
			toggleNative() {
				const on = !this.nativeBar;
				document.cookie = NATIVE_COOKIE + '=' + (on ? '1' : '0') + '; path=/; SameSite=Lax' + (on ? '' : '; max-age=0');
				window.location.reload();
			},
			resetPreferences() {
				this.position = 'bottom-left';
				this.theme = 'site';
				this.expanded = false;
				this.onlyIssues = false;
			},
			copy(element) {
				if (element && navigator.clipboard) {
					navigator.clipboard.writeText(element.textContent).catch(() => {});
				}
			},
			ms(value) {
				if (value === null || value === undefined || Number.isNaN(Number(value))) {
					return '';
				}
				const v = Number(value);
				if (v >= 1000) return (v / 1000).toFixed(2) + ' s';
				return (v >= 10 ? Math.round(v) : v.toFixed(1)) + ' ms';
			},
			ago(timestamp) {
				const seconds = Math.max(0, Math.round((Date.now() - timestamp) / 1000));
				return seconds < 60 ? seconds + 's ago' : Math.round(seconds / 60) + 'm ago';
			},
			statusClass(status) {
				if (status >= 500) return 'jg-status--danger';
				if (status >= 400) return 'jg-status--warning';
				if (status >= 300) return 'jg-status--redirect';
				return 'jg-status--ok';
			},
			issueLabel(type) {
				return { warning: 'PHP', repeated: 'N+1', slow: 'Slow' }[type] || type;
			},
			issueBadge(type) {
				return type === 'repeated' ? 'jg-badge--warning' : 'jg-badge--danger';
			},
		};
	}

	function bindHtmx() {
		if (window.__jgDebugHtmx) {
			return;
		}
		window.__jgDebugHtmx = true;

		document.addEventListener('htmx:afterRequest', (event) => {
			const xhr = event.detail && event.detail.xhr;
			const raw = xhr ? xhr.getResponseHeader('X-JG-Debug') : null;
			const store = window.Alpine && window.Alpine.store(STORE);
			if (!raw || !store) {
				return;
			}
			try {
				const entry = JSON.parse(raw);
				entry.at = Date.now();
				store.items.unshift(entry);
				store.items.splice(MAX_REQUESTS);
			} catch (e) {
				// Ignore malformed summaries
			}
		});
	}

	/*
	| Kit exception page for htmx requests. The server flags it with
	| "X-JG-Exception"; htmx would drop the 500 response (or Tracy's bar
	| would show its BlueScreen), so it opens in a full-screen overlay.
	| Mounted under <html>: survives hx-boost body swaps.
	*/
	const EXCEPTION_HEADER = 'X-JG-Exception';
	const OVERLAY_ID = 'jg-debug-exception';

	function closeException() {
		const overlay = document.getElementById(OVERLAY_ID);
		if (overlay) {
			const frame = overlay.querySelector('iframe');
			if (frame && frame.dataset.url) {
				URL.revokeObjectURL(frame.dataset.url);
			}
			overlay.remove();
		}
	}

	function showException(html, path) {
		closeException();

		const theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light';
		const url = URL.createObjectURL(new Blob([html], { type: 'text/html' }));

		const overlay = document.createElement('div');
		overlay.id = OVERLAY_ID;
		overlay.setAttribute('role', 'dialog');
		overlay.setAttribute('aria-label', 'Unhandled exception');

		const bar = document.createElement('div');
		bar.className = 'jg-exception-bar';
		const label = document.createElement('span');
		label.textContent = 'htmx request failed · ' + (path || '');
		const close = document.createElement('button');
		close.type = 'button';
		close.textContent = 'Close (Esc)';
		close.addEventListener('click', closeException);
		bar.append(label, close);

		// Sandboxed: the page runs its own scripts, without our origin
		const frame = document.createElement('iframe');
		frame.title = 'Exception';
		frame.setAttribute('sandbox', 'allow-scripts allow-popups allow-popups-to-escape-sandbox');
		frame.dataset.url = url;
		frame.src = url + '#theme=' + theme;

		overlay.append(bar, frame);
		document.documentElement.appendChild(overlay);
		close.focus();
	}

	function bindExceptions() {
		if (window.__jgDebugExceptions) {
			return;
		}
		window.__jgDebugExceptions = true;

		// beforeSwap fires for error responses too, before htmx decides
		document.addEventListener('htmx:beforeSwap', (event) => {
			const detail = event.detail || {};
			const xhr = detail.xhr;
			if (!xhr || !xhr.getResponseHeader(EXCEPTION_HEADER)) {
				return;
			}
			detail.shouldSwap = false;
			detail.isError = false;
			const config = detail.requestConfig || {};
			showException(xhr.responseText, (config.verb || '').toUpperCase() + ' ' + (config.path || ''));
		});

		document.addEventListener('keydown', (event) => {
			if (event.key === 'Escape' && document.getElementById(OVERLAY_ID)) {
				closeException();
			}
		});
	}

	bindExceptions();

	function register(Alpine) {
		if (!Alpine || Alpine.__jgDebugRegistered) {
			return;
		}
		Alpine.__jgDebugRegistered = true;
		Alpine.store(STORE, { items: [] });
		Alpine.data('jgDebugBar', component);
		bindHtmx();
	}

	if (window.Alpine) {
		register(window.Alpine);
	}
	document.addEventListener('alpine:init', () => register(window.Alpine));

	// Without Alpine the trigger stays visible but inert
	window.addEventListener('load', () => {
		setTimeout(() => {
			const root = document.getElementById('jg-debug');
			if (root && !root.querySelector('[data-jg-ready]')) {
				root.classList.add('jg-no-alpine');
				root.setAttribute('title', 'jg-debug: Alpine.js is not loaded on this page');
			}
		}, 1500);
	});
})();
