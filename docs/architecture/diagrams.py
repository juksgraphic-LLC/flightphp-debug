"""Render architecture diagrams with Graphviz.

Builds the module and class graphs from build/deps.json,
renders them and flows/*.dot to build/*.png.
Requires the `dot` command (Graphviz).
"""

import json
import os
import subprocess

HERE = os.path.dirname(os.path.abspath(__file__))
BUILD = os.path.join(HERE, "build")
FONT = 'fontname="Helvetica"'

# Module colors: (stroke, fill). Keep in sync with flows/*.dot.
COLORS = {
    "Provider": ("#1F3A5F", "#E8EEF6"),
    "Shared": ("#3D4F63", "#EEF1F4"),
    "Bar": ("#7A3E9D", "#F3EAF8"),
    "Database": ("#1E7A55", "#E6F4EE"),
    "Http": ("#B5651D", "#FBF0E4"),
    "Exception": ("#B23A3A", "#FBE9E9"),
    "Logs": ("#2B6CB0", "#E7F0FA"),
    "Tracy": ("#5A5A5A", "#F0F0F0"),
}
DESCRIPTIONS = {
    "Provider": "DebugServiceProvider (composition root)",
    "Shared": "DebugConfig · Redactor",
    "Bar": "JG debug bar (Alpine)",
    "Database": "Eloquent query log",
    "Http": "Request &amp; server data",
    "Exception": "Exception screen &amp; log page",
    "Logs": "Read-only log explorer",
    "Tracy": "Tracy panels &amp; templates",
}


def module_of(name, info):
    """Split root classes into Provider and Shared."""
    if name == "DebugServiceProvider":
        return "Provider"
    if info["module"] == "Core":
        return "Shared"
    return info["module"]


def modules_graph(deps):
    """Module-level graph with reference counts."""
    edges = {}
    for name, info in deps.items():
        for target in info["deps"]:
            pair = (module_of(name, info), module_of(target, deps[target]))
            if pair[0] != pair[1]:
                edges[pair] = edges.get(pair, 0) + 1

    lines = [
        'digraph G {rankdir=TB; dpi=200; nodesep=0.45; ranksep=0.65; bgcolor="white";',
        'node [shape=box style="rounded,filled" %s fontsize=13 margin="0.25,0.12"]; edge [%s fontsize=10 arrowsize=0.7];' % (FONT, FONT),
    ]
    for module, (stroke, fill) in COLORS.items():
        lines.append(
            '"%s" [label=<<b>%s</b><br/><font point-size="10">%s</font>> color="%s" fillcolor="%s" fontcolor="%s" penwidth=1.6];'
            % (module, module, DESCRIPTIONS.get(module, ""), stroke, fill, stroke)
        )
    lines += ['{rank=same; "Bar"; "Exception"; "Logs";}', '{rank=same; "Database"; "Http";}']
    for (source, target), count in sorted(edges.items()):
        color = COLORS[source][0]
        lines.append('"%s" -> "%s" [label=" %d" color="%s" fontcolor="%s"];' % (source, target, count, color, color))
    lines.append("}")
    return "\n".join(lines)


def classes_graph(deps):
    """Class-level graph clustered by module, provider excluded."""
    lines = [
        'digraph G {rankdir=LR; dpi=200; nodesep=0.18; ranksep=0.9; newrank=true; bgcolor="white";',
        'node [shape=box style="rounded,filled" %s fontsize=11 margin="0.15,0.06"]; edge [color="#8A8A8A" arrowsize=0.6 penwidth=0.9];' % FONT,
    ]
    for module, (stroke, fill) in COLORS.items():
        members = sorted(n for n, i in deps.items() if module_of(n, i) == module and module != "Provider")
        if not members:
            continue
        lines.append(
            'subgraph cluster_%s {label=<<b>%s</b>> %s fontsize=13 fontcolor="%s" color="%s" style="rounded" penwidth=1.4;'
            % (module, module, FONT, stroke, stroke)
        )
        for name in members:
            lines.append('"%s" [fillcolor="%s" color="%s" fontcolor="#222222"];' % (name, fill, stroke))
        lines.append("}")
    for name, info in sorted(deps.items()):
        if name == "DebugServiceProvider":
            continue
        color = COLORS[module_of(name, info)][0]
        for target in info["deps"]:
            lines.append('"%s" -> "%s" [color="%s80"];' % (name, target, color))
    lines.append("}")
    return "\n".join(lines)


def render(source, target):
    """Run Graphviz on one .dot file."""
    subprocess.run(["dot", "-Tpng", source, "-o", target], check=True)


def main():
    with open(os.path.join(BUILD, "deps.json"), encoding="utf-8") as handle:
        deps = json.load(handle)

    unknown = {module_of(n, i) for n, i in deps.items()} - set(COLORS)
    if unknown:
        raise SystemExit("diagrams: add a color for module(s): " + ", ".join(sorted(unknown)))

    for name, graph in (("modules", modules_graph(deps)), ("classes", classes_graph(deps))):
        dot_file = os.path.join(BUILD, name + ".dot")
        with open(dot_file, "w", encoding="utf-8") as handle:
            handle.write(graph)
        render(dot_file, os.path.join(BUILD, name + ".png"))

    flows = os.path.join(HERE, "flows")
    for name in sorted(os.listdir(flows)):
        if name.endswith(".dot"):
            render(os.path.join(flows, name), os.path.join(BUILD, "flow-" + name[:-4] + ".png"))

    print("diagrams: rendered to build/")


if __name__ == "__main__":
    main()
