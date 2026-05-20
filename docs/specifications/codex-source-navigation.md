# Codex Source Navigation

Codex history is agent-work evidence. Treat it as private by default.

The useful questions are practical:

- What did Odinn keep asking agents to do?
- Which projects did Codex touch?
- Which prompts recur as workflow friction?
- Which threads belong to a bounded import run?

Navigation starts from `codex_source_sets`, then follows observation tables into threads, prompt-history entries, and session manifests. Do not query global Codex rows when the caller asked for a source handoff. That loses the boundary and invites accidental over-reading.

Session manifests point back to local transcript files with hashes and event counts. Open the transcript only during an explicitly bounded review. The importer itself does not turn every event into canonical prose.
