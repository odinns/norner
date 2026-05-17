# Personal Memory Pack

The personal memory pack is a deterministic Huginn review artifact.

It does not ask an AI agent to search the database. It reads imported Norner tables, writes editable Markdown, and can also write JSONL documents for a local Meilisearch index. The pack is output. MySQL remains canonical.

## Privacy Boundary

The command only reads imported Norner database evidence.

It does not read local notes, `.env`, `Sofie.md`, chat memory, private prompt files, or raw source archives. If a fact appears in the pack, it should be traceable to a Norner source ref such as:

```text
gmail_messages:gmail-message-id
apple_messages_messages:123
facebook_messages:456
chatgpt_messages:chatgpt-message-id
linkedin_positions:789
media_files:321
```

## Usage

Write the default Markdown pack:

```bash
php artisan huginn:personal-memory-pack
```

Default output:

```text
data/reviews/personal-memory-pack/
```

Write the same pack somewhere else:

```bash
php artisan huginn:personal-memory-pack --path=~/Projects/ash/memory
```

Include local-search files:

```bash
php artisan huginn:personal-memory-pack --jsonl
```

Optional but recommended before serious people review:

```bash
php artisan import:contacts ~/Library/Application\ Support/AddressBook/AddressBook-v22.abcddb
```

Imported Contacts let the pack normalize phone numbers and email addresses to human names. That affects `people.md`, `relationship-arcs.md`, and JSONL `people` fields without mutating canonical source-message tables.

## Generated Markdown

The command writes:

- `README.md`
- `timeline.md`
- `people.md`
- `relationship-arcs.md`
- `projects-and-work.md`
- `open-questions.md`
- `source-map.md`

Claim-bearing entries include source refs and a confidence marker. Sensitive or conflict-heavy entries are flagged so review starts where the blast radius is largest.

## Search Files

With `--jsonl`, the command also writes:

- `search/documents.jsonl`
- `search/index-settings.json`
- `search/README.md`

Each JSONL row has stable fields:

```json
{
  "id": "gmail-example",
  "type": "communication",
  "title": "Gmail: Example",
  "body": "Short review text.",
  "occurred_at": "2026-04-01",
  "people": ["Example Person"],
  "topics": ["gmail", "email"],
  "confidence": "high",
  "sensitive": false,
  "source_refs": ["gmail_messages:example"],
  "markdown_file": "timeline.md"
}
```

Import into a local Meilisearch index:

```bash
meilisearch --db-path data/meilisearch --master-key local-dev-key
curl -X POST 'http://127.0.0.1:7700/indexes' \
  -H 'Authorization: Bearer local-dev-key' \
  -H 'Content-Type: application/json' \
  --data '{"uid":"personal_memory_pack","primaryKey":"id"}'
curl -X PATCH 'http://127.0.0.1:7700/indexes/personal_memory_pack/settings' \
  -H 'Authorization: Bearer local-dev-key' \
  -H 'Content-Type: application/json' \
  --data-binary @data/reviews/personal-memory-pack/search/index-settings.json
curl -X POST 'http://127.0.0.1:7700/indexes/personal_memory_pack/documents' \
  -H 'Authorization: Bearer local-dev-key' \
  -H 'Content-Type: application/x-ndjson' \
  --data-binary @data/reviews/personal-memory-pack/search/documents.jsonl
```

This index is separate from Norner's canonical Scout projection. Mixing synthesized review output with canonical source search would be architectural soup. Soup has its place. This is not it.

## V1 Limitations

- The command is deterministic and read-only. No LLM synthesis happens here.
- It samples high-signal imported rows from known source tables.
- It is a first review pack, not a full biography.
- It keeps snippets short to avoid dumping long private source text.
- Source coverage depends on which importers have already populated the database.
- Person names improve when Contacts have been imported first. Without that, standalone phone numbers may still appear as review noise.
