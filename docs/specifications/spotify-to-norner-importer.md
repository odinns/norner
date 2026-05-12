# Spotify To Norner Importer

## Goal

Import Spotify Extended Streaming History into canonical MySQL tables for bounded listening-history evidence work.

The importer stores listening facts. It does not score mood, infer heartbreak, or pretend shuffle mode is a confession booth.

## Canonical source

Spotify Extended Streaming History JSON files:

- `Streaming_History_Audio_*.json`
- `Streaming_History_Video_*.json`

## Inputs

- extracted Spotify export root
- direct `Spotify Extended Streaming History` folder

## Output structure

- canonical `spotify_*` tables
- run artifacts under `data/imports/spotify/`
- run mirrors under `data/runs/import/`
- listening-window review artifacts under `data/reviews/`

## MySQL storage model

- `spotify_source_sets`
- `spotify_listening_events`
- `spotify_listening_event_observations`

## Data model

`spotify_source_sets` records the accepted export boundary:

- source locator
- access mode
- export root path
- export kind
- source file list

`spotify_listening_events` stores logical listening events:

- stable canonical key
- event kind
- `ended_at` as UTC canonical instant
- original `source_ts`
- source file and row index from the first observed row
- platform, country, IP, user agent
- milliseconds played
- track, artist, album, and track URI
- episode, show, and episode URI
- audiobook title, URI, and chapter title
- start/end reasons
- shuffle, skipped, offline, private-session flags
- offline timestamp
- raw payload

`spotify_listening_event_observations` preserves source occurrence:

- event id
- source set id
- observation source
- source file
- row index

## Import rules

- accept only extracted Extended Streaming History JSON in v1
- reject `spotify_history.db`
- reject Account Data `StreamingHistory_*` files as canonical v1 input
- use `ts` as stream end time and normalize it to UTC `ended_at`
- keep source-specific logic inside the Spotify importer
- preserve raw payload JSON as source evidence, not as the only query surface

## Identity and reruns

The canonical event key is built from the logical listening facts: event kind, timestamp, milliseconds played, URI/name fields, and media metadata.

The observation row records where that event appeared in a specific export. This keeps reruns idempotent without losing cross-export evidence that a later dump also contained the same play.

Later thinner exports must not delete older canonical rows.

## Query behavior

The database must answer these from columns and indexes, not raw JSON scans:

- events inside a UTC time window
- top artists, tracks, albums, shows, and episodes inside a window
- first and last play by artist, track, album, or show
- repeated tracks and artists in a short period
- skip-heavy windows
- platform, country, offline, shuffle, skipped, and private-session breakdowns

Late-night listening by Copenhagen time is calculated in the evidence artifact layer.

## Source handoff

`handoff:spotify-source-pages --run-id=` exposes:

- canonical table list
- source set ids
- event row count
- first and last `ended_at`
- event-kind counts

The handoff is a bounded source slice. It is not a summary of someone’s life.

## Listening-window evidence

`evidence:spotify-listening-window --run-id= --from=YYYY-MM-DD --to=YYYY-MM-DD` writes:

`data/reviews/spotify-listening-window-run-{sourceRunId}-{from}-{to}.json`

The artifact includes:

- top artists, tracks, albums, and shows
- repeat loops
- skip-heavy tracks
- late-night event count by Copenhagen local time
- platform and country breakdowns
- provenance refs for canonical Spotify rows

It explicitly does not label moods. Downstream Muninn or Huginn work may use it as evidence only when the relationship, episode, or affect window is defined by other supported evidence.

## Deferred slices

- Spotify API recently played sync
- OAuth and token storage
- Account Data playlist/library enrichment
- track metadata enrichment
- audio feature enrichment
- affect scoring or baseline deviation analysis

## Forbidden behavior

- no importing derived SQLite as source truth
- no Account Data history as default v1 source
- no destructive dedupe that hides source observations
- no mood labels from Spotify alone
- no committed raw exports, IP-heavy dumps, OAuth secrets, or refresh tokens

## Review checklist

- Extended Streaming History stays canonical
- `ended_at` is a UTC stream-end instant
- source occurrences survive reruns
- evidence artifacts cite canonical rows
- mood inference stays downstream

## Acceptance checks

- Spotify Extended Streaming History can be imported repeatably
- source-page handoff compiles from canonical rows
- listening-window evidence can be generated for bounded date ranges without rescanning raw JSON
