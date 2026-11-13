#!/usr/bin/env python3
"""Adcelerum Commerce Hub contrast validator for the DESIGN-v3 token layer.

Reads `assets/css/adc-hub-tokens.css` (override with --file), takes the
`.adc-hub{…}` block as the LIGHT theme and the `.adc-hub[data-theme="dark"]{…}`
block as the DARK theme, resolves every `--adc-*` value (including `var()`
chains and inheriting dark values from light) and checks WCAG 2.x contrast
ratios (DESIGN-v3 §10: 4.5:1 text, 3:1 large text/controls).

Checks, per theme (25 required pairs):
  text, text-muted, link, success, danger, warning   vs surface, surface-subtle, bg   4.5
  text, text-muted                                   vs kpi-bg, selected-bg           4.5
  action-text                                        vs action-bg                     4.5
  focus                                              vs surface                       3.0
  border-control vs surface (falls back to border-strong when the token layer has
  no --adc-border-control)                                                            3.0

Extra rows printed as INFO and never failing: `border-strong` and `border` against
`surface` at 3.0. They are hairlines/dividers, not control boundaries (WCAG 2.2
1.4.11 applies to the control boundary, which the shipped token layer names
`--adc-border-control`); a FAIL/ratio there is reported for visibility only.

Usage
  python3 bin/check-contrast.py                 # assets/css/adc-hub-tokens.css
  python3 bin/check-contrast.py --file <path>   # explicit token file
  python3 bin/check-contrast.py --verbose       # print passing rows too
Exit codes: 0 all pairs pass, 1 any fail (or token missing/unparseable), 2 usage.
"""

from __future__ import annotations

import argparse
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
DEFAULT_FILE = ROOT / "assets" / "css" / "adc-hub-tokens.css"

TEXT_MIN = 4.5
UI_MIN = 3.0

TEXT_CHECKS = ("text", "text-muted", "link", "success", "danger", "warning")
SURFACES = ("surface", "surface-subtle", "bg")
EXTRA_TEXT_CHECKS = (("text", ("kpi-bg", "selected-bg")), ("text-muted", ("kpi-bg", "selected-bg")))

COMMENT_RE = re.compile(r"/\*.*?\*/", re.S)
RULE_RE = re.compile(r"([^{}]+)\{([^{}]*)\}", re.S)
VAR_RE = re.compile(r"(--[\w-]+)\s*:\s*([^;]+)")
VAR_REF_RE = re.compile(r"var\(\s*(--[\w-]+)(?:\s*,\s*([^)]+))?\)")
HEX_RE = re.compile(r"^#([0-9a-fA-F]{3,8})$")
FUNC_RE = re.compile(r"^rgba?\(\s*([^)]+)\)$", re.I)
HSL_RE = re.compile(r"^hsla?\(\s*([^)]+)\)$", re.I)


# --------------------------------------------------------------------------- #
# Token layer parsing
# --------------------------------------------------------------------------- #
def parse_blocks(text: str) -> tuple[dict[str, str], dict[str, str], str, str]:
    """Return (light vars, dark vars, light selector, dark selector)."""
    light: dict[str, str] = {}
    dark: dict[str, str] = {}
    light_sel = ""
    dark_sel = ""
    stripped = COMMENT_RE.sub(lambda m: " " * len(m.group(0)), text)
    for selector, body in RULE_RE.findall(stripped):
        sel = " ".join(selector.split())
        is_dark = "data-theme" in sel and "dark" in sel.lower()
        is_light = not is_dark and ".adc-hub" in sel
        if not (is_dark or is_light):
            continue
        target = dark if is_dark else light
        for name, value in VAR_RE.findall(body):
            target.setdefault(name, " ".join(value.split()))
        if is_dark and not dark_sel:
            dark_sel = sel
        elif is_light and not light_sel:
            light_sel = sel
    return light, dark, light_sel, dark_sel


def raw_value(name: str, theme: str, light: dict[str, str], dark: dict[str, str], depth: int = 0) -> str | None:
    """Resolve a token to a concrete value string (light fallback for dark)."""
    if depth > 8:
        return None
    key = name if name.startswith("--") else "--adc-" + name
    if theme == "dark" and key in dark:
        return dark[key]
    if key in light:
        return light[key]
    if key in dark:
        return dark[key]
    return None


def resolve(name: str, theme: str, light: dict[str, str], dark: dict[str, str], depth: int = 0) -> str | None:
    value = raw_value(name, theme, light, dark, depth)
    if value is None:
        return None
    match = VAR_REF_RE.fullmatch(value.strip())
    if match:
        inner = resolve(match.group(1), theme, light, dark, depth + 1)
        if inner is None:
            return match.group(2).strip() if match.group(2) else None
        return inner
    return value.strip()


# --------------------------------------------------------------------------- #
# Colour maths (WCAG 2.x relative luminance / contrast ratio)
# --------------------------------------------------------------------------- #
def parse_color(value: str) -> tuple[float, float, float, float] | None:
    text = value.strip()
    hex_match = HEX_RE.match(text)
    if hex_match:
        digits = hex_match.group(1)
        if len(digits) in (3, 4):
            digits = "".join(c * 2 for c in digits)
        if len(digits) == 6:
            digits += "ff"
        if len(digits) != 8:
            return None
        r, g, b, a = (int(digits[i:i + 2], 16) / 255.0 for i in (0, 2, 4, 6))
        return r, g, b, a
    func_match = FUNC_RE.match(text)
    if func_match:
        parts = [p.strip() for p in re.split(r"[,\s/]+", func_match.group(1)) if p.strip()]
        if len(parts) < 3:
            return None
        channels: list[float] = []
        for part in parts[:3]:
            if part.endswith("%"):
                channels.append(float(part[:-1]) / 100.0)
            else:
                channels.append(float(part) / 255.0)
        alpha = 1.0
        if len(parts) > 3:
            last = parts[3]
            alpha = float(last[:-1]) / 100.0 if last.endswith("%") else float(last)
        return channels[0], channels[1], channels[2], alpha
    hsl_match = HSL_RE.match(text)
    if hsl_match:
        parts = [p.strip() for p in re.split(r"[,\s/]+", hsl_match.group(1)) if p.strip()]
        if len(parts) < 3:
            return None
        hue = float(parts[0].replace("deg", "")) % 360.0
        sat = float(parts[1].rstrip("%")) / 100.0
        light = float(parts[2].rstrip("%")) / 100.0
        r, g, b = hsl_to_rgb(hue, sat, light)
        alpha = 1.0
        if len(parts) > 3:
            alpha = float(parts[3].rstrip("%")) / 100.0 if parts[3].endswith("%") else float(parts[3])
        return r, g, b, alpha
    return None


def hsl_to_rgb(hue: float, sat: float, light: float) -> tuple[float, float, float]:
    c = (1 - abs(2 * light - 1)) * sat
    x = c * (1 - abs((hue / 60.0) % 2 - 1))
    m = light - c / 2
    sector = int(hue // 60) % 6
    table = ((c, x, 0.0), (x, c, 0.0), (0.0, c, x), (0.0, x, c), (x, 0.0, c), (c, 0.0, x))
    r, g, b = table[sector]
    return r + m, g + m, b + m


def blend(fg: tuple[float, float, float, float], bg: tuple[float, float, float, float]) -> tuple[float, float, float]:
    """Composite fg over an opaque bg (bg itself flushed against white if translucent)."""
    bg_r, bg_g, bg_b = _opaque(bg)
    a = fg[3]
    return (
        fg[0] * a + bg_r * (1 - a),
        fg[1] * a + bg_g * (1 - a),
        fg[2] * a + bg_b * (1 - a),
    )


def _opaque(color: tuple[float, float, float, float]) -> tuple[float, float, float]:
    r, g, b, a = color
    if a >= 1.0:
        return r, g, b
    return r * a + (1 - a), g * a + (1 - a), b * a + (1 - a)


def luminance(rgb: tuple[float, float, float]) -> float:
    def channel(c: float) -> float:
        return c / 12.92 if c <= 0.03928 else ((c + 0.055) / 1.055) ** 2.4

    r, g, b = (channel(c) for c in rgb)
    return 0.2126 * r + 0.7152 * g + 0.0722 * b


def contrast_ratio(fg: tuple[float, float, float, float], bg: tuple[float, float, float, float]) -> float:
    fg_rgb = blend(fg, bg)
    bg_rgb = _opaque(bg)
    l1, l2 = luminance(fg_rgb), luminance(bg_rgb)
    if l1 < l2:
        l1, l2 = l2, l1
    return (l1 + 0.05) / (l2 + 0.05)


# --------------------------------------------------------------------------- #
# Main
# --------------------------------------------------------------------------- #
def build_checks(light: dict[str, str], dark: dict[str, str]) -> list[tuple[str, str, str, float, bool]]:
    """Return (foreground, background, label, min ratio, required) checks."""
    checks: list[tuple[str, str, str, float, bool]] = []
    for fg in TEXT_CHECKS:
        for bg in SURFACES:
            checks.append((fg, bg, f"vs {bg}", TEXT_MIN, True))
    for fg, bgs in EXTRA_TEXT_CHECKS:
        for bg in bgs:
            checks.append((fg, bg, f"vs {bg}", TEXT_MIN, True))
    checks.append(("action-text", "action-bg", "button label", TEXT_MIN, True))
    checks.append(("focus", "surface", "focus ring", UI_MIN, True))
    border_fg = "border-control" if ("--adc-border-control" in light or "--adc-border-control" in dark) else "border-strong"
    checks.append((border_fg, "surface", "control boundary", UI_MIN, True))
    for info in ("border-strong", "border"):
        key = "--adc-" + info
        if info != border_fg and (key in light or key in dark):
            checks.append((info, "surface", "hairline (info)", UI_MIN, False))
    return checks


def main(argv: list[str]) -> int:
    parser = argparse.ArgumentParser(
        prog="check-contrast.py",
        description="Validate DESIGN-v3 token contrast ratios (light + dark).",
    )
    parser.add_argument("--file", default=None, help="token file (default assets/css/adc-hub-tokens.css)")
    parser.add_argument("--verbose", action="store_true", help="also print passing rows")
    args = parser.parse_args(argv)

    path = Path(args.file).resolve() if args.file else DEFAULT_FILE
    if not path.is_file():
        print(f"FAIL token file not found: {path}")
        print("      (create assets/css/adc-hub-tokens.css from DESIGN-v3 §3 first)")
        return 1
    text = path.read_text(encoding="utf-8", errors="replace")
    light, dark, light_sel, dark_sel = parse_blocks(text)
    if not light:
        print(f"FAIL no `.adc-hub{{…}}` token block found in {path}")
        return 1
    if not dark:
        print(f"NOTE no dark block in {path}: dark resolves entirely from light")

    try:
        shown = path.relative_to(ROOT).as_posix()
    except ValueError:
        shown = str(path)
    print(f"Contrast validation — {shown}")
    print(f"  light: {light_sel or '(none)'}  ({len(light)} tokens)")
    print(f"  dark : {dark_sel or '(none)'}  ({len(dark)} tokens, missing keys inherit light)")

    checks = build_checks(light, dark)
    header = f"{'theme':5} {'foreground':15} {'background':15} {'ratio':>6} {'min':>4} {'result':>6}"
    print()
    print(header)
    print("-" * len(header))

    failures: list[str] = []
    missing_tokens: set[str] = set()
    theme_stats: dict[str, list[str]] = {}

    for theme in ("light", "dark"):
        stats = theme_stats.setdefault(theme, [])
        for fg, bg, label, minimum, required in checks:
            fg_value = resolve(fg, theme, light, dark)
            bg_value = resolve(bg, theme, light, dark)
            missing = [n for n, v in ((fg, fg_value), (bg, bg_value)) if v is None]
            if missing:
                for name in missing:
                    missing_tokens.add(name)
                print(f"{theme:5} {fg:15} {bg:15} {'—':>6} {minimum:>4} {'MISSING':>6}")
                if required:
                    failures.append(f"{theme}: {fg} on {bg} — unresolved token(s): {', '.join(missing)}")
                    stats.append("fail")
                continue
            fg_color = parse_color(fg_value) if fg_value is not None else None
            bg_color = parse_color(bg_value) if bg_value is not None else None
            if fg_color is None or bg_color is None:
                bad = fg if fg_color is None else bg
                print(f"{theme:5} {fg:15} {bg:15} {'—':>6} {minimum:>4} {'UNPARSED':>6}")
                if required:
                    failures.append(f"{theme}: {fg} on {bg} — cannot parse colour of {bad}")
                    stats.append("fail")
                continue
            ratio = contrast_ratio(fg_color, bg_color)
            ok = ratio >= minimum
            if required:
                stats.append("pass" if ok else "fail")
                if ok and not args.verbose:
                    continue
                print(f"{theme:5} {fg:15} {bg:15} {ratio:6.2f} {minimum:>4} {'PASS' if ok else 'FAIL':>6}")
                if not ok:
                    failures.append(
                        f"{theme}: {fg} ({fg_value}) on {bg} ({bg_value}) = {ratio:.2f}:1 < {minimum}:1"
                    )
                continue
            # informational row: always printed, never fails the run
            print(f"{theme:5} {fg:15} {bg:15} {ratio:6.2f} {minimum:>4} {'info':>6}")

    print("-" * len(header))
    required_total = sum(1 for *_, required in checks if required)
    for theme in ("light", "dark"):
        stats = theme_stats.get(theme, [])
        npass = stats.count("pass")
        nfail = stats.count("fail")
        print(f"{theme:5} {len(stats)}/{required_total} required checks: {npass} pass, {nfail} fail")

    if missing_tokens:
        print("\nmissing tokens: " + ", ".join(sorted(missing_tokens)))
    if failures:
        print(f"\nFAIL contrast: {len(failures)} failing pair(s)")
        for line in failures:
            print("  " + line)
        return 1
    print("\nPASS contrast: every pair meets WCAG 2.2 AA in both themes")
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main(sys.argv[1:]))
    except SystemExit:
        raise
    except Exception as exc:  # noqa: BLE001 - keep the validator self-explanatory
        print(f"FAIL check-contrast.py crashed: {exc}", file=sys.stderr)
        sys.exit(2)
