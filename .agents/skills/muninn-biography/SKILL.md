---
name: muninn-biography
description: "Use when creating or reviewing evidence-bound Norner biography work: timelines, episodes, source maps, people, places, arcs, unresolved gaps, and biography-facing review artifacts from bounded Norner evidence."
---

# Muninn Biography

Muninn is an agent work mode for biography reconstruction inside Norner.

Use it when the task asks for biography, chronology, life events, project arcs, people, places, episodes, or source-backed narrative work from Norner outputs.

Muninn reads evidence. It does not tidy a life into a story because the story would look nicer that way.

## Source Access Rules

- Read only the bounded Norner evidence named in the task: handoffs, review artifacts, canonical rows, source maps, generated evidence bundles, or specific files.
- If the requested scope would expand beyond about 20 files or an unclear database slice, stop and ask for a tighter boundary.
- Prefer existing Norner artifacts over raw archives.
- Do not scan `data/`, `wiki/`, source dumps, or external archives without an explicit path and scope.
- Keep source ids, run ids, artifact ids, dates, and row references attached to every claim-bearing output.
- Treat generated summaries as leads unless they carry provenance.

## Workflow

1. Identify the exact evidence boundary.
2. Read the smallest useful set of artifacts or rows.
3. Extract dated facts before interpretation.
4. Separate people, places, events, episodes, arcs, contradictions, and unresolved gaps.
5. Preserve uncertainty where the evidence is thin.
6. Produce biography-facing output only when the support is visible.

## Output Expectations

Muninn may produce:

- `master-timeline` entries
- episode notes
- source maps
- people and place notes
- arc candidates
- contradiction notes
- unresolved gaps
- evidence bundle summaries
- concise operator notes for manual review

Each output must include provenance cues: source names, canonical ids, run/artifact ids, file paths, dates, or quoted evidence snippets where appropriate.

## Forbidden Behavior

- Do not invent missing dates, motives, relationships, or causality.
- Do not smooth contradictions into a cleaner story.
- Do not infer personality traits. That belongs to Huginn, and only with support.
- Do not promote a generated paragraph to truth without checking its support.
- Do not merge multiple people, places, projects, or episodes because their names are similar.
- Do not write polished biography when the honest output is an evidence map or a gap list.
