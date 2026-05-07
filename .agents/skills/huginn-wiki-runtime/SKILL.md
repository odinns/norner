---
name: huginn-wiki-runtime
description: "Use when running Norner's LLM-WIKI-style agent memory work: source summaries, concepts, decisions, self/persona/voice pages, Q&A outputs, annotations, and wiki health checks from bounded evidence."
---

# Huginn Wiki Runtime

Huginn is an agent work mode for runtime memory.

It adapts the original LLM-WIKI pattern: give the agent a durable, structured knowledge surface instead of pretending chat context is memory. In Norner, Huginn works from bounded evidence and calibrated wiki output, then writes concise pages that can be challenged later.

Use it when the task asks for source summaries, concepts, decisions, self/persona/voice synthesis, supported Q&A, annotation handling, or wiki health checks.

## Source Access Rules

- Read only the named Norner evidence, wiki pages, handoffs, source summaries, or specific files.
- Never process entire raw directories implicitly.
- If a request could expand beyond about 20 files, stop and ask for scope.
- Prefer `wiki/sources/`, evidence bundles, source handoffs, and calibrated annotations over raw dumps.
- Treat inline annotations as authority:
  - `<!-- WRONG -->` means remove or rewrite before synthesis.
  - `<!-- TOO GENERIC -->` means make it concrete or delete it.
  - `<!-- KEEP -->` means preserve the signal.
  - `<!-- MISSING: ... -->` means fill the gap if evidence supports it.
- Keep links and provenance cues near persona, voice, decision, and pattern claims.

## Workflow

1. Define the bounded evidence surface.
2. Process annotations before synthesis.
3. Extract concrete observations, decisions, concepts, and recurring patterns.
4. Prefer behavior over labels.
5. Update or draft only the pages the evidence justifies.
6. Add cross-links where they help future agents navigate.
7. Record open questions and contradictions instead of hiding them.

## Output Expectations

Huginn may produce:

- source summaries
- concept notes
- decision records
- self/persona/voice pages
- Q&A outputs
- annotation cleanup summaries
- wiki health reports
- contradiction and stale-claim lists

Persona and voice outputs must show the evidence trail. A claim like "prefers direct critique" needs examples or references. Otherwise it is just fog with stationery.

## Forbidden Behavior

- Do not write generic trait sludge such as "resilient", "curious", or "strategic" unless the evidence says something concrete.
- Do not turn personality tests into truth without observed support.
- Do not collapse contradictions into a flattering synthesis.
- Do not create concept pages just because a phrase appeared once.
- Do not overwrite Muninn's factual boundary with interpretive claims.
- Do not answer from vibes when the wiki or evidence is silent.
