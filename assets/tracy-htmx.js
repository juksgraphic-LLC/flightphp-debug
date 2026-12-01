/*
|--------------------------------------------------------------------------
| juksgraphic/flightphp-debug — Tracy bar survives htmx body swaps
|--------------------------------------------------------------------------
| Loaded by Tracy through Debugger::$customJsFiles, after Tracy's own code
| and before Tracy.Debug.init() runs.
|
| Tracy mounts its layer (<tracy-div id="tracy-debug">) inside <body>.
| hx-boost replaces the content of <body>: the bar vanished and the next
| Tracy.Debug.loadAjax() crashed on a detached layer
| ("Cannot read properties of null (reading 'Tracy')").
|
| Fix: keep the layer and Tracy's AJAX script loader under <html>,
| outside any htmx swap target. Boosted pages then appear as AJAX rows.
*/
(function () {
	'use strict';

	const Debug = window.Tracy && window.Tracy.Debug;

	if (!Debug || Debug.jgHtmxSafe) {
		return;
	}

	Debug.jgHtmxSafe = true;

	const root = document.documentElement;
	const originalInit = Debug.init;

	// Mount the layer under <html> right after Tracy builds it
	Debug.init = function (...args) {
		originalInit.apply(this, args);

		if (Debug.layer && Debug.layer.parentNode !== root) {
			root.appendChild(Debug.layer);
		}
	};

	// Same as Tracy's loader, but outside <body>
	Debug.loadScript = function (url) {
		if (Debug.scriptElem) {
			Debug.scriptElem.remove();
		}

		Debug.scriptElem = document.createElement('script');
		Debug.scriptElem.src = url;
		root.appendChild(Debug.scriptElem);
	};
})();
