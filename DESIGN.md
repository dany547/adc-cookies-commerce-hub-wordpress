---
version: alpha
name: ADC Cookies & Commerce Hub — wp-admin
description: Branded WordPress admin console — light native canvas, navy instrument boxes, one deepened brand blue
colors:
  canvas: "#f0f0f1"
  surface: "#ffffff"
  surface-subtle: "#f6f7f7"
  surface-dark: "#162237"
  surface-dark-raised: "#1e293b"
  ink: "#1d2327"
  ink-soft: "#40464d"
  ink-muted: "#50575e"
  ink-on-dark: "#e6edf7"
  ink-muted-on-dark: "#9fb0c9"
  border: "#c3c4c7"
  border-soft: "#dcdcde"
  border-dark: "#2e3f5c"
  accent-primary: "#3b6ea5"
  accent-hover: "#2b5580"
  accent-tint: "#eef3fa"
  brand-blue: "#688cc8"
  highlight-orange: "#f96004"
  success: "#13522a"
  warning: "#7a5311"
  danger: "#8a2424"
  info: "#1d4f91"
  success-on-dark: "#6fcf97"
  warning-on-dark: "#f0c674"
  danger-on-dark: "#f2938c"
  info-on-dark: "#9fc3ef"
  link-on-dark: "#a5c1e4"
  chart-1: "#688cc8"
  chart-2: "#2dd4bf"
  chart-3: "#fbbf24"
  chart-4: "#a78bfa"
  chart-5: "#f96004"
typography:
  page-title:
    fontFamily: "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif"
    fontSize: "23px"
    fontWeight: 400
    lineHeight: 1.3
  box-title:
    fontFamily: "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif"
    fontSize: "14px"
    fontWeight: 600
    lineHeight: 1.4
  kpi-figure:
    fontFamily: "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif"
    fontSize: "24px"
    fontWeight: 600
    lineHeight: 1.2
  body:
    fontFamily: "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif"
    fontSize: "13px"
    fontWeight: 400
    lineHeight: 1.5
  label:
    fontFamily: "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif"
    fontSize: "13px"
    fontWeight: 600
    lineHeight: 1.4
  helper:
    fontFamily: "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif"
    fontSize: "12.5px"
    fontWeight: 400
    lineHeight: 1.5
rounded:
  control: "4px"
  box: "6px"
  pill: "999px"
spacing:
  1: "8px"
  2: "16px"
  3: "24px"
  4: "32px"
  5: "48px"
components:
  box-light:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.box}"
    padding: "24px"
  box-dark:
    backgroundColor: "{colors.surface-dark}"
    textColor: "{colors.ink-on-dark}"
    rounded: "{rounded.box}"
    padding: "24px"
  button-primary:
    backgroundColor: "{colors.accent-primary}"
    textColor: "#ffffff"
    rounded: "{rounded.control}"
    padding: "0 12px"
    height: "32px"
  button-secondary:
    backgroundColor: "{colors.surface-subtle}"
    textColor: "{colors.accent-primary}"
    rounded: "{rounded.control}"
    padding: "0 12px"
    height: "32px"
  segmented-active:
    backgroundColor: "{colors.accent-primary}"
    textColor: "#ffffff"
    rounded: "{rounded.control}"
    padding: "0 12px"
    height: "32px"
  kpi-tile:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.box}"
    padding: "16px"
---

# Design System: ADC Cookies & Commerce Hub — wp-admin

## 1. Overview

**Creative North Star: "The Instrument Panel"**

The admin module is a control room, not a report PDF. The canvas stays the native WordPress light gray — every control the owner knows (buttons, tables, notices, form fields, dashicons) must remain instantly recognisable. On top of that native base, the module earns its identity from **navy instrument boxes**: dark, quiet, textured panels that carry the key numbers and charts, alternating with white boxes that carry the working detail. The eye navigates by box, not by scrolling one endless card.

This exists because the current Dashboard reads as AI slop: 28 hairline-separated panels inside one white card, settings interleaved with reports, everything at the same weight. The cure is a box layout with a strict rhythm — one idea per box, boxes grouped into rows, light next to dark, dark reserved for what matters.

Brand comes from Adcelerum (orange `#f96004`, blue `#688cc8`, navy `#162237`/`#1e293b`), adapted for a dense task surface: the marketing-site Oswald/pixel-font/pill-CTA language does **not** cross over. Inside wp-admin the brand lives in the navy surfaces, the deepened action blue, the rare orange signal, and CSS-only graphic details — never in webfonts or imagery.

**Mode: Operate.** Scanability beats expression; brand survives in precision, not atmosphere.

**Key Characteristics:**
- Box layout: every element lives in a `box-light` or `box-dark`; the box, not a hairline, is the unit of hierarchy.
- Light/dark alternation as wayfinding: dark navy boxes hold the headline metrics and charts, symmetric beside light boxes holding the working data.
- Native WP controls with one unified skin: 4px radii, one accent, one focus ring, one 32px control height.
- Graphic richness from CSS only: dot texture, gradient hairlines, corner marks, chart glow, inset borders, dashicon markers. No images, no libraries.
- Romanian-first copy; every number in tabular numerals.

## 2. Colors

Two families: a **native light family** (WP grays, kept because the admin chrome is not ours to repaint) and a **brand dark family** (Adcelerum navy) for accent boxes. One blue does the interactive work everywhere.

### Primary
- **Accent Deep Blue** (`#3b6ea5`): the derived action color — primary buttons, active segments, links, focus rings, chart accents on light surfaces. Brand blue deepened until it passes AA on white.
- **Brand Blue** (`#688cc8`): identity color on **dark surfaces only** — links/labels on `#162237`, first chart series. Too light for text on white.
- **Highlight Orange** (`#f96004`): the brand signal. Graphic accent only on light boxes (corner marks, series 5, ≤10% of any box). On navy it may carry small text (5.09:1). Never a primary button here — that role belongs to deep blue so native WP expectations hold.

### Surface
- **Canvas** (`#f0f0f1`): wp-admin page background. Boxes sit on it directly.
- **Surface** (`#ffffff`): `box-light`, table headers aside, inputs.
- **Surface Subtle** (`#f6f7f7`): inactive segments, thead, save bar, code chips.
- **Surface Dark** (`#162237`): `box-dark` background. Never pure black.
- **Surface Dark Raised** (`#1e293b`): inset panels inside dark boxes (chart frames, sub-cells).

### Neutral / Ink
- **Ink** (`#1d2327`), **Ink Soft** (`#40464d`), **Ink Muted** (`#50575e` — absorbs the brand gray `#54595f`; one muted gray, not two).
- **Ink on Dark** (`#e6edf7` body, `#ffffff` KPI figures), **Muted on Dark** (`#9fb0c9`), **Link on Dark** (`#a5c1e4`).
- **Border** (`#c3c4c7`), **Border Soft** (`#dcdcde`), **Border Dark** (`#2e3f5c` — structural boundary on navy; decorative, carries no information by itself).

### Measured contrast (WCAG formula, computed)

| Foreground | Background | Ratio | Verdict |
|---|---|---|---|
| `#3b6ea5` accent | `#ffffff` | **5.30** | AA text ✓, AA on `#f0f0f1` (4.94) and `#f6f7f7` (4.94) ✓, ≥3:1 focus ring ✓ |
| `#2b5580` hover | `#ffffff` | 7.74 | AA ✓ |
| `#688cc8` brand blue | `#ffffff` | 3.40 | **fails AA text** — graphics/large only on light |
| `#688cc8` brand blue | `#162237` | 4.68 | AA text ✓ (links on dark) |
| `#688cc8` brand blue | `#1e293b` | 4.30 | fails AA — use `#a5c1e4` (7.91) on raised dark |
| `#f96004` orange | `#ffffff` | 3.13 | fails AA small text — **graphic accent only on light** |
| `#f96004` orange | `#162237` | 5.09 | AA ✓ (rare text/large graphics on navy) |
| `#1d2327` ink | `#ffffff` | 15.89 | AAA ✓ |
| `#50575e` muted | `#ffffff` | 7.33 | AAA ✓ |
| `#e6edf7` on dark | `#162237` | 13.52 | AAA ✓ |
| `#9fb0c9` muted | `#162237` | 7.23 | AAA ✓ |
| `#a5c1e4` link | `#162237` / `#1e293b` | 8.61 / 7.91 | AAA ✓ |
| `#13522a` success | `#ffffff` / tint `#edf7f0` | 9.26 / 8.45 | AAA ✓ |
| `#7a5311` warning | `#ffffff` / tint `#fcf6ee` | 6.83 / 6.36 | AA ✓ |
| `#8a2424` danger | `#ffffff` / tint `#fcf0f0` | 8.90 / 8.00 | AAA ✓ |
| `#1d4f91` info | `#ffffff` / tint `#e8f0fe` | 8.14 / 7.10 | AAA ✓ |

Semantic colors come in **pairs**: the dark shade on light surfaces (above), a light shade on dark surfaces — success `#6fcf97` (8.38), warning `#f0c674` (9.89), danger `#f2938c` (7.08), info `#9fc3ef` (8.74), all on `#162237`. Never put the light-shade semantic on white or vice versa.

### Chart series (on `#162237`, all ≥3:1 non-text)

| Series | Hex | Ratio | Role |
|---|---|---|---|
| 1 | `#688cc8` | 4.68 | primary line/area (traffic, requests) |
| 2 | `#2dd4bf` | 8.56 | secondary (conversions, healthy) |
| 3 | `#fbbf24` | 9.54 | money / orders bars |
| 4 | `#a78bfa` | 5.85 | categorical (channels, sources) |
| 5 | `#f96004` | 5.09 | the signal series — consent events; max 1 use per chart |

Series order is fixed; a chart never reorders the ramp. On light surfaces, series 1 becomes `#3b6ea5` and series 5 stays orange (graphics ≥3:1).

**The One Blue Rule.** `#3b6ea5` is the only interactive color on light surfaces. The legacy `#2271b1` maps to it; a third blue (`#1d4ed8`, `#135e96` as text) may not appear.

**The Rarity Rule.** Orange appears at most once per box and never on a control that isn't the box's single highlight. Its scarcity is the brand.

**The Dark-Text Rule.** Text on navy uses the on-dark inks and on-dark semantics only. Gray `#50575e` on navy is invisible; never tint dark-box text with the light-family muted.

## 3. Typography

**One stack:** the WP admin system stack (`-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, …`). No webfonts, no display face, no condensed headings — inside wp-admin the identity is carried by color, boxes, and numerals, not by type.

### Scale (exact)
- **Page title** (400, 23px/1.3): the WP `h1` as-is. One per screen.
- **Box title** (600, 14px/1.4): every `box-header` h2/h3. Sentence case, Romanian. "Cifre cheie", "Trafic & consimțământ pe zi".
- **KPI figure** (600, 24px/1.2, `font-variant-numeric: tabular-nums lining-nums`): the number itself; money figures may drop to 20px to fit. Always the loudest thing in its box.
- **Label** (600, 13px): field labels, KPI captions (captions in `--adc-muted` / on-dark muted).
- **Body** (400, 13px/1.5): everything running. Max measure 74ch.
- **Helper** (400, 12.5px/1.5): descriptions under controls, footnotes, axis labels 11px.

**The Numerals Rule.** All figures, tables, deltas, and axis labels render tabular. The `.adc-an` `font-variant-numeric` declaration becomes the module-wide default.

**The No-Eyebrow Rule.** No uppercase tracking kickers above box titles. The box itself labels its content.

## 4. Spacing, Shape & Elevation

**Spacing scale** (extends the existing tokens): `--adc-space-1: 8px` inside groups; `-2: 16px` between related blocks and inside boxes; `-3: 24px` between boxes (grid gap and box padding); `-4: 32px` between box rows / sections; `-5: 48px` between major page areas (reports ↔ settings).

**Radii:** controls keep 4px (`--adc-radius` — native WP feel); boxes 6px (`--adc-radius-box` — one visible step above controls so a box never reads as an oversized button); pills 999px (badges only).

**Borders & elevation:**
- `box-light`: 1px `#dcdcde` + `0 1px 2px rgba(18,26,41,.06)` — a whisper of shadow; the border does the separating.
- `box-dark`: 1px `#2e3f5c` + `inset 0 0 0 1px rgba(255,255,255,.05)` soft inner border; no outer shadow (navy separates itself).
- Popovers/modals only: `0 12px 32px rgba(18,26,41,.18)` (the existing help-dialog shadow, kept).
- **The Flat-Except-Popover Rule.** No box in the grid ever grows a shadow on hover. Hover feedback on native controls only.

**CSS-only graphic treatments** (the brand layer — recipes in §7):
1. **Dot texture** on dark boxes: `radial-gradient(rgba(255,255,255,.045) 1px, transparent 1.5px)` on a 16px grid, under the navy fill. Felt, not seen.
2. **Gradient hairline**: 1px `::before` across the dark box top, `transparent → brand-blue → orange → transparent`. The box's "power LED strip".
3. **Corner mark**: 12px orange L (two 2px borders) at the dark box's top-end corner, `aria-hidden`. One per box, never on light boxes.
4. **Chart glow**: low radial `rgba(104,140,200,.22)` anchored bottom-end of dark boxes — light behind the instrument.
5. **Chart frame**: inset panel `rgba(30,41,59,.55)` + inner 1px white/6% border.
6. **Marker dots**: 6px square in the series color before KPI labels and legend entries — the iconographic marker system; dashicons for everything else. No emoji, no drawn icons.

## 5. Components

All components render **native WP elements** (`.button`, `.widefat`, `.notice`, `input`, `select`, `details/dialog`, dashicons) restyled through the tokens. Class prefix `.adc-`.

### box-light / box-dark
The two primitives. Structure: `box-header` (title 14px/600 + optional help icon + optional actions, pushed to the inline-end) over `box-body` (16px/24px padding). Dark variant adds treatments 1–4 from §4 and swaps to on-dark inks. A box holds one subject; if it needs a divider inside, it's two boxes.

### KPI tile
`box-light` child, 16px padding: label (13px/600 muted, with 6px series-color marker dot) → figure (24px/600 tabular) → delta chip. Deltas: `↑ 8,2% față de lună trecută` — arrow glyph + **unsigned** number + words; color (`success`/`danger` pair) is reinforcement, never the signal itself. Chips: tinted pill (`#edf7f0`/`#fcf0f0`). A row of 3–4 tiles is the above-the-fold layer; on dark boxes the same tile renders transparent with white figures.

### Segmented control (`.adc-an-seg`)
Existing pattern, kept: 32px height, 4px radius, `#f6f7f7` at rest, active = solid `#3b6ea5` white text. Group gets `role="group"` + Romanian `aria-label` ("Interval de timp"). Only one segment group per filter box row.

### Buttons (native skin)
`.button` / `.button-primary` inside `.adc-admin-shell`: min-height 32px (up from 30 — one control height module-wide), 4px radius, 13px. Primary: solid `#3b6ea5`, hover `#2b5580`, white label (5.30/7.74 on white as fill boundary). Secondary: `#3b6ea5` outline on `#f6f7f7`. Quiet: borderless muted text-button (row actions), hover reveals border. Disabled `opacity:.55`. Focus: `outline:2px solid var(--adc-accent); outline-offset:2px` — the single focus ring everywhere (replaces the three current variants).

### Table in a box
`table.widefat` stripped of its own card (no double border) inside a `box-light`: thead `#f6f7f7` 11.5px/600, rows 12.5px, hairlines `#dcdcde`, numeric columns right-aligned tabular with a fixed `.adc-an-num` width. Distribution bars: 7px CSS bars in chart series colors. Row status keeps the existing 4px inset start-border convention (native WP pattern, not slop) but only for *state*, colored `warning`.

### Notice
Native `.notice` unchanged in structure; the 4px start border takes the semantic pair color; text stays ink (never fully semantic-colored). One notice per screen area, above the boxes, not inside them.

### Badge / pill
999px, 11.5px/600, 1px+8px padding, tinted background + matching dark text + 1-step-darker border (the existing `.adc-an-pill` recipe). Status text in Romanian words ("activ", "date întârziate"), never raw enums.

### Empty state
Dashed 1px `#c3c4c7` on `#f6f7f7`, 6px radius: one title sentence naming the missing object ("Nicio comandă în intervalul selectat."), one muted helper line, one action button. No illustration.

### Form row (project convention)
Label above (13px/600), control below (32px), one-sentence description under in muted (12.5px). 16px between options, 32px between sections. Secret fields keep the masked-input + replace toggle contract.

### Info-icon help modal
The existing `ADC_Admin_Help` component is the standard: 20px circular `i` button on the heading line, `<dialog>` with 560px max width, `details` fallback. On dark boxes the button restyles to `#2e3f5c` border / `#9fb0c9` icon; the dialog itself always renders light.

## 6. Dashboard Composition

The current Dashboard (28 hairline panels in one card, settings interleaved) is rebuilt as **three tiers of boxes**:

1. **Primary — above the fold:** page header, native notices, then one row of **3–4 KPI tiles** ("Cifre cheie"). Nothing else competes; charts do not start above the tiles.
2. **Secondary — the instrument rows:** symmetric pairs, `grid-template-columns: repeat(2, minmax(0,1fr))`, 24px gap. Each row = **one `box-dark` (headline chart/trend) beside one `box-light` (the same story as numbers/table)** — the metric↔graph mirror the owner asked for. Full-width dark boxes only when a chart genuinely needs the rail, and then it forms its own row.
3. **Tertiary — detail & controls:** ranked tables, reconciliation, and the **report filters as a compact toolbar box** (segments + Apply inline in the header row; custom range behind a `details` disclosure). Tables never sit above the fold.

**Settings never mix with reports.** Every settings surface (GA4, GTM, Meta, TikTok, banner, retention…) is its own clearly delimited `box-light` per section, on its own tab/group, with the sticky save bar. The Dashboard tab shows zero editable settings — at most a "Setări analiză" quiet link in a box header.

**Alternation rhythm (hard rules):**
- In reading order (row-major), a `box-dark` is always followed by a `box-light`; **two dark boxes never touch** — not in the same row, not directly stacked in the same column.
- Dark boxes ≤ **~30%** of viewport area: on a 2-col row, at most one dark; a full-width dark forms a row of its own separated from the previous dark by ≥1 light row or the filter toolbar.
- One accent per box (the corner mark counts as the dark box's accent — no second orange element inside it).
- Row order tells the story: KPIs → traffic/consent trend → orders/revenue → per-category breakdown → tables → filters last (they act on everything, so they live in a sticky-topped toolbar, not scattered per panel).

**Responsive:**

| Width | Behavior |
|---|---|
| ≥1440 | Full composition: 4 KPI tiles, 2-col pairs, 24px gaps. |
| 1100–1439 | Same; KPI tiles 4-across shrink padding to 16px. |
| 961–1099 (WP sidebar present) | 2-col pairs hold; KPI tiles wrap 2×2. |
| ≤782 (WP collapses) | Everything single-column; KPI tiles 2×2; box padding 16px; segments wrap; tables become existing label-cards; dark boxes keep texture. |
| ≤390 | KPI tiles 1-across; wide tables horizontal-scroll inside the box (numbers stay, bar columns drop — existing rule); corner marks and hairlines persist. |

## 7. CSS Tokens

Ready to paste into `admin-shell.css` (and mirrored on `.adc-an` until the analytics file migrates). Existing names keep working; value changes are flagged.

```css
.adc-admin {
  /* spacing — existing 1/2/3 kept, 4/5 added */
  --adc-space-1: 8px; --adc-space-2: 16px; --adc-space-3: 24px;
  --adc-space-4: 32px; --adc-space-5: 48px;
  /* shape */
  --adc-radius: 4px;            /* controls — unchanged */
  --adc-radius-box: 6px;
  --adc-radius-pill: 999px;
  /* light family — existing names kept */
  --adc-canvas: #f0f0f1;
  --adc-surface: #fff;          /* CHANGED from #f6f7f7; resolves the shell/analytics collision */
  --adc-surface-subtle: #f6f7f7;/* the old shell --adc-surface value */
  --adc-border: #c3c4c7;        /* unchanged */
  --adc-border-soft: #dcdcde;
  --adc-ink: #1d2327; --adc-ink-soft: #40464d;
  --adc-muted: #50575e;         /* unchanged */
  /* action blue — CHANGED from WP #2271b1 (5.17) to brand-derived, still AA */
  --adc-accent: #3b6ea5;        /* 5.30:1 on white */
  --adc-accent-hover: #2b5580;  /* 7.74:1; replaces #135e96 */
  --adc-accent-tint: #eef3fa;
  /* dark family */
  --adc-surface-dark: #162237;
  --adc-surface-dark-raised: #1e293b;
  --adc-border-dark: #2e3f5c;
  --adc-ink-on-dark: #e6edf7;
  --adc-muted-on-dark: #9fb0c9;
  --adc-link-on-dark: #a5c1e4;
  --adc-brand-blue: #688cc8;    /* identity on navy + chart series 1 only */
  --adc-highlight: #f96004;     /* graphic accent; never small text on light */
  /* semantics: dark shades on light, light shades on dark */
  --adc-success: #13522a; --adc-warning: #7a5311; --adc-danger: #8a2424; --adc-info: #1d4f91;
  --adc-success-tint: #edf7f0; --adc-warning-tint: #fcf6ee; --adc-danger-tint: #fcf0f0; --adc-info-tint: #e8f0fe;
  --adc-success-on-dark: #6fcf97; --adc-warning-on-dark: #f0c674;
  --adc-danger-on-dark: #f2938c;  --adc-info-on-dark: #9fc3ef;
  /* chart ramp (on navy) */
  --adc-chart-1: #688cc8; --adc-chart-2: #2dd4bf; --adc-chart-3: #fbbf24;
  --adc-chart-4: #a78bfa; --adc-chart-5: #f96004;
  /* elevation */
  --adc-shadow-box: 0 1px 2px rgba(18,26,41,.06);
  --adc-shadow-pop: 0 12px 32px rgba(18,26,41,.18);
  font-variant-numeric: tabular-nums lining-nums;
}

/* box-light */
.adc-box { border-radius: var(--adc-radius-box); }
.adc-box--light {
  background: var(--adc-surface);
  border: 1px solid var(--adc-border-soft);
  box-shadow: var(--adc-shadow-box);
}

/* box-dark — dot texture + bottom-end glow over navy, gradient hairline, inner border */
.adc-box--dark {
  position: relative; overflow: hidden; color: var(--adc-ink-on-dark);
  background:
    radial-gradient(rgba(255,255,255,.045) 1px, transparent 1.5px) 0 0 / 16px 16px,
    radial-gradient(ellipse 120% 90% at 85% 120%, rgba(104,140,200,.22), transparent 70%),
    var(--adc-surface-dark);
  border: 1px solid var(--adc-border-dark);
  box-shadow: inset 0 0 0 1px rgba(255,255,255,.05);
}
.adc-box--dark::before {
  content: ""; position: absolute; inset: 0 0 auto 0; height: 1px;
  background: linear-gradient(90deg, transparent 10%, rgba(104,140,200,.85) 40%,
                rgba(249,96,4,.85) 55%, transparent 90%);
}
.adc-box--dark .adc-corner {          /* span, aria-hidden */
  position: absolute; top: 10px; inset-inline-end: 10px; width: 12px; height: 12px;
  border-block-start: 2px solid var(--adc-highlight);
  border-inline-end: 2px solid var(--adc-highlight);
}

/* box header */
.adc-box__head {
  display: flex; flex-wrap: wrap; align-items: center; gap: var(--adc-space-1);
  padding: var(--adc-space-2) var(--adc-space-3) 0;
}
.adc-box__title { margin: 0; font-size: 14px; font-weight: 600; line-height: 1.4; }
.adc-box--dark .adc-box__title { color: #fff; }
.adc-box__body { padding: var(--adc-space-2) var(--adc-space-3) var(--adc-space-3); }

/* KPI tile */
.adc-kpi {
  padding: var(--adc-space-2); border-radius: var(--adc-radius-box);
  background: var(--adc-surface);
  border: 1px solid var(--adc-border-soft); box-shadow: var(--adc-shadow-box);
}
.adc-kpi__label { display: block; font-size: 12px; font-weight: 600; color: var(--adc-muted); }
.adc-kpi__label::before {
  content: ""; display: inline-block; width: 6px; height: 6px; border-radius: 1px;
  background: var(--adc-kpi-series, var(--adc-accent));
  margin-inline-end: 6px; vertical-align: 1px;
}
.adc-kpi__value {
  display: block; margin-top: 4px; font-size: 24px; font-weight: 600; line-height: 1.2;
  font-variant-numeric: tabular-nums lining-nums; color: var(--adc-ink);
}
.adc-kpi--on-dark { background: transparent; border-color: transparent; box-shadow: none; }
.adc-kpi--on-dark .adc-kpi__label { color: var(--adc-muted-on-dark); }
.adc-kpi--on-dark .adc-kpi__value { color: #fff; }

/* chart frame (inside a dark box) */
.adc-chart {
  border-radius: var(--adc-radius); background: rgba(30,41,59,.55);
  box-shadow: inset 0 0 0 1px rgba(255,255,255,.06); padding: 12px;
}
.adc-chart .adc-an-line { stroke: var(--adc-chart-1); }
.adc-chart .adc-an-bar  { fill: var(--adc-chart-3); }
```

## 8. Do's and Don'ts

### Do
- **Do** put every element in a box; if two subjects share a box, split the box.
- **Do** alternate dark/light in reading order and keep dark ≤30% of the viewport.
- **Do** mirror: a dark chart box gets a symmetric light box with the same numbers as a table/figures.
- **Do** use the native control, restyled — `.button`, `widefat`, `.notice`, `select`, dashicons stay recognisable.
- **Do** render every number tabular (`font-variant-numeric: tabular-nums lining-nums`).
- **Do** pair every semantic color with a word and, for deltas, an arrow (`↑ 8,2%`), never color alone.
- **Do** use logical properties (`margin-inline-start`, `inset-inline-end`, `border-inline-start`) — the plugin ships Romanian LTR but must stay RTL-safe.
- **Do** gate all transitions behind `prefers-reduced-motion` (the existing `.adc-an` block is the template).

### Don't (anti-slop list)
- **Don't** use gradient text, glassmorphism, or `backdrop-filter` anywhere.
- **Don't** add colored side-stripe borders (>1px) to boxes, callouts, or KPI tiles; the native `.notice` 4px start border and the cookie-table row-state inset are the only exceptions because WP ships them.
- **Don't** build identical 3-column icon-card grids; the KPI row is 3–4 tiles max and carries real metrics, not feature blurbs.
- **Don't** use more than one accent per box, or orange twice in a box.
- **Don't** use emoji or Unicode glyphs as icons — dashicons and the 6px CSS marker dot only (↑/↓/→ are allowed strictly as delta arrows with words).
- **Don't** use Oswald, pixel fonts, pill buttons, or 8rem whitespace from the marketing site inside wp-admin.
- **Don't** put orange `#f96004` as small text on white (3.13:1) or brand blue `#688cc8` as text on white (3.40:1).
- **Don't** introduce new grays, blues, radii, or shadows beyond §7; the migration table in §9 names the offenders.
- **Don't** place settings controls on report surfaces, or scatter filters per panel — one filter toolbar governs the page.
- **Don't** nest a box inside a box; inset panels use the chart-frame treatment.

## 9. Accessibility, RTL & Migration Notes

**Accessibility floor:** WCAG AA everywhere; the §2 table is the contract, and any new text/background pair must be measured the same way (WCAG relative-luminance formula). Focus: one ring — `outline: 2px solid var(--adc-accent); outline-offset: 2px` — replacing today's three variants (shell outline, analytics double box-shadow, cookies 1px-offset outline). Hit targets: 32px minimum for segments/buttons. Charts ship with their data table (existing rule, kept). Selection color: `::selection` white on `--adc-accent`. Reduced motion: transitions ≤140ms, none when requested.

**RTL:** all new rules use logical properties; corner marks anchor `inset-inline-end`; the gradient hairline mirrors automatically.

**Inconsistencies found in the current CSS — what this system resolves:**
1. `--adc-surface` means `#f6f7f7` in admin-shell.css but `#fff` in admin-analytics.css → surface = `#fff`, new `--adc-surface-subtle` = `#f6f7f7`.
2. `--adc-accent-hover` vs `--adc-accent-dark` (same `#135e96`, two names) → one name, new value `#2b5580`.
3. Three focus treatments → one outline ring (§9).
4. Grays scattered as literals: `#1d2327`, `#40464d`, `#50575e`, `#8c8f94`, `#c3c4c7`, `#dcdcde`, `#f0f0f1`, `#f6f7f7`, plus off-palette slate `#e2e8f0`/`#33445b` in logs pills → tokenized; logs pills migrate to the semantic tint pairs.
5. Four reds (`#8a2424`, `#e2401c`, `#b32d2e`, `#f8d7da` pills) and three greens (`#13522a`, `#2e7d32`, `#d4edda`) → the §2 semantic pairs; `#e2401c`/`#2e7d32` retired.
6. A fourth blue `#1d4ed8` (banner preview focus) → `--adc-accent`.
7. Radii drift: 4px standard vs 8px banner preview vs 100px/999px pills vs 2px chips → 4/6/999 only (the banner *preview* canvas keeps its own palette — it simulates the storefront, not the admin).
8. Control heights 28/30/32/40px → 32px standard (40px allowed for the mobile-collapsed cookie inputs, existing rule).
9. Fractional type sizes 11/11.5/12/12.5/13/13.5/14/15/16/18/20/23 → the §3 scale; 11.5px/12.5px persist only as the documented helper/axis sizes.
10. Dashboard: 28 panels in one card with settings inline → §6 three-tier box composition.

**Verification record:** palette computed with the WCAG formula (`scratchpad/designmd/contrast.py`); composition rendered and screenshotted at 1440 and 390 (`preview-1440-v3.png`, `preview-390-v3.png`).
