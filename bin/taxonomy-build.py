#!/usr/bin/env python3
"""Build a compact, pre-processed Google product taxonomy JSON from an official file.

Input: an official Google ``taxonomy-with-ids.<locale>.txt`` file (header
``# Google_Product_Taxonomy_Version: YYYY-MM-DD``, then rows ``ID - Path``).
Output: one-line UTF-8 JSON ``{"version","locale","count","items"}`` where
``items[i] = [id, parent_id, leaf]`` in source order (parent_id 0 = top level).

Usage: python3 -I bin/taxonomy-build.py <in.txt> <locale> <out.json>

Stdlib only, no network. Deterministic: the same input always produces
byte-identical output. Nothing is written unless the whole input is valid.
Exit codes: 0 ok, 1 invalid input, 2 usage error.
"""
from __future__ import annotations

import datetime
import json
import re
import sys
import unicodedata
from pathlib import Path

LOCALES = ("ro-RO", "en-US")
SEPARATOR = " > "
HEADER_RE = re.compile(r"^# Google_Product_Taxonomy_Version: (\d{4})-(\d{2})-(\d{2})$")
ROW_RE = re.compile(r"^(0|[1-9][0-9]*) - (.+)$")


class TaxonomyError(Exception):
    """Raised when the source file does not match the expected Google format."""


def parse_source(raw: bytes) -> tuple[str, list[tuple[int, str]]]:
    """Validate the source bytes and return (version, [(id, full_path), ...])."""
    try:
        text = raw.decode("utf-8")
    except UnicodeDecodeError as exc:
        raise TaxonomyError("invalid_utf8") from exc
    if text.startswith("﻿"):
        text = text[1:]
    if "\r" in text:
        raise TaxonomyError("invalid_line_ending")

    lines = text.split("\n")
    if lines and lines[-1] == "":
        lines.pop()
    if not lines:
        raise TaxonomyError("invalid_header")

    header = HEADER_RE.match(lines[0])
    if header is None:
        raise TaxonomyError("invalid_header")
    year, month, day = (int(part) for part in header.groups())
    try:
        datetime.date(year, month, day)
    except ValueError as exc:
        raise TaxonomyError("invalid_header") from exc
    version = f"{year:04d}-{month:02d}-{day:02d}"

    rows: list[tuple[int, str]] = []
    seen_ids: set[int] = set()
    for line in lines[1:]:
        match = ROW_RE.match(line)
        if match is None:
            raise TaxonomyError("invalid_row")
        item_id = int(match.group(1))
        path = match.group(2)
        if item_id in seen_ids:
            raise TaxonomyError("duplicate_id")
        if path.strip() == "" or any(unicodedata.category(ch) == "Cc" for ch in path):
            raise TaxonomyError("invalid_path")
        seen_ids.add(item_id)
        rows.append((item_id, path))
    return version, rows


def build_items(rows: list[tuple[int, str]]) -> list[list[object]]:
    """Turn full paths into [id, parent_id, leaf]; a parent must appear before its child."""
    id_by_path: dict[str, int] = {}
    items: list[list[object]] = []
    for item_id, path in rows:
        segments = path.split(SEPARATOR)
        if any(segment.strip() == "" for segment in segments):
            raise TaxonomyError("empty_segment")
        if path in id_by_path:
            raise TaxonomyError("duplicate_path")
        if len(segments) == 1:
            parent_id = 0
        else:
            parent_path = SEPARATOR.join(segments[:-1])
            if parent_path not in id_by_path:
                raise TaxonomyError("parent_missing_or_after_child")
            parent_id = id_by_path[parent_path]
        id_by_path[path] = item_id
        items.append([item_id, parent_id, segments[-1]])
    return items


def main(argv: list[str]) -> int:
    if len(argv) != 4:
        print("usage: taxonomy-build.py <in.txt> <locale> <out.json>", file=sys.stderr)
        return 2
    in_path, locale, out_path = Path(argv[1]), argv[2], Path(argv[3])
    if locale not in LOCALES:
        print(f"FAIL locale must be one of: {', '.join(LOCALES)}", file=sys.stderr)
        return 2

    try:
        version, rows = parse_source(in_path.read_bytes())
        items = build_items(rows)
    except (OSError, TaxonomyError) as exc:
        print(f"FAIL {exc}", file=sys.stderr)
        return 1

    payload = {"version": version, "locale": locale, "count": len(items), "items": items}
    encoded = json.dumps(payload, ensure_ascii=False, separators=(",", ":")) + "\n"
    out_path.write_bytes(encoded.encode("utf-8"))
    print(f"OK {out_path} ({len(items)} items)")
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
