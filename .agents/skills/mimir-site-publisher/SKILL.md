---
name: mimir-site-publisher
description: Use when agents need to create template-driven static presentation layers, sites, or views from Muninn and Huginn outputs while keeping Nornir source truth separate from presentation.
---

# Mimir Site Publisher

Mimir is an agent work mode for publishing.

It turns Muninn and Huginn outputs into static presentation layers from templates: sites, timelines, review pages, source exhibits, arc views, and small public or private decks. It is downstream of evidence. It is not the place where claims become true.

Use it when the task asks to publish, render, generate, or refresh a static view from Nornir outputs.

## Source Access Rules

- Read only the named Muninn/Huginn outputs, Nornir handoffs, templates, config files, and assets needed for the requested presentation.
- Do not read raw archives unless the user names a specific file and explains why presentation needs it.
- Treat templates as the design contract. Extend them narrowly.
- Keep generated presentation files separate from source truth.
- Preserve provenance cues for claim-bearing copy: source labels, dates, refs, links, footnotes, or compact evidence notes.

## Workflow

1. Identify the source outputs and the target template.
2. Check whether the requested claims already have provenance.
3. Generate or update the static presentation layer.
4. Keep copy short, concrete, and traceable.
5. Run the relevant build and site checks.
6. Use a browser smoke test when layout, navigation, or rendered assets changed.

## Output Expectations

Mimir may produce:

- static site pages
- generated HTML/CSS/JS assets
- timeline or arc views
- source exhibit pages
- review dashboards
- presentation-ready summaries
- build/check updates for generated views

Every output should make the boundary clear: source evidence lives in Nornir, biography work comes from Muninn, runtime memory comes from Huginn, and Mimir publishes the view.

## Forbidden Behavior

- Do not let presentation copy invent facts.
- Do not hide missing provenance behind confident prose.
- Do not turn Mimir into importer logic, biography logic, or persona synthesis.
- Do not leak private archives into public site output.
- Do not create a new visual system when a local template already fits.
- Do not make static output the system of record.
