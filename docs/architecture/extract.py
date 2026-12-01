"""Extract class dependencies and package stats.

Scans src/, templates/, assets/ and tests/, then writes
build/deps.json and build/stats.json for diagrams.py and build.js.
Standard library only (Python 3.9+).
"""

import datetime
import json
import os
import re
import subprocess

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.abspath(os.path.join(HERE, "..", ".."))
SRC = os.path.join(ROOT, "src")
BUILD = os.path.join(HERE, "build")

EXTERNAL = re.compile(r"^use ((?:Tracy|flight|Illuminate)\\[\w\\]+);", re.M)


def strip_comments(code):
    """Remove PHP comments so docblocks do not count."""
    code = re.sub(r"/\*.*?\*/", "", code, flags=re.S)
    return re.sub(r"//.*", "", code)


def scan_classes():
    """Map class name to module, path and source."""
    classes = {}
    for root, _, files in os.walk(SRC):
        for name in sorted(files):
            if not name.endswith(".php"):
                continue
            full = os.path.join(root, name)
            rel = os.path.relpath(full, SRC)
            module = os.path.dirname(rel) or "Core"
            with open(full, encoding="utf-8") as handle:
                source = handle.read()
            classes[name[:-4]] = {"module": module, "path": "src/" + rel, "source": source}
    return classes


def dependencies(classes):
    """Internal and external dependencies, plus reverse links."""
    result = {}
    for name, info in classes.items():
        code = strip_comments(info["source"])
        deps = sorted(
            other for other in classes
            if other != name and re.search(r"\b" + other + r"\b", code)
        )
        result[name] = {
            "module": info["module"],
            "path": info["path"],
            "deps": deps,
            "ext": sorted(set(EXTERNAL.findall(info["source"]))),
        }
    for name in result:
        result[name]["usedBy"] = sorted(o for o in result if name in result[o]["deps"])
    return result


def count_files(folder, extensions):
    """Count files with given extensions."""
    path = os.path.join(ROOT, folder)
    return sum(
        1 for _, _, files in os.walk(path) for f in files if f.endswith(extensions)
    )


def count_tests():
    """PHPUnit's own count, or test methods without vendor/."""
    phpunit = os.path.join(ROOT, "vendor", "bin", "phpunit")
    if os.path.exists(phpunit):
        try:
            out = subprocess.run(
                [phpunit, "--list-tests"], cwd=ROOT, capture_output=True, text=True, check=True,
            )
            return len(re.findall(r"^ - ", out.stdout, re.M)), "PHPUnit tests"
        except (OSError, subprocess.CalledProcessError):
            pass
    total = 0
    for root, _, files in os.walk(os.path.join(ROOT, "tests")):
        for name in files:
            if name.endswith(".php"):
                with open(os.path.join(root, name), encoding="utf-8") as handle:
                    total += len(re.findall(r"#\[Test\]", handle.read()))
    return total, "PHPUnit test methods"


def version():
    """Latest tag plus commits since, or 'dev'."""
    try:
        out = subprocess.run(
            ["git", "describe", "--tags", "--always"],
            cwd=ROOT, capture_output=True, text=True, check=True,
        )
        return out.stdout.strip()
    except (OSError, subprocess.CalledProcessError):
        return "dev"


def main():
    os.makedirs(BUILD, exist_ok=True)
    deps = dependencies(scan_classes())
    today = datetime.date.today()
    tests, tests_label = count_tests()
    stats = {
        "version": version(),
        "date": "{} {}, {}".format(today.strftime("%B"), today.day, today.year),
        "classes": len(deps),
        "namespaces": len({d["module"] for d in deps.values()}),
        "templates": count_files("templates", (".phtml",)),
        "assets": count_files("assets", (".css", ".js")),
        "tests": tests,
        "testsLabel": tests_label,
    }
    with open(os.path.join(BUILD, "deps.json"), "w", encoding="utf-8") as handle:
        json.dump(deps, handle, indent=1)
    with open(os.path.join(BUILD, "stats.json"), "w", encoding="utf-8") as handle:
        json.dump(stats, handle, indent=1)
    print("extract: {classes} classes, {templates} templates, {assets} assets, {tests} tests ({version})".format(**stats))


if __name__ == "__main__":
    main()
