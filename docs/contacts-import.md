# Contacts Import

Norner can import MacBook Contacts from the local AddressBook SQLite database.

This is not a replacement for source evidence. It is a normalization layer. The useful job is boring and important: turn phone numbers and email addresses into known people before review artifacts start treating `+4525303458` as if it were a person with a rich inner life.

## Command

```bash
php artisan import:contacts ~/Library/Application\ Support/AddressBook/AddressBook-v22.abcddb
```

macOS often has extra per-account AddressBook databases under `Sources/`. Import those too when you want better coverage:

```bash
php artisan import:contacts ~/Library/Application\ Support/AddressBook/Sources/<source-id>/AddressBook-v22.abcddb
```

The command records normal Norner intake and import runs. It writes canonical rows into MySQL.

## What It Imports

The importer reads these AddressBook tables when present:

- `ZABCDRECORD` for contact display names
- `ZABCDPHONENUMBER` for phone aliases
- `ZABCDEMAILADDRESS` for email aliases

Norner stores the result in:

- `contact_source_sets`
- `contact_people`
- `contact_aliases`

Each alias keeps:

- alias type: `name`, `phone`, or `email`
- original value
- normalized value
- source table
- source record id

That is enough provenance to know where a mapping came from without stuffing Contacts into unrelated source-message tables.

## Normalization

Phone numbers are normalized for matching. Danish 8-digit numbers get a `45` prefix, and numbers written as `0045...` normalize to `45...`.

Example:

```text
+45 25 30 34 58 -> 4525303458
0045 25 30 34 58 -> 4525303458
25 30 34 58 -> 4525303458
```

Email addresses are lowercased.

Contact display names stay human-readable. Phone numbers are matching evidence, not display aliases.

## Memory Pack Effect

`php artisan huginn:personal-memory-pack` uses imported contact aliases when generating `people.md`, `relationship-arcs.md`, and JSONL.

If an Apple Messages sender is only `+4525303458`, but Contacts says that number belongs to `Alma Ducheyne`, the generated pack shows `Alma Ducheyne`.

It does not mutate Apple Messages, Gmail, Facebook, or any other source tables. Canonical source evidence stays as imported. The memory pack gets a cleaner review surface.

## Safety

The command is explicit. It does not search your machine for Contacts databases.

Recommended flow:

```bash
find "$HOME/Library/Application Support/AddressBook" -name 'AddressBook-v22.abcddb' -type f
php artisan import:contacts "/path/to/AddressBook-v22.abcddb"
php artisan huginn:personal-memory-pack --path=~/Projects/ash/memory --jsonl
```

If the local database is production-like, apply migrations deliberately. Do not blindly run every old migration if the migration ledger is out of sync. Use the specific contacts migration path if needed:

```bash
php artisan migrate --force --path=database/migrations/2026_05_17_000001_create_contact_import_tables.php
```

That command mutates the configured database. Point it at the right one, then squint at it twice.
