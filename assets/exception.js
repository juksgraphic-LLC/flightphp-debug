/*
|--------------------------------------------------------------------------
| juksgraphic/flight-debug — exception page behavior
|--------------------------------------------------------------------------
| Standalone page (often opened from app/log/ without a server): no Alpine,
| no CDN. Theme: saved choice, then the kit's "theme" key, then the OS.
*/
(function () {
	'use strict';

	const KEY = 'jg-debug.exception-theme';
	const root = document.documentElement;

	function read(key) {
		try {
			return window.localStorage.getItem(key);
		} catch (e) {
			return null;
		}
	}

	function initialTheme() {
		const saved = read(KEY) || read('theme');
		if (saved === 'dark' || saved === 'light') {
			return saved;
		}
		return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
	}

	root.dataset.theme = initialTheme();

	document.addEventListener('click', (event) => {
		const theme = event.target.closest('[data-jgx-theme]');
		if (theme) {
			root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
			try {
				window.localStorage.setItem(KEY, root.dataset.theme);
			} catch (e) {
				// Storage unavailable (file://, private mode)
			}
			return;
		}

		const copy = event.target.closest('[data-jgx-copy]');
		if (copy && navigator.clipboard) {
			navigator.clipboard.writeText(copy.dataset.jgxCopy).then(() => {
				copy.textContent = 'Copied';
				setTimeout(() => { copy.textContent = 'Copy'; }, 1200);
			}).catch(() => {});
		}
	});
})();
