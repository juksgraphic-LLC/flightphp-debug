/**
 * Build ARCHITECTURE.docx from build/ (see README.md).
 * Run `npm run build`: extract.py and diagrams.py must run first.
 */
const fs = require('fs');
const path = require('path');
const {
  Document, Packer, Paragraph, TextRun, HeadingLevel, Table, TableRow, TableCell, WidthType,
  ShadingType, BorderStyle, AlignmentType, ImageRun, LevelFormat, PageBreak, Footer, Header,
  PageNumber, TableOfContents,
} = require('docx');

const DIR = path.join(__dirname, 'build');
const OUT = process.argv[2] || path.join(__dirname, '..', '..', 'ARCHITECTURE.docx');
const FONT = 'Arial';
const MONO = 'Consolas';
const INK = '1F2933';
const MUTED = '5F6B7A';
const ACCENT = '1F3A5F';
const LINE = 'D5DBE3';
const HEAD_FILL = 'E8EEF6';
const CONTENT = 9026; // A4 width minus 1" margins, in DXA

// Inline markup: `code` and **bold**
function runs(text, base = {}) {
  const out = [];
  const re = /(`[^`]+`|\*\*[^*]+\*\*)/g;
  let last = 0; let m;
  while ((m = re.exec(text)) !== null) {
    if (m.index > last) out.push(new TextRun({ text: text.slice(last, m.index), ...base }));
    const tok = m[0];
    if (tok.startsWith('`')) out.push(new TextRun({ text: tok.slice(1, -1), font: MONO, size: (base.size || 21) - 1, color: '7A2E55', ...(base.bold ? { bold: true } : {}) }));
    else out.push(new TextRun({ text: tok.slice(2, -2), ...base, bold: true }));
    last = m.index + tok.length;
  }
  if (last < text.length) out.push(new TextRun({ text: text.slice(last), ...base }));
  return out;
}

const P = (text, opts = {}) => new Paragraph({ children: runs(text, opts.run || {}), spacing: { after: 120, line: 288 }, ...opts.para });
const H1 = (t) => new Paragraph({ heading: HeadingLevel.HEADING_1, children: [new TextRun(t)] });
const H2 = (t) => new Paragraph({ heading: HeadingLevel.HEADING_2, children: [new TextRun(t)] });
const H3 = (t) => new Paragraph({ heading: HeadingLevel.HEADING_3, children: [new TextRun(t)] });
const bullet = (t, level = 0) => new Paragraph({ numbering: { reference: 'bullets', level }, children: runs(t), spacing: { after: 60, line: 276 } });
let stepList = 1;
const newList = () => { stepList += 1; };
const step = (t) => new Paragraph({ numbering: { reference: 'steps', level: 0, instance: stepList }, children: runs(t), spacing: { after: 60, line: 276 } });
const caption = (t) => new Paragraph({ alignment: AlignmentType.CENTER, spacing: { before: 60, after: 240 }, children: [new TextRun({ text: t, italics: true, size: 18, color: MUTED })] });
const note = (t) => new Paragraph({
  children: runs(t, { size: 20, color: '2D3B4A' }),
  shading: { type: ShadingType.CLEAR, color: 'auto', fill: 'F3F6FA' },
  border: { left: { style: BorderStyle.SINGLE, size: 18, color: ACCENT, space: 8 } },
  spacing: { before: 120, after: 200, line: 276 }, indent: { left: 160, right: 160 },
});

function image(file, widthIn) {
  const buf = fs.readFileSync(path.join(DIR, file));
  const w = buf.readUInt32BE(16); const h = buf.readUInt32BE(20);
  const width = Math.round(widthIn * 96);
  return new Paragraph({
    alignment: AlignmentType.CENTER, spacing: { before: 120 }, keepNext: true,
    children: [new ImageRun({ type: 'png', data: buf, transformation: { width, height: Math.round(width * h / w) } })],
  });
}

function table(headers, rows, widths) {
  const total = widths.reduce((a, b) => a + b, 0);
  const border = { style: BorderStyle.SINGLE, size: 4, color: LINE };
  const borders = { top: border, bottom: border, left: border, right: border };
  const cell = (text, w, head, mono) => new TableCell({
    width: { size: w, type: WidthType.DXA }, borders,
    shading: head ? { type: ShadingType.CLEAR, color: 'auto', fill: HEAD_FILL } : undefined,
    margins: { top: 70, bottom: 70, left: 110, right: 110 },
    children: String(text).split('\n').map((line) => new Paragraph({
      spacing: { after: 20, line: 252 },
      children: head
        ? [new TextRun({ text: line, bold: true, size: 19, color: ACCENT })]
        : (mono ? [new TextRun({ text: line, font: MONO, size: 18, color: '7A2E55' })] : runs(line, { size: 19 })),
    })),
  });
  return new Table({
    width: { size: total, type: WidthType.DXA }, columnWidths: widths,
    rows: [
      new TableRow({ tableHeader: true, children: headers.map((h, i) => cell(h, widths[i], true)) }),
      ...rows.map((r) => new TableRow({ cantSplit: true, children: r.map((c, i) => cell(c, widths[i], false, i === 0 && typeof c === 'string' && /^[A-Z][A-Za-z]+$/.test(c))) })),
    ],
  });
}
const gap = () => new Paragraph({ spacing: { after: 120 }, children: [] });

// ---------------------------------------------------------------- data
const deps = JSON.parse(fs.readFileSync(path.join(DIR, 'deps.json'), 'utf8'));
const stats = JSON.parse(fs.readFileSync(path.join(DIR, 'stats.json'), 'utf8'));
const ROLE = {
  DebugConfig: 'Immutable options: thresholds, sensitive keys, Tracy panel ids, feature flags. `sensitiveKeys()` merges defaults and extras.',
  Redactor: 'Single masking authority. Key matching by segments (`_`, `-`), recursive `redact()`, `redactText()` for key=value text, BlueScreen `scrubber()`.',
  DebugServiceProvider: 'Composition root. Builds every object, installs hooks in Flight and Tracy. The only class that knows the whole graph.',
  QueryLogReader: 'Enables the Eloquent query log. `capture()` snapshots it before APM flushes; `records()` returns `QueryRecord` objects.',
  QueryRecord: 'Value object: SQL, bindings, time (ms), type.',
  QueryAnalyzer: 'Turns records into a `QueryReport`: total time, repeated SQL (N+1), slow queries (≥ `slowQueryMs`).',
  QueryReport: 'Value object with helpers: `count()`, `repetitionsOf()`, `isSlow()`, `extraExecutions()`, `hasIssues()`.',
  QueryFormatter: 'Inlines bindings into SQL. Values bound to sensitive columns are masked.',
  PlaceholderMapper: 'Finds the column behind each `?` (WHERE, SET, INSERT column lists).',
  SqlHighlighter: 'Escapes SQL and wraps keywords for HTML display.',
  RequestReader: 'Request facts for every consumer: `label()`, redacted `sections()` (summary, headers, cookies, session, files, server, route), `redactUri()`.',
  ServerFilter: 'Whitelists `$_SERVER` keys and drops anything that is an environment variable.',
  DebugBar: 'Per-response entry point: eligibility, snapshot, render, inject. htmx partials get the `X-JG-Debug` header instead. Never throws.',
  Eligibility: 'Decides whether the bar may be injected (method, headers, status, content type, encoding, body). Holds `MARKER` and `SKIP_HEADER`.',
  SnapshotBuilder: 'Builds the bar JSON: summary, queries, request, Flight vars, issues, dumps, meta. `compact()` makes the htmx header summary.',
  ValueRenderer: 'Renders already redacted values (scalars, arrays, objects) as escaped HTML.',
  IssueCollector: 'Lists issues: Tracy warnings, repeated queries (possible N+1), slow queries. Paths made relative to `basePath`.',
  BarInjector: 'Inserts the rendered bar (with `MARKER`) before `</body>`.',
  DatabasePanel: 'Tracy `IBarPanel` for queries. Replaces the empty tracy-extensions Database tab by id.',
  RequestPanel: 'Tracy `IBarPanel` for the redacted request sections.',
  FlightVarsPanel: 'Tracy `IBarPanel` for redacted Flight variables.',
  TemplateRenderer: 'Renders `templates/*.phtml` in an isolated scope with `$e` (escape) and `$dump` helpers.',
  ExceptionLogger: 'Extends `Tracy\\Logger`. Logs inside `RequestScrubber`, writes Tracy\'s file as `--tracy.html`, then the kit page.',
  ExceptionPage: '`renderFile()` for the log directory, `renderScreen()` for the browser. Inlines `exception.css/js`.',
  ExceptionPresenter: 'Turns a `Throwable` into view data: chain, frames with source, route, request. Everything redacted.',
  ExceptionScreen: 'Development exception handler: logs, then shows the kit page (htmx requests too, flagged `X-JG-Exception`). Falls back to Tracy for CLI and plain AJAX.',
  FatalErrorCatcher: 'Shutdown function registered before Tracy\'s: renders fatal errors on the kit page, then clears them so Tracy does not.',
  AssetCacheBuster: 'Adds a hash of the custom CSS/JS files to `REQUEST_URI` at shutdown, so Tracy\'s 10-day cached asset URL changes when they do.',
  ResponseReader: 'Response status, reason, color group, redacted headers and body preview (JSON pretty-printed and redacted, truncated).',
  ResponsePanel: 'Tracy Response tab (colored status) and panel. Replaces tracy-extensions\' unredacted Response panel.',
  RequestScrubber: 'Temporarily swaps `REQUEST_URI`, `QUERY_STRING` and Referer for redacted values while Tracy writes.',
  LogDirectory: 'File whitelist: level files and exception files (strict regex). `resolve()` never concatenates user input.',
  ReverseLineReader: 'Reads the last N lines of a file backwards in 64 KB chunks.',
  LogLineParser: 'Parses a Tracy log line into a `LogEntry`. `redact()` masks secrets and strips `basePath`.',
  LogEntry: 'Value object: level, time, message, source, linked exception file.',
  LogQuery: 'Filters from the query string: level, search, date range, source, page, per page.',
  LogResult: 'One page of entries, counts per level, truncation flag.',
  LogReader: 'Facade: `forDirectory()`, `read(LogQuery)`, `exceptions()`, `exceptionFile()`. Runs in every environment.',
};
const missing = Object.keys(deps).filter((n) => !ROLE[n]);
const stale = Object.keys(ROLE).filter((n) => !deps[n]);
if (missing.length || stale.length) {
  if (missing.length) console.error('build: add a ROLE for: ' + missing.join(', '));
  if (stale.length) console.error('build: remove ROLE for deleted: ' + stale.join(', '));
  process.exit(1);
}
const joinAnd = (items) => (items.length > 1 ? items.slice(0, -1).join(', ') + ' and ' + items[items.length - 1] : items.join(''));
const countIn = (mod) => Object.keys(deps).filter((n) => deps[n].module === mod).length;
const providerDeps = deps.DebugServiceProvider.deps.length;
const providerExt = deps.DebugServiceProvider.ext.map((e) => '`' + e.split('\\').pop() + '`');
const MODULES = [
  ['Shared', 'src/', 'DebugConfig, Redactor', 'Configuration and masking. No dependencies.'],
  ['Provider', 'src/', 'DebugServiceProvider', 'Composition root: builds objects and installs hooks.'],
  ['Database', 'src/Database', countIn('Database') + ' classes', 'Reads, analyzes and formats Eloquent queries.'],
  ['Http', 'src/Http', 'RequestReader, ServerFilter', 'Redacted request, server and route data.'],
  ['Tracy', 'src/Tracy', '3 panels + TemplateRenderer', 'Tracy bar adapters and the template renderer.'],
  ['Bar', 'src/Bar', countIn('Bar') + ' classes', 'The JG debug bar: decide, build, render, inject.'],
  ['Exception', 'src/Exception', countIn('Exception') + ' classes', 'Exception screen and log pages, URL scrubbing.'],
  ['Logs', 'src/Logs', countIn('Logs') + ' classes', 'Read-only log explorer (also in production).'],
];
const moduleOf = (n) => (n === 'DebugConfig' || n === 'Redactor') ? 'Shared' : (n === 'DebugServiceProvider' ? 'Provider' : deps[n].module);
function classTable(mod) {
  const names = Object.keys(deps).filter((n) => moduleOf(n) === mod).sort();
  const ext = (n) => deps[n].ext.map((e) => e.split('\\').pop());
  const rows = names.map((n) => [
    n,
    [...deps[n].deps, ...ext(n).map((e) => e + ' (lib)')].join(', ') || '—',
    deps[n].usedBy.filter((u) => u !== 'DebugServiceProvider').join(', ') + (deps[n].usedBy.includes('DebugServiceProvider') ? (deps[n].usedBy.length > 1 ? ', Provider' : 'Provider') : '') || 'Application',
    ROLE[n],
  ]);
  return table(['Class', 'Depends on', 'Used by', 'Role'], rows, [1750, 2150, 1700, 3426]);
}

// ---------------------------------------------------------------- content
const c = [];
c.push(new Paragraph({ spacing: { before: 2400, after: 120 }, children: [new TextRun({ text: 'juksgraphic/flightphp-debug', font: MONO, size: 26, color: MUTED })] }));
c.push(new Paragraph({ heading: HeadingLevel.TITLE, children: [new TextRun('Architecture')] }));
c.push(new Paragraph({ spacing: { after: 480 }, border: { bottom: { style: BorderStyle.SINGLE, size: 8, color: ACCENT, space: 6 } }, children: [new TextRun({ text: 'Modules, class dependencies and runtime flows', size: 28, color: INK })] }));
c.push(table(['', ''], [
  ['Version', stats.version + ' (generated ' + stats.date + ')'],
  ['Namespace', '`Juksgraphic\\FlightDebug`'],
  ['Repository', 'github.com/juksgraphic-LLC/flightphp-debug'],
  ['Audience', 'Developers maintaining or extending the package'],
], [2200, 6826]));
c.push(gap());
c.push(P('This document explains how the package is organized, which class depends on which, and what happens at runtime. It complements the README, which covers installation and usage. Class dependencies were extracted from the source code of ' + stats.version + '.', { run: { color: MUTED } }));
c.push(new Paragraph({ children: [new PageBreak()] }));

c.push(new Paragraph({ children: [new TextRun({ text: 'Contents', bold: true, size: 32, color: ACCENT, font: FONT })], spacing: { after: 200 } }));
c.push(new TableOfContents('Contents', { hyperlink: true, headingStyleRange: '1-2' }));
c.push(new Paragraph({ children: [new PageBreak()] }));

// 1
c.push(H1('1. Purpose and scope'));
c.push(P('The package adds development tooling to FlightPHP applications that use Eloquent, htmx and Alpine.js, and protects logs in production:'));
c.push(bullet('**JG debug bar**: an Alpine.js bar injected into HTML pages (queries, request, Flight variables, issues). It replaces Tracy\'s visible bar.'));
c.push(bullet('**Redacted Tracy panels** for when Tracy\'s own bar is switched back on.'));
c.push(bullet('**Exception page**: a kit-styled page on screen (development) and in the log directory (all environments), next to Tracy\'s BlueScreen file.'));
c.push(bullet('**Log protection and log reading**: secrets masked in every file Tracy writes; a read-only reader for an admin log explorer.'));
c.push(table(['At a glance', ''], [
  ['Source', stats.classes + ' classes in ' + stats.namespaces + ' namespaces (`src/`)'],
  ['Views', stats.templates + ' PHP templates (`templates/`), ' + stats.assets + ' CSS/JS assets (`assets/`)'],
  ['Tests', stats.tests + ' ' + stats.testsLabel + '; PHPStan level 6; PHP CS Fixer'],
  ['Runtime libraries', 'flightphp/core, illuminate/database, tracy/tracy'],
], [2600, 6426]));

// 2
c.push(H1('2. External dependencies'));
c.push(P('The package has three runtime dependencies. Each is used through a small number of classes, so an upgrade only touches those classes.'));
c.push(table(['Package', 'Constraint', 'What the package uses', 'Classes that use it'], [
  ['php', '^8.4', 'Readonly classes, typed class constants, first-class callables.', 'All'],
  ['flightphp/core', '^3.18.1', '`Engine` events (`flight.request.received`), response body callbacks, `map(\'error\')`, `Request` and `Route` data. 3.18.0 printed error details on its default 500 page.', 'DebugServiceProvider, DebugBar, SnapshotBuilder, RequestReader, ExceptionPresenter, FlightVarsPanel'],
  ['illuminate/database', '^12.0', '`Connection` query log (`enableQueryLog`, `getQueryLog`) and PDO quoting.', 'DebugServiceProvider, QueryLogReader, QueryFormatter'],
  ['tracy/tracy', '^2.12', '`Debugger` (bar, logger, assets), `IBarPanel`, `BlueScreen` scrubber, `Logger`, `Helpers`, `Dumper`.', 'DebugServiceProvider, Tracy panels, Exception classes, SnapshotBuilder, IssueCollector, TemplateRenderer'],
], [1800, 1150, 3300, 2776]));
c.push(gap());
c.push(P('`flightphp/tracy-extensions` is only suggested. When present, its Database, Request and Flight panels are replaced by id with the redacted panels of this package.'));

// 3
c.push(H1('3. Module architecture'));
c.push(P('Code is grouped by responsibility into namespaces. Figure 1 shows how they depend on each other. The number on an arrow is how many class-to-class references cross that boundary.'));
c.push(image('modules.png', 6.2));
c.push(caption('Figure 1. Module dependencies (arrow = "depends on")'));
c.push(table(['Module', 'Folder', 'Classes', 'Responsibility'], MODULES, [1300, 1500, 2600, 3626]));
c.push(H2('3.1 Dependency rules'));
c.push(P('The graph follows a few rules. Keep them when adding code:'));
c.push(bullet('**No cycles.** Arrows only point down. `Shared` depends on nothing; `Database` and `Http` only depend on `Shared`.'));
c.push(bullet('**One composition root.** Only `DebugServiceProvider` creates service objects and knows the whole graph. Other classes receive collaborators through their constructor (value objects such as `QueryReport` or `LogEntry` are the exception).'));
c.push(bullet('**Masking goes through `Redactor`.** No class decides on its own what is sensitive. `register()` shares one instance built from `DebugConfig::sensitiveKeys()`; `LogReader` builds its own from the same keys, with longer values.'));
c.push(bullet('**Logs stays independent.** `Logs` only uses `Shared`. It does not need a Flight request or a database connection, so an application service can use it in production.'));
c.push(bullet('**Tracy is an adapter layer.** Panels implement `Tracy\\IBarPanel`. `TemplateRenderer` is shared by the panels, the bar and the exception page.'));
c.push(bullet('**Debug code never breaks the page.** Entry points (`DebugBar::handle()`, `ExceptionScreen::handle()`, logging in production) catch `Throwable` and fall back to the original output.'));

// 4
c.push(H1('4. Composition root: DebugServiceProvider'));
c.push(P('The application calls the provider from its Tracy setup. It has three entry points:'));
c.push(table(['Entry point', 'When', 'What it does'], [
  ['`beforeEnable()` (static)', 'Before `Debugger::enable()`, development', 'Registers the Tracy theme CSS and htmx fix JS. Tracy serves its assets inside `enable()`, so this must come first. Shows Tracy\'s bar only when the `jg_debug_tracy` cookie is set.'],
  ['`register($app, $connection)`', 'After `enable()`, development mode', 'Builds everything: panels, JG bar, response hook, BlueScreen protection, exception logger and screen.'],
  ['`protectLogs($app)`', 'After `enable()`, production mode', 'BlueScreen protection, exception logger, and logging of Flight-handled errors (`map(\'error\')`) before Flight\'s 500 page.'],
], [2400, 2200, 4426]));
c.push(H2('4.1 Object graph built by register()'));
c.push(P('Objects are created once per request and shared where marked:'));
newList();
c.push(step('**Shared**: one `Redactor`, one `TemplateRenderer`, one `RequestReader` (with `ServerFilter::fromEnvironment()`).'));
c.push(step('**Database**: one `QueryLogReader` (log enabled immediately), `QueryAnalyzer`, `QueryFormatter` (+ `PlaceholderMapper`), `SqlHighlighter`. Shared by the Database panel and the JG bar.'));
c.push(step('**Tracy panels**: `DatabasePanel`, `RequestPanel`, `FlightVarsPanel`, added to Tracy\'s bar under the tracy-extensions ids.'));
c.push(step('**JG bar** (if `injectBar`): `DebugBar` with `Eligibility`, `BarInjector` and `SnapshotBuilder` (+ `ValueRenderer`, `IssueCollector`).'));
c.push(step('**Hooks**: response body callback, BlueScreen scrubber and hidden keys, Tracy assets.'));
c.push(step('**Exceptions** (if `exceptionPage`): `ExceptionPage` (+ `ExceptionPresenter`), `RequestScrubber`, `ExceptionLogger` set as Tracy\'s logger, `flight.handle_errors` set to false, `ExceptionScreen` installed as exception handler and attached to `FatalErrorCatcher` (registered earlier by `beforeEnable()`).'));
c.push(H2('4.2 Hooks installed in Flight and Tracy'));
c.push(table(['Hook', 'Installed on', 'Purpose', 'Mode'], [
  ['`flight.request.received` → `addResponseBodyCallback`', 'Flight', 'Snapshot the query log, then let `DebugBar` inject or add the header.', 'Dev'],
  ['`BlueScreen::$scrubber`, `keysToHide`', 'Tracy', 'Mask sensitive values in every BlueScreen (screen and file). Chained with any existing scrubber.', 'Both'],
  ['`Debugger::setLogger(ExceptionLogger)`', 'Tracy', 'Scrub URLs, keep Tracy\'s file as `--tracy.html`, add the kit page.', 'Both'],
  ['`set_exception_handler`', 'PHP', 'Show the kit exception page instead of Tracy\'s.', 'Dev'],
  ['`$app->map(\'error\')`', 'Flight', 'Log Flight-handled exceptions through Tracy, then call `_error()`.', 'Prod'],
  ['`$customCssFiles` / `$customJsFiles`', 'Tracy', 'Theme for native panels; keeps Tracy\'s bar alive across htmx body swaps.', 'Dev'],
], [2800, 1100, 4026, 1100]));

// 5
c.push(H1('5. Class dependencies'));
c.push(P('Figure 2 shows every class reference inside the package, grouped by module. The provider is left out: it depends on almost everything (see section 4). The tables that follow list, for each class, what it depends on, who uses it and what it does. "(lib)" marks a class from an external library.'));
c.push(new Paragraph({ children: [new PageBreak()] }));
c.push(image('classes.png', 5.9));
c.push(caption('Figure 2. Class dependencies without the provider (arrow = "depends on")'));
const SECTIONS = [
  ['5.1 Shared', 'Shared'], ['5.2 Provider', 'Provider'], ['5.3 Database', 'Database'], ['5.4 Http', 'Http'],
  ['5.5 Tracy', 'Tracy'], ['5.6 Bar', 'Bar'], ['5.7 Exception', 'Exception'], ['5.8 Logs', 'Logs'],
];
for (const [title, mod] of SECTIONS) {
  c.push(H2(title));
  if (mod === 'Provider') {
    c.push(P('`DebugServiceProvider` depends on ' + providerDeps + ' package classes plus ' + joinAnd(providerExt) + '. Nothing in the package depends on it: the application calls it. See section 4 for the graph it builds.'));
    continue;
  }
  c.push(classTable(mod));
}

// 6
c.push(H1('6. Runtime flows'));
c.push(H2('6.1 HTML page request (development)'));
c.push(image('flow-request.png', 5.2));
c.push(caption('Figure 3. From Flight\'s request event to the injected bar'));
c.push(P('The callback runs once the route has produced its body. `QueryLogReader::capture()` runs first: the APM package flushes Eloquent\'s query log on `flight.response.sent`, which comes later. `Eligibility::refusal()` returns `null` for a full HTML page; any other answer means the body is returned unchanged. All data in the snapshot passes through `Redactor` before it is encoded to JSON.'));
c.push(H2('6.2 htmx requests'));
c.push(bullet('**Partial swap** (`HX-Request` with a target): no injection. `SnapshotBuilder::compact()` sends a short summary in the `X-JG-Debug` header; `bar.js` adds it to the bar\'s request history.'));
c.push(bullet('**Full page swap** (`HX-Location` to the body, `<html` in the response): treated as a page, the bar is injected. On the client, `bar.js` removes older bars.'));
c.push(bullet('**Opt-out**: a response with the `X-JG-Debug-Skip` header is never touched (used for raw exception files).'));
c.push(H2('6.3 Exceptions'));
c.push(image('flow-exception.png', 5.6));
c.push(caption('Figure 4. Exception handling and logging'));
c.push(P('**Development.** `ExceptionScreen` logs the exception through `Debugger::log()`, which reaches `ExceptionLogger`, then renders the kit screen with links to both log files. htmx requests get the same page with an `X-JG-Exception` header; `bar.js` shows it in a full-screen overlay instead of swapping it. CLI and plain AJAX requests fall back to Tracy\'s own handling.'));
c.push(P('**Fatal errors.** PHP never passes them to exception handlers, and Tracy renders them from its shutdown function. `FatalErrorCatcher` is registered by `beforeEnable()`, before `Debugger::enable()`, so its shutdown function runs first: it turns the error into an `ErrorException`, hands it to `ExceptionScreen`, then calls `error_clear_last()` so Tracy skips it.'));
c.push(P('**Production.** Flight keeps handling errors (`flight.handle_errors`). The mapped `error` method logs through Tracy, then sends the `errorPage` HTML (500, no cache, `flight.error` kept) or, without it or if it fails, calls Flight\'s `_error()`, which sends a generic 500 page with no details.'));
c.push(P('In both modes `ExceptionLogger` first writes Tracy\'s BlueScreen under a `--tracy.html` name (scrubbed), then the kit page under Tracy\'s original name, so `exception.log` links to the kit page.'));
c.push(H2('6.4 Reading logs'));
newList();
c.push(step('`LogReader::forDirectory($path, $config)` builds `LogDirectory`, a `Redactor` (500-character values) and `LogLineParser`.'));
c.push(step('`read(LogQuery)` asks `LogDirectory` for whitelisted level files and reads the last 5,000 lines of each with `ReverseLineReader`.'));
c.push(step('`LogLineParser` turns each line into a redacted `LogEntry`; `LogQuery` filters them; per-level counts ignore the level filter.'));
c.push(step('Entries are sorted newest first and paginated into a `LogResult`.'));
c.push(note('Requested file names are matched against a strict pattern by `LogDirectory`, never concatenated into a path. The application serves exception files with a sandbox CSP and the `X-JG-Debug-Skip` header.'));

// 7
c.push(H1('7. Templates and assets'));
c.push(P('Views live outside `src/`. They are rendered by `TemplateRenderer` or registered with Tracy, and the bar and exception page inline their CSS and JS so they work without a public asset route.'));
c.push(table(['File', 'Loaded by', 'Delivered as'], [
  ['templates/bar.phtml', 'DebugBar::render()', 'HTML injected before </body>'],
  ['assets/bar.css, assets/bar.js', 'DebugBar::render()', 'Inline <style>/<script> (CSP nonce when available)'],
  ['templates/exception.phtml', 'ExceptionPage', 'Full HTML page (screen or log file)'],
  ['assets/exception.css, assets/exception.js', 'ExceptionPage', 'Inline in the page; theme from #theme=, localStorage or OS'],
  ['templates/database.*.phtml', 'DatabasePanel', 'Tracy bar tab and panel'],
  ['templates/request.*.phtml', 'RequestPanel', 'Tracy bar tab and panel'],
  ['templates/flight-vars.*.phtml', 'FlightVarsPanel', 'Tracy bar tab and panel'],
  ['assets/tracy-theme.css', 'DebugServiceProvider::registerAssets()', 'Tracy custom CSS (kit colors, dark mode)'],
  ['assets/tracy-htmx.js', 'DebugServiceProvider::registerAssets()', 'Tracy custom JS (mounts Tracy under <html>)'],
], [3000, 2900, 3126]));

// 8
c.push(H1('8. Security by design'));
c.push(P('Secrets can leak through five channels. Each one has a single owner:'));
c.push(table(['Channel', 'Owner', 'How'], [
  ['Values shown in the bar and panels', 'Redactor', 'Keys matched by segment (`password`, `token`, `api_key`, `cookie`…); values truncated.'],
  ['SQL bindings', 'QueryFormatter + PlaceholderMapper', 'Binding masked when its column name is sensitive.'],
  ['URLs in Tracy files and exception.log', 'RequestScrubber', 'Server variables swapped for redacted values while Tracy writes.'],
  ['BlueScreen variables', 'Redactor::scrubber()', 'Installed on `BlueScreen::$scrubber` and `keysToHide`.'],
  ['Log files shown in an admin', 'LogLineParser + LogDirectory', 'Lines redacted and project path stripped; file names whitelisted.'],
], [2700, 2500, 3826]));
c.push(gap());
c.push(P('`ServerFilter` keeps only known `$_SERVER` keys and drops environment variables, so `.env` values never reach the request panel.'));

// 9
c.push(H1('9. Configuration (DebugConfig)'));
c.push(table(['Option', 'Default', 'Effect'], [
  ['slowQueryMs', '100.0', 'Threshold for slow-query issues.'],
  ['maxValueLength', '100', 'Truncation length for displayed values.'],
  ['extraSensitiveKeys', '[]', 'Added to `DEFAULT_SENSITIVE_KEYS`.'],
  ['databasePanelId, requestPanelId, flightPanelId', 'tracy-extensions ids', 'Tracy panels replaced by the redacted ones.'],
  ['injectBar', 'true', 'Turns the JG bar on or off.'],
  ['basePath', 'null', 'Project root, stripped from paths shown to users.'],
  ['cspNonceKey', '\'csp_nonce\'', 'Flight variable holding the CSP nonce for inline assets.'],
  ['exceptionPage', 'true', 'Kit exception page, logger and screen.'],
  ['errorPage', 'null', 'Production 500 page HTML for Flight-handled exceptions.'],
], [3300, 1900, 3826]));

// 10
c.push(H1('10. Extending the package'));
c.push(P('To add a feature, follow the existing shape:'));
newList();
c.push(step('Put the logic in the module that owns the data (for example a new reader in `Database` or `Http`). Inject collaborators through the constructor.'));
c.push(step('Send every displayed value through the shared `Redactor`. Never add a second list of sensitive keys.'));
c.push(step('Add the view as a `.phtml` file rendered by `TemplateRenderer`; inline assets as the bar does.'));
c.push(step('Wire the new objects in `DebugServiceProvider`, the only place that creates services.'));
c.push(step('Wrap runtime entry points in `try/catch (Throwable)` so debug code cannot break a page.'));
c.push(step('Add tests in the matching `tests/` folder and run `composer test`, `composer analyse` and `composer format`.'));
c.push(note('CI runs the tests with the lowest and the newest allowed versions of every dependency. Raise a constraint in composer.json when you rely on a newer API.'));

const doc = new Document({
  creator: 'Juksgraphic', title: 'flightphp-debug architecture', description: 'Architecture of juksgraphic/flightphp-debug',
  features: { updateFields: true },
  styles: {
    default: { document: { run: { font: FONT, size: 21, color: INK } } },
    paragraphStyles: [
      { id: 'Title', name: 'Title', basedOn: 'Normal', run: { font: FONT, size: 64, bold: true, color: ACCENT }, paragraph: { spacing: { before: 0, after: 120 }, keepNext: true } },
      { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 32, bold: true, color: ACCENT }, paragraph: { spacing: { before: 360, after: 140 }, keepNext: true, outlineLevel: 0 } },
      { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 25, bold: true, color: '2B4A73' }, paragraph: { spacing: { before: 260, after: 100 }, keepNext: true, outlineLevel: 1 } },
      { id: 'Heading3', name: 'Heading 3', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 22, bold: true, color: INK }, paragraph: { spacing: { before: 200, after: 80 }, keepNext: true, outlineLevel: 2 } },
    ],
  },
  numbering: {
    config: [
      { reference: 'bullets', levels: [{ level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 400, hanging: 260 } } } }, { level: 1, format: LevelFormat.BULLET, text: '–', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 800, hanging: 260 } } } }] },
      { reference: 'steps', levels: [{ level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 400, hanging: 300 } } } }] },
    ],
  },
  sections: [{
    properties: { page: { size: { width: 11906, height: 16838 }, margin: { top: 1440, bottom: 1440, left: 1440, right: 1440 } }, titlePage: true },
    headers: { default: new Header({ children: [new Paragraph({ alignment: AlignmentType.RIGHT, children: [new TextRun({ text: 'flightphp-debug · Architecture', size: 17, color: MUTED })] })] }) },
    footers: { default: new Footer({ children: [new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ children: [PageNumber.CURRENT], size: 17, color: MUTED })] })] }) },
    children: c,
  }],
});
Packer.toBuffer(doc).then((b) => { fs.writeFileSync(OUT, b); console.log('written', OUT, b.length); });
