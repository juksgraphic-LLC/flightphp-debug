# Architecture document generator

Builds [`ARCHITECTURE.docx`](../../ARCHITECTURE.docx) from the current code: module and class
dependencies are extracted from `src/`, so the diagrams and tables never drift from the source.

## Requirements

- Python 3.9+ (standard library only)
- [Graphviz](https://graphviz.org) (`dot` command)
- Node.js 18+

## Regenerate

```bash
cd docs/architecture
npm install        # once
npm run build      # writes ../../ARCHITECTURE.docx
```

Or from the package root: `composer docs`.

## Pipeline

| Step | File | Output |
|---|---|---|
| 1. Extract | `extract.py` | `build/deps.json` (class dependencies), `build/stats.json` (counts, version) |
| 2. Diagrams | `diagrams.py` + `flows/*.dot` | `build/modules.png`, `build/classes.png`, `build/flow-*.png` |
| 3. Document | `build.js` | `ARCHITECTURE.docx` |

`build/` and `node_modules/` are not committed.

## When the code changes

- **New or deleted class**: add or remove its entry in `ROLE` (`build.js`). The build stops and names
  the class until you do.
- **New namespace**: add its color and description in `diagrams.py` (`COLORS`, `DESCRIPTIONS`) and a
  row in `MODULES` and `SECTIONS` (`build.js`).
- **Runtime flow changed**: edit `flows/request.dot` or `flows/exception.dot`.
- **Prose** (rules, hooks, security, configuration): edit the matching section in `build.js`.

Commit the regenerated `ARCHITECTURE.docx` with the code change it documents.
