---
version: alpha
name: Norner
description: Local-first evidence software for personal archives, biography work, and source-bound review.
colors:
  primary: "#29231A"
  secondary: "#5F5448"
  tertiary: "#276F86"
  neutral: "#F7F4ED"
  surface: "#FFFDF8"
  surface-strong: "#F1E5D1"
  line: "#D8CBB7"
  line-soft: "#E8DED0"
  quiet: "#7B6E5F"
  accent: "#7B4F19"
  danger: "#B84A35"
  on-primary: "#FFFDF8"
  on-tertiary: "#FFFDF8"
  on-surface: "#29231A"
typography:
  headline-display:
    fontFamily: Inter
    fontSize: 72px
    fontWeight: 800
    lineHeight: 1.02
    letterSpacing: 0
  headline-lg:
    fontFamily: Inter
    fontSize: 48px
    fontWeight: 800
    lineHeight: 1.05
    letterSpacing: 0
  headline-md:
    fontFamily: Inter
    fontSize: 28px
    fontWeight: 800
    lineHeight: 1.14
    letterSpacing: 0
  body-lg:
    fontFamily: Inter
    fontSize: 18px
    fontWeight: 400
    lineHeight: 1.72
    letterSpacing: 0
  body-md:
    fontFamily: Inter
    fontSize: 16px
    fontWeight: 400
    lineHeight: 1.62
    letterSpacing: 0
  body-sm:
    fontFamily: Inter
    fontSize: 14px
    fontWeight: 400
    lineHeight: 1.55
    letterSpacing: 0
  label-caps:
    fontFamily: Inter
    fontSize: 12px
    fontWeight: 800
    lineHeight: 1.1
    letterSpacing: 0.12em
  code-md:
    fontFamily: SFMono-Regular
    fontSize: 14px
    fontWeight: 500
    lineHeight: 1.55
    letterSpacing: 0
rounded:
  xs: 4px
  sm: 6px
  md: 8px
  lg: 12px
  full: 9999px
spacing:
  xs: 4px
  sm: 8px
  md: 16px
  lg: 24px
  xl: 32px
  xxl: 64px
  section: 88px
  page-margin: 32px
components:
  button-primary:
    backgroundColor: "{colors.tertiary}"
    textColor: "{colors.on-tertiary}"
    typography: "{typography.body-sm}"
    rounded: "{rounded.md}"
    padding: 12px
  button-secondary:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.primary}"
    typography: "{typography.body-sm}"
    rounded: "{rounded.md}"
    padding: 12px
  button-ink:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.on-primary}"
    typography: "{typography.body-sm}"
    rounded: "{rounded.md}"
    padding: 12px
  button-danger:
    backgroundColor: "{colors.danger}"
    textColor: "{colors.on-primary}"
    typography: "{typography.body-sm}"
    rounded: "{rounded.md}"
    padding: 12px
  card:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.on-surface}"
    rounded: "{rounded.md}"
    padding: 18px
  page:
    backgroundColor: "{colors.neutral}"
    textColor: "{colors.primary}"
  metadata:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.quiet}"
    typography: "{typography.label-caps}"
    rounded: "{rounded.full}"
    padding: 6px
  callout-evidence:
    backgroundColor: "{colors.surface-strong}"
    textColor: "{colors.secondary}"
    rounded: "{rounded.md}"
    padding: 20px
  callout-warning:
    backgroundColor: "{colors.danger}"
    textColor: "{colors.on-primary}"
    rounded: "{rounded.md}"
    padding: 20px
  input:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.primary}"
    typography: "{typography.body-md}"
    rounded: "{rounded.sm}"
    padding: 12px
  divider:
    backgroundColor: "{colors.line}"
    height: 1px
  divider-soft:
    backgroundColor: "{colors.line-soft}"
    height: 1px
  source-label:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.accent}"
    typography: "{typography.label-caps}"
    rounded: "{rounded.sm}"
    padding: 8px
---

## Overview

Norner should feel like a serious local workbench for private evidence, not a glossy archive toy.

The visual mood is warm paper, black-brown ink, quiet borders, and one confident blue-green signal color. It should make dense source material readable for long sessions without pretending biography work is a dashboard contest.

The interface is CLI-first today and Mimir UI later. When the web UI arrives, it should feel practical, source-bound, and calm: import runs, provenance, evidence bundles, review states, and generated views should be easy to scan before they are beautiful.

## Colors

The palette is warm, restrained, and built for evidence review.

- **Primary (#29231A):** Ink for headings, core text, and important controls.
- **Secondary (#5F5448):** Muted brown-gray for supporting text, metadata, and secondary navigation.
- **Tertiary (#276F86):** The main action and current-state color. Use it sparingly so it keeps meaning.
- **Neutral (#F7F4ED):** Warm paper background. Softer than white, less sleepy than beige.
- **Surface (#FFFDF8):** Main content panels and readable blocks.
- **Surface Strong (#F1E5D1):** Raised evidence callouts, selected rows, and low-noise emphasis.
- **Line (#D8CBB7):** Borders and dividers.
- **Quiet (#7B6E5F):** Timestamps, counts, hints, and non-primary metadata.
- **Accent (#7B4F19):** Small labels and section markers.
- **Danger (#B84A35):** Destructive actions, contradictions, failed imports, and boundary warnings.

Avoid broad blue, purple, or dark admin themes. Norner is not another SaaS console in a navy coat.

## Typography

Use a compact sans-serif system, with Inter as the preferred face. Keep typography plain and sturdy.

- **Headlines:** Heavy enough to anchor a page, never theatrical.
- **Body:** Comfortable for long review sessions. Evidence text wins over brand voice.
- **Labels:** Uppercase is allowed for small source labels, status tags, and compact metadata only.
- **Code and paths:** Use the system monospace stack for commands, source paths, IDs, and provenance refs.

Do not use negative letter spacing. Do not make tiny panels shout with hero-sized type.

## Layout

Use full-width page bands with constrained inner content. Keep primary work surfaces dense but not cramped.

- Max content width: roughly 1160px.
- Base rhythm: 8px, with 16px and 24px doing most of the work.
- Page sections: generous vertical space for public docs, tighter spacing for operational UI.
- Tables and lists should support scanning, comparison, and repeated use.
- Cards are for repeated items, summaries, and callouts. Do not put cards inside cards.

The UI should expose the evidence boundary first: source, run, scope, row counts, artifact path, and review state.

## Elevation & Depth

Use borders, tonal layers, and small movement. Heavy shadows are out of character.

Depth should say "this is grouped" or "this is interactive", not "look, a floating rectangle has arrived."

Allowed:

- 1px borders with `line` or `line-soft`
- subtle background shifts
- slight hover lift on clickable cards and buttons
- focused outlines using the tertiary color

Avoid blur-heavy glass, large drop shadows, glow effects, and decorative blobs.

## Shapes

The shape language is practical and low-radius.

- Buttons, cards, inputs, chips: 6px to 8px.
- Larger panels: 8px to 12px when useful.
- Pills: only for small tags, statuses, and filters.

Do not mix sharp and pill-heavy shapes in the same surface. It makes the UI look undecided.

## Components

Buttons use the tertiary color only for the primary action on a screen. Secondary actions are surface-backed with a border. Destructive actions use danger and should never be styled as ordinary primary actions.

Cards are compact, bordered, and content-first. A card title should name the thing, not market the thing.

Tables and source lists need sticky or repeated context when long: source type, run id, timestamp, scope, count, and status. Empty states should say what to do next, not explain the product.

Inputs should have visible labels, clear helper text, and error states that name the failed constraint. For source paths, preserve the exact path and avoid clever truncation unless the full value remains available.

Status tags should be short and literal: `imported`, `failed`, `partial`, `reviewed`, `generated`, `stale`.

## Do's and Don'ts

- Do make provenance visible wherever claims or generated artifacts appear.
- Do keep source-specific UI local to the source workflow.
- Do use quiet metadata heavily; this product lives on details.
- Do prefer readable tables and lists over decorative cards for operational screens.
- Do keep public pages warmer and more spacious than the eventual app UI.
- Don't use generic AI sparkle language, gradient mush, or fake futurism.
- Don't hide contradictions behind polished prose.
- Don't make Mimir presentation pages look like the source of truth.
- Don't use the tertiary color for every clickable thing.
- Don't let private archive handling look casual.
