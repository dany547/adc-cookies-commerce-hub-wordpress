#!/usr/bin/env python3
"""Adcelerum Commerce Hub design lint gate (DESIGN-v3 §3 tokens + §12 consistency).

Rules applied to every declaration found in the scanned CSS
(`assets/css/*.css`, comments stripped so line numbers stay valid):

  color-literal  hex / rgb() / hsl() literals outside the token files.
                 ALLOWED inside custom-property definitions (`--adc-*: #fff`)
                 because the token layer is the single place colours may live.
  accent-border  `border-left` / `border-right` (also `border-inline-start` /
                 `border-inline-end` and their `-width` / `-color` long hands)
                 with a width >= 2px, or with an explicit colour literal.
                 A 1px border driven by a token or a var() colour is not
                 flagged (neutral separator).
  box-shadow     any value other than `none`.
  gradient       `linear-gradient(` / `radial-gradient(` / `conic-gradient(`
                 (and `repeating-*`).
  important      `!important` anywhere in a value.
  font-family    anything but the system-ui stack, a monospace stack,
                 `inherit` or a single `var(--…)` reference.
  radius         `border-radius` (and per-corner long hands) with any part
                 outside {0, 50%, 999px, var(--adc-radius-control),
                 var(--adc-radius-container), inherit}.
  uppercase      `text-transform: uppercase`.

Modes
  default (report)   every file is scanned, a per-file count table is printed
                     and the exit code is 0 — the current tree is expected to
                     violate the rules heavily until modules are migrated.
  enforce            only files listed in bin/lint-design-migrated.txt are
                     enforced (one repo-relative path per line, `#` comments);
                     missing files are skipped with a note so the gate can run
                     before migration finishes. Exit 1 on any violation,
                     printing `path:line  rule  value`.
  --all              enforce every scanned file (strictest mode).
  JS colour literals are reported (report mode only) for inline CSS inside
  `assets/js/*.js`; they are never enforced.

Usage
  python3 bin/lint-design.py                 # report (exit 0)
  python3 bin/lint-design.py --enforce       # gate the migrated list (exit 1 on hits)
  python3 bin/lint-design.py --all           # gate every file
  python3 bin/lint-design.py --list <path>   # alternate migrated list
  python3 bin/lint-design.py --no-js         # skip the inline-JS colour report
Exit codes: 0 pass, 1 violations in enforce mode, 2 usage error.
"""

from __future__ import annotations

import argparse
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent

RULES = (
    "color-literal",
    "accent-border",
    "box-shadow",
    "gradient",
    "important",
    "font-family",
    "radius",
    "uppercase",
)

HEX_RE = re.compile(r"#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{4}|[0-9a-fA-F]{3})(?![0-9a-zA-Z_-])")
FUNC_COLOR_RE = re.compile(r"\b(?:rgba?|hsla?)\(")
GRADIENT_RE = re.compile(r"\b(?:repeating-)?(?:linear|radial|conic)-gradient\(")
IMPORTANT_RE = re.compile(r"!\s*important")
PX_RE = re.compile(r"(-?\d+(?:\.\d+)?)px\b")

SYSTEM_STACK = {"system-ui", "-apple-system", "blinkmacsystemfont", "segoe ui", "sans-serif"}
MONO_STACK = {
    "ui-monospace",
    "sfmono-regular",
    "sf mono",
    "menlo",
    "monaco",
    "consolas",
    "liberation mono",
    "courier new",
    "roboto mono",
    "dejavu sans mono",
    "source code pro",
    "monospace",
}
ALLOWED_RADII = {
    "0",
    "50%",
    "999px",
    "var(--adc-radius-control)",
    "var(--adc-radius-container)",
    "inherit",
}
NEUTRAL_COLOR_WORDS = {
    "none",
    "transparent",
    "currentcolor",
    "inherit",
    "initial",
    "unset",
    "revert",
    "solid",
    "dashed",
    "dotted",
    "double",
    "groove",
    "ridge",
    "inset",
    "outset",
    "hidden",
}
SIDE_SHORTHANDS = {
    "border-left",
    "border-right",
    "border-inline-start",
    "border-inline-end",
}
SIDE_LONGHAND_RE = re.compile(r"^border-(?:left|right|inline-start|inline-end)-(?:width|color)$")
SHADOW_PROPS = {"box-shadow", "-webkit-box-shadow", "-moz-box-shadow"}
COLOR_NAME_RE = re.compile(
    r"^(?:aliceblue|antiquewhite|aqua|aquamarine|azure|beige|bisque|black|blanchedalmond|blue|"
    r"blueviolet|brown|burlywood|cadetblue|chartreuse|chocolate|coral|cornflowerblue|cornsilk|"
    r"crimson|cyan|darkblue|darkcyan|darkgoldenrod|darkgray|darkgreen|darkgrey|darkkhaki|"
    r"darkmagenta|darkolivegreen|darkorange|darkorchid|darkred|darksalmon|darkseagreen|"
    r"darkslateblue|darkslategray|darkslategrey|darkturquoise|darkviolet|deeppink|deepskyblue|"
    r"dimgray|dimgrey|dodgerblue|firebrick|floralwhite|forestgreen|fuchsia|gainsboro|ghostwhite|"
    r"gold|goldenrod|gray|green|greenyellow|grey|honeydew|hotpink|indianred|indigo|ivory|khaki|"
    r"lavender|lavenderblush|lawngreen|lemonchiffon|lightblue|lightcoral|lightcyan|"
    r"lightgoldenrodyellow|lightgray|lightgreen|lightgrey|lightpink|lightsalmon|lightseagreen|"
    r"lightskyblue|lightslategray|lightslategrey|lightsteelblue|lightyellow|lime|limegreen|"
    r"linen|magenta|maroon|mediumaquamarine|mediumblue|mediumorchid|mediumpurple|mediumseagreen|"
    r"mediumslateblue|mediumspringgreen|mediumturquoise|mediumvioletred|midnightblue|mintcream|"
    r"mistyrose|moccasin|navajowhite|navy|oldlace|olive|olivedrab|orange|orangered|orchid|"
    r"palegoldenrod|palegreen|paleturquoise|palevioletred|papayawhip|peachpuff|peru|pink|plum|"
    r"powderblue|purple|rebeccapurple|red|rosybrown|royalblue|saddlebrown|salmon|sandybrown|"
    r"seagreen|seashell|sienna|silver|skyblue|slateblue|slategray|slategrey|snow|springgreen|"
    r"steelblue|tan|teal|thistle|tomato|turquoise|violet|wheat|white|whitesmoke|yellow|"
    r"yellowgreen)$"
)


# --------------------------------------------------------------------------- #
# Source handling
# --------------------------------------------------------------------------- #
def strip_comments(text: str) -> str:
    """Blank out /* … */ while preserving every newline (line numbers stay valid)."""
    out: list[str] = []
    i = 0
    n = len(text)
    while i < n:
        if text[i] == "/" and i + 1 < n and text[i + 1] == "*":
            end = text.find("*/", i + 2)
            end = n if end < 0 else end + 2
            out.append("".join("\n" if c == "\n" else " " for c in text[i:end]))
            i = end
        elif text[i] in "\"'":
            quote = text[i]
            j = i + 1
            while j < n:
                if text[j] == "\\":
                    j += 2
                    continue
                if text[j] == quote:
                    j += 1
                    break
                j += 1
            out.append(text[i:j])
            i = j
        else:
            out.append(text[i])
            i += 1
    return "".join(out)


def line_at(text: str, offset: int) -> int:
    return text.count("\n", 0, offset) + 1


def declaration_spans(css: str) -> list[tuple[int, int]]:
    """Return (start, end) offsets of every declaration inside a block body."""
    spans: list[tuple[int, int]] = []
    i = 0
    n = len(css)
    depth = 0
    seg_start = 0
    while i < n:
        ch = css[i]
        if ch in "\"'":
            j = i + 1
            while j < n:
                if css[j] == "\\":
                    j += 2
                    continue
                if css[j] == ch:
                    j += 1
                    break
                j += 1
            i = j
            continue
        if ch == "{":
            depth += 1
            seg_start = i + 1
        elif ch == "}":
            if depth >= 1:
                spans.append((seg_start, i))
            depth = max(0, depth - 1)
            seg_start = i + 1
        elif ch == ";" and depth >= 1:
            spans.append((seg_start, i))
            seg_start = i + 1
        i += 1
    return spans


def split_declaration(segment: str) -> tuple[str, str] | None:
    """Split `prop: value` on the first colon outside parentheses/brackets."""
    paren = 0
    bracket = 0
    for idx, ch in enumerate(segment):
        if ch == "(":
            paren += 1
        elif ch == ")":
            paren = max(0, paren - 1)
        elif ch == "[":
            bracket += 1
        elif ch == "]":
            bracket = max(0, bracket - 1)
        elif ch == ":" and paren == 0 and bracket == 0:
            prop = segment[:idx].strip()
            value = segment[idx + 1:].strip()
            if not prop or not value:
                return None
            if not re.fullmatch(r"-{0,2}[A-Za-z][-A-Za-z0-9]*", prop):
                return None
            return prop, value
    return None


# --------------------------------------------------------------------------- #
# Rule checks
# --------------------------------------------------------------------------- #
def font_family_ok(value: str) -> bool:
    raw = value.strip().lower()
    if raw in {"inherit", "initial", "unset", "revert"}:
        return True
    if re.fullmatch(r"var\(\s*--[\w-]+\s*\)", raw):
        return True
    parts = [re.sub(r"\s+", " ", p.strip().strip("\"'").strip()) for p in raw.split(",")]
    parts = [p for p in parts if p]
    if not parts:
        return False
    families = set(parts)
    if parts[-1] == "sans-serif" and families <= SYSTEM_STACK:
        return True
    if parts[-1] == "monospace" and families <= MONO_STACK:
        return True
    return False


def radius_ok(value: str) -> bool:
    raw = re.sub(r"\s+", " ", value.strip().lower())
    if raw in ALLOWED_RADII:
        return True
    parts = [p for p in raw.split(" ") if p]
    if not parts:
        return False
    return all(_radius_part_ok(p) for p in parts)


def _radius_part_ok(part: str) -> bool:
    if part in ALLOWED_RADII:
        return True
    return part == "0px"


def accent_border_rule(prop: str, value: str) -> bool:
    raw = value.strip().lower()
    if raw in {"none", "0", "0px"}:
        return False
    if SIDE_LONGHAND_RE.match(prop):
        if prop.endswith("-width"):
            m = PX_RE.search(raw)
            return bool(m and float(m.group(1)) >= 2)
        # border-*-color long hand: only explicit literals are violations
        return _has_color_literal(raw)
    # shorthand: width token or explicit colour token
    for token in re.split(r"\s+", raw):
        if not token:
            continue
        m = PX_RE.fullmatch(token)
        if m and float(m.group(1)) >= 2:
            return True
        if token in {"medium", "thick"}:
            return True
    return _has_color_literal(raw)


def _has_color_literal(raw: str) -> bool:
    """Explicit colour only: hex, rgb()/hsl(), or a CSS colour keyword."""
    if HEX_RE.search(raw) or FUNC_COLOR_RE.search(raw):
        return True
    for token in re.split(r"[\s,]+", raw):
        if not token or token.startswith("var(") or token.startswith("--"):
            continue
        if token in NEUTRAL_COLOR_WORDS:
            continue
        if COLOR_NAME_RE.match(token.strip("()")):
            return True
    return False


def check_declaration(prop: str, value: str) -> list[str]:
    hits: list[str] = []
    p = prop.strip().lower()
    v = value.strip()
    low = v.lower()
    is_custom_property = p.startswith("--")

    if not is_custom_property and (HEX_RE.search(v) or FUNC_COLOR_RE.search(low)):
        hits.append("color-literal")
    if p in SIDE_SHORTHANDS or SIDE_LONGHAND_RE.match(p):
        if accent_border_rule(p, v):
            hits.append("accent-border")
    if p in SHADOW_PROPS and low not in {"none", ""}:
        hits.append("box-shadow")
    if GRADIENT_RE.search(low):
        hits.append("gradient")
    if IMPORTANT_RE.search(low):
        hits.append("important")
    if p == "font-family" and not font_family_ok(v):
        hits.append("font-family")
    if p == "border-radius" or re.fullmatch(r"border-(?:top|bottom)-(?:left|right)-radius", p):
        if not radius_ok(v):
            hits.append("radius")
    if p == "text-transform" and low == "uppercase":
        hits.append("uppercase")
    return hits


def lint_css(path: Path, token_paths: set[Path]) -> tuple[dict[str, int], list[tuple[int, str, str]]]:
    """Return (per-rule counts + hex/func breakdown, [(line, rule, value)])."""
    counts = {rule: 0 for rule in RULES}
    counts["hex"] = 0
    counts["func"] = 0
    findings: list[tuple[int, str, str]] = []
    try:
        raw = path.read_text(encoding="utf-8", errors="replace")
    except OSError as exc:
        raise SystemExit(f"FAIL cannot read {path}: {exc}") from exc
    is_token_file = path.resolve() in token_paths
    css = strip_comments(raw)
    for start, end in declaration_spans(css):
        parsed = split_declaration(css[start:end])
        if parsed is None:
            continue
        prop, value = parsed
        rules = check_declaration(prop, value)
        if is_token_file:
            # Only the token layer may carry raw colours; the rest still applies.
            rules = [r for r in rules if r != "color-literal"]
        if not rules:
            continue
        offset = start + (len(css[start:end]) - len(css[start:end].lstrip()))
        line = line_at(css, offset)
        shown = prop + ": " + re.sub(r"\s+", " ", value)[:80]
        if "color-literal" in rules:
            counts["hex"] += len(HEX_RE.findall(value)) or 1
            counts["func"] += len(FUNC_COLOR_RE.findall(value.lower()))
        for rule in rules:
            counts[rule] += 1
            findings.append((line, rule, shown))
    return counts, findings


def js_color_counts(path: Path) -> int:
    try:
        text = path.read_text(encoding="utf-8", errors="replace")
    except OSError:
        return 0
    return len(HEX_RE.findall(text))


# --------------------------------------------------------------------------- #
# Entry points
# --------------------------------------------------------------------------- #
def read_migrated_list(list_path: Path) -> list[str]:
    if not list_path.exists():
        raise SystemExit(f"FAIL migrated list not found: {list_path}")
    entries: list[str] = []
    for raw in list_path.read_text(encoding="utf-8").splitlines():
        line = raw.split("#", 1)[0].strip()
        if not line:
            continue
        entries.append(line)
    return entries


def main(argv: list[str]) -> int:
    parser = argparse.ArgumentParser(
        prog="lint-design.py",
        description="DESIGN-v3 consistency gate for assets/css (report by default).",
    )
    parser.add_argument("--enforce", action="store_true", help="gate the migrated file list")
    parser.add_argument("--all", action="store_true", help="enforce every scanned CSS file")
    parser.add_argument("--list", default=None, help="alternate migrated list (default bin/lint-design-migrated.txt)")
    parser.add_argument("--no-js", action="store_true", help="skip the inline-JS colour report")
    parser.add_argument("--root", default=None, help="repository root (default: parent of bin/)")
    args = parser.parse_args(argv)

    root = Path(args.root).resolve() if args.root else ROOT
    css_dir = root / "assets" / "css"
    js_dir = root / "assets" / "js"
    token_paths = {(css_dir / "adc-hub-tokens.css").resolve()}
    files = sorted(css_dir.glob("*.css")) if css_dir.is_dir() else []
    if not files:
        print(f"NOTE no CSS files under {css_dir}")
    enforce = args.enforce or args.all

    if not enforce:
        header = f"{'file':32} {'lines':>5} {'hex':>4} {'rgb/hsl':>7} {'border':>6} {'shadow':>6} {'grad':>4} {'!imp':>4} {'font':>4} {'radius':>6} {'upper':>5} {'total':>5}"
        print(f"Design lint report (mode: report) — {len(files)} file(s) under {css_dir}")
        print(header)
        print("-" * len(header))
        totals = {rule: 0 for rule in RULES}
        totals["hex"] = 0
        totals["func"] = 0
        grand = 0
        for path in files:
            counts, _ = lint_css(path, token_paths)
            try:
                lines = len(path.read_text(encoding="utf-8", errors="replace").splitlines())
            except OSError:
                lines = 0
            total = sum(counts[rule] for rule in RULES)
            grand += total
            for key in totals:
                totals[key] += counts[key]
            print(
                f"{path.name:32} {lines:>5} {counts['hex']:>4} {counts['func']:>7} "
                f"{counts['accent-border']:>6} {counts['box-shadow']:>6} {counts['gradient']:>4} "
                f"{counts['important']:>4} {counts['font-family']:>4} {counts['radius']:>6} "
                f"{counts['uppercase']:>5} {total:>5}"
            )
        print("-" * len(header))
        print(
            f"{'TOTAL':32} {'':>5} {totals['hex']:>4} {totals['func']:>7} "
            f"{totals['accent-border']:>6} {totals['box-shadow']:>6} {totals['gradient']:>4} "
            f"{totals['important']:>4} {totals['font-family']:>4} {totals['radius']:>6} "
            f"{totals['uppercase']:>5} {grand:>5}"
        )
        print("  note: hex + rgb()/hsl() both count under the color-literal rule; 'total' counts declarations")

        if not args.no_js and js_dir.is_dir():
            js_files = sorted(js_dir.glob("*.js"))
            js_hits = [(p.name, js_color_counts(p)) for p in js_files]
            js_total = sum(n for _, n in js_hits)
            print(f"\nInline CSS colour literals in assets/js (report only, {len(js_files)} file(s), {js_total} hit(s)):")
            for name, n in js_hits:
                if n:
                    print(f"  {name:32} {n:>4}")
        print(f"\nPASS report mode: {grand} violation(s) across {len(files)} file(s) reported, nothing enforced")
        return 0

    if args.all:
        targets = [(p.relative_to(root).as_posix(), p) for p in files]
        label = f"--all ({len(targets)} file(s))"
    else:
        list_path = Path(args.list).resolve() if args.list else root / "bin" / "lint-design-migrated.txt"
        entries = read_migrated_list(list_path)
        targets = [(entry, (root / entry)) for entry in entries]
        label = f"{list_path.relative_to(root) if list_path.is_relative_to(root) else list_path} ({len(entries)} entr(y/ies))"

    print(f"Design lint enforce — {label}")
    violations = 0
    checked = 0
    skipped: list[str] = []
    for rel, path in targets:
        if not path.is_file():
            skipped.append(rel)
            print(f"SKIP {rel} (missing)")
            continue
        checked += 1
        _, findings = lint_css(path, token_paths)
        for line, rule, value in findings:
            violations += 1
            print(f"{rel}:{line}  {rule}  {value}")
        if not findings:
            print(f"OK   {rel}")

    if violations:
        print(f"\nFAIL enforce: {violations} violation(s) in {checked} file(s) checked"
              + (f", {len(skipped)} skipped (missing)" if skipped else ""))
        return 1
    if not checked:
        print(f"\nPASS enforce: nothing to check, {len(skipped)} file(s) skipped (missing)")
        return 0
    print(f"PASS enforce: {checked} file(s) clean"
          + (f", {len(skipped)} skipped (missing: {', '.join(skipped)})" if skipped else ""))
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main(sys.argv[1:]))
    except SystemExit:
        raise
    except Exception as exc:  # noqa: BLE001 - keep the gate self-explanatory
        print(f"FAIL lint-design.py crashed: {exc}", file=sys.stderr)
        sys.exit(2)
