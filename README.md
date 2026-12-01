# juksgraphic/flight-debug

Development-only Tracy panels for FlightPHP + Eloquent.

It replaces three `flightphp/tracy-extensions` panels and hardens Tracy itself.

| Panel | Replaces | Why |
|---|---|---|
| **Eloquent queries** | Database | The original only sees `PdoQueryCapture`, so it is always empty with Eloquent |
| **Request** | Request | The original prints `$_SERVER` (which holds every `.env` secret), `$_POST` and cookies in clear |
| **Flight** | Flight Vars | The original prints `$app->get('config')` with passwords in clear |

The package also gives Tracy's BlueScreen a **scrubber**. `JWT_SECRET`, `DB_PASSWORD` and the like are masked on screen
**and** in the `exception--*.html` files written to the log directory.

## Request panel

Sections: Summary (method, URL, IP, route, HTMX mode), Headers, Query, Body, Files, Cookies, Server.

- Sensitive keys are masked everywhere, including nested arrays, headers and query strings in URLs.
- Cookies: names only, values always masked.
- Files: name, type, size and error only. The temporary path is never shown.
- Server: whitelisted request keys only (`REQUEST_*`, `SERVER_*`, `REMOTE_*`…).
  Any key coming from the environment (`$_ENV`, `getenv()`) is dropped.

## Flight panel

Shows `$app->get()`, redacted recursively. For example, `config.database.password` appears as `••••••`.

## Eloquent queries panel

- Tab: number of queries and total time. The tab turns **red** when a query is slow or repeated.
- Panel: every query with its bound values inlined and its time.
  - **Repeated** (yellow): the same SQL ran several times. This often means N+1.
  - **Slow** (red): the query took at least `slowQueryMs` (100 ms by default).
- Sensitive values are masked as `••••••`.
  - Masked: `password = ?`, `SET token = ?`, `INSERT (…, remember_token)`.
  - Values longer than `maxValueLength` are truncated.

## Installation (already done in the starter kit)

`composer.json`:

```json
"repositories": [{ "type": "path", "url": "packages/juksgraphic/flight-debug" }],
"require-dev": { "juksgraphic/flight-debug": "@dev" }
```

`app/config/services/debugger.php`, after `Debugger::enable()`:

```php
if (Debugger::$productionMode === false && class_exists(DebugServiceProvider::class)) {
    (new DebugServiceProvider(new DebugConfig(slowQueryMs: 100.0)))
        ->register($app, $app->capsule()->getConnection());
}
```

The package is a dev dependency. `composer install --no-dev` does not install
it, and the `class_exists()` guard keeps production booting normally.

## Configuration

| Option | Default | Purpose |
|---|---|---|
| `slowQueryMs` | `100.0` | Slow query threshold (ms) |
| `maxValueLength` | `100` | Truncate longer bound values |
| `extraSensitiveKeys` | `[]` | Extra column names to mask, e.g. `['siret']` |
| `databasePanelId` | tracy-extensions id | Tracy slot for the SQL panel |
| `requestPanelId` | tracy-extensions id | Tracy slot for the Request panel |
| `flightPanelId` | tracy-extensions id | Tracy slot for the Flight panel |

A key is masked when its whole name, or one of its `_` / `-` segments, matches a sensitive key.
For example, `password_hash`, `remember_token`, `JWT_SECRET` and `X-Api-Key` are masked.
The same rules feed Tracy's `keysToHide` and BlueScreen scrubber.

## How it works

```text
SQL ─▶ Eloquent query log (enabled if needed)
Response::send() ─▶ body callback: QueryLogReader snapshots the log
flight.response.sent ─▶ APM may flush the log (sampled requests)
shutdown ─▶ Tracy renders the bar ─▶ DatabasePanel = snapshot + later queries
```

| Class | Responsibility |
|---|---|
| `DebugServiceProvider` | Wires panels, hooks and Tracy protection |
| `DebugConfig` | Options and default sensitive keys |
| `Redactor` | Masks and truncates values (single place), Tracy scrubber |
| `Http\RequestReader` | Builds redacted request sections |
| `Http\ServerFilter` | `$_SERVER` whitelist, environment keys dropped |
| `Tracy\TemplateRenderer` | Renders `templates/*.phtml` (escaper + Tracy dumper) |
| `Tracy\RequestPanel` / `Tracy\FlightVarsPanel` | `IBarPanel`, no logic |
| `Database\QueryLogReader` | Reads and snapshots Eloquent's log |
| `Database\PlaceholderMapper` | Finds the column behind each `?` |
| `Database\QueryFormatter` | Inlines redacted values into SQL |
| `Database\QueryAnalyzer` / `QueryReport` | Totals, repeated and slow queries |
| `Tracy\DatabasePanel` | `IBarPanel`, renders `templates/*.phtml` |

## Known limits

- **No source location** (file and line) per query. Eloquent's log does not record it.
  It would require `illuminate/events` plus a dispatcher on the connection.
- **Streamed routes** skip the body callback. Only the live log is shown for them.
- The column guess covers common SQL shapes. Unknown placeholders are shown unmasked.
- **Read/write type is not shown.** Without a read/write split, Eloquent always reports `write`.
- `tracy-extensions` also adds a "Flight Variables" panel to the BlueScreen. It uses `print_r`, so the scrubber cannot
  reach it, and there is no API to remove it. It only appears for exceptions **without a message**.
- Tracy's bar loader script reuses the current page URL, query string included. This is the URL already in the address bar.
- BlueScreen files written **before** installing the package may still contain secrets. Check `app/log/exception--*`.

## Tests

```bash
./vendor/bin/phpunit --testsuite "Flight Debug Package"
```
