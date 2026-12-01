# Changelog

All notable changes to `flightphp-debug` will be documented in this file.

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
