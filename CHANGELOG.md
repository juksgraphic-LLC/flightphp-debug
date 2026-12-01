# Changelog

All notable changes to `flightphp-debug` will be documented in this file.

## v0.1.5 - 2026-12-01

- Redacted **Response** panel replaces tracy-extensions' one: colored status tab, reason phrase, redacted headers
  (`Set-Cookie`), body preview (JSON pretty-printed and redacted), readable in dark mode.
- Status colors by group (2xx, 3xx, 4xx, 5xx) in the Tracy bar and the JG bar.
- Dark mode fix for the light-grey `<pre>` blocks of the remaining tracy-extensions panels.

## v0.1.4 - 2026-12-01

- `DebugConfig(errorPage: ...)`: production 500 page for Flight-handled exceptions, sent after logging.
  A failing page is logged and falls back to Flight's generic page.

## v0.1.3 - 2026-12-01

- Tracy's bar no longer loads a stale cached bundle (old theme, missing htmx fix, bar vanishing on hx-boost):
  `AssetCacheBuster` adds a hash of the custom CSS/JS files to Tracy's asset URL.

## v0.1.2 - 2026-12-01

- Fatal errors (out of memory, parse errors) show the kit exception page instead of Tracy's BlueScreen
  (`FatalErrorCatcher`, registered by `beforeEnable()` before Tracy's shutdown handler).
- htmx requests that throw get the kit exception page, flagged by an `X-JG-Exception` header; the bar opens it in
  a full-screen overlay. Tracy's bar no longer shows its BlueScreen for them.

## v0.1.1 - 2026-12-01

- Architecture document (`ARCHITECTURE.docx`): modules, class dependencies, runtime flows.
- `composer docs` regenerates it from the code (`docs/architecture`).
- No change to the package code.

## v0.1.0 - 2026-12-01

- Alpine.js JG debug bar (SQL, request, Flight, issues), htmx aware.
- Redacted Tracy panels for Eloquent queries, request and Flight variables.
- Kit-styled exception page, on screen and in log files.
- Production log protection and Flight error logging.
- Log reader: level files, filters, pagination and exception pages.
