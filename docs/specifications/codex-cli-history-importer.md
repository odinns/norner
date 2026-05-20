# Codex CLI History Importer

`import:codex` imports the local Codex CLI state directory as sensitive local evidence.

Default source:

```bash
php artisan import:codex ~/.codex
```

## Scope

V1 is deliberately narrow:

- `state_5.sqlite`
- `history.jsonl`
- `sessions/**/*.jsonl`

Everything else is outside the importer boundary for now. That includes runtime logs, `logs_2.sqlite`, `log/`, auth files, caches, generated images, shell snapshots, and any convenience dump that would turn the importer into a private-data vacuum cleaner with a Laravel logo.

## Canonical Tables

- `codex_source_sets`: one sensitive local source boundary per imported Codex root.
- `codex_threads`: thread/session metadata from `state_5.sqlite`.
- `codex_prompt_history_entries`: compact prompt-intent evidence from `history.jsonl`.
- `codex_session_manifests`: transcript file references, hashes, line counts, event-type counts, and file metadata.
- `codex_*_observations`: source-set scoping tables for handoffs and later evidence work.

The importer stores transcript references and metadata. It does not flatten full transcript text into canonical search rows.

## Preserved Fields

The thread import preserves:

- thread id and rollout/session path
- cwd, title, first user message, and preview
- created/updated/archive timestamps
- provider, model, CLI version, reasoning effort, and memory mode
- sandbox and approval settings
- token counts and user-event flags
- git sha, branch, and origin URL
- agent nickname, role, and path

Prompt history preserves the prompt text, cwd, thread/session id when present, raw entry payload, and prompt timestamp when present.

Session manifests preserve relative file path, content hash, line count, event-type counts, modification time, and thread id inferred from the file name.

## Failure Rules

`state_5.sqlite` is required. Missing `history.jsonl` or `sessions/` is allowed.

Malformed JSONL fails loudly with file and line context. V1 performs no LLM summarization during import.

## Search And Handoff

Search documents are emitted for threads and prompt history. Session transcripts stay references, not text sludge.

The source-page handoff scopes through `codex_source_sets` and observation rows so a later compile or biography pass reads the imported slice, not every Codex row ever seen.
