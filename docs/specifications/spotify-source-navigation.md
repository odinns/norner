# Spotify Source Navigation

## Start here

Primary input is Spotify Extended Streaming History from Download Your Data.

Use the extracted export root or the `Spotify Extended Streaming History` folder directly. The importer reads the raw JSON files. It does not read derived SQLite experiments, dashboards, or cleaned analysis dumps.

## Canonical source

- `Spotify Extended Streaming History/Streaming_History_Audio_*.json`
- `Spotify Extended Streaming History/Streaming_History_Video_*.json`

Spotify documents `ts` as the UTC time when the stream ended. Norner stores that as `ended_at` and keeps the original string as `source_ts`.

Reference:

- https://support.spotify.com/us/article/understanding-your-data/

## Non-canonical v1 sources

- `spotify_history.db` is derived analysis output
- `Spotify Account Data/StreamingHistory_*.json` is the smaller account-data history, not v1 source truth
- Spotify Web API recently played data is forward-sync material, not historical backfill

API forward sync can come later. The recently played endpoint is useful for tails, but it is limited and not a lifetime export.

References:

- https://developer.spotify.com/documentation/web-api/reference/get-recently-played
- https://developer.spotify.com/documentation/web-api/concepts/authorization

## Source layout or access model

- extracted export root
- direct `Spotify Extended Streaming History` folder
- audio JSON files
- video JSON files

## Important entities

- source sets
- listening events
- source observations

## Traversal rules

- import all audio and video streaming history rows
- derive event kind from source file and payload fields
- preserve track, podcast, episode, show, audiobook, platform, country, skip, offline, shuffle, private-session, and raw payload fields
- keep IP address and user agent in canonical rows because the export contains them, but do not print row dumps in diagnostics

## Safe access rules

- keep raw exports under ignored local source storage
- treat listening history, IP addresses, and private-session flags as sensitive
- resolve handoff and evidence windows from canonical rows, not by rescanning raw JSON

## Parser notes

- v1 uses native JSON decoding per file
- no streaming JSON dependency in this slice
- malformed JSON fails loudly
- missing Extended Streaming History JSON fails loudly

## Bottom line

Spotify is a listening timeline source. It can say what played, when it ended, and how the client reported the play. It cannot say what anyone felt. That judgment belongs downstream, with other evidence attached.
