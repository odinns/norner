# Norner System Spec

Norner is a local Laravel application for turning personal archives into an evidence store.

The job is simple: stop treating life exports as one-off piles of JSON, CSV, mailboxes, screenshots, and old databases. Import them once, preserve provenance, then let later biography and judgment work operate on bounded evidence instead of rummaging through raw archives every time.

Norner supports:

- bounded intake of private and public source material
- source-specific import into canonical MySQL tables
- auditable runs, artifacts, and provenance links
- cross-source search
- evidence-bound biography reconstruction
- LLM-WIKI-style runtime memory for persona, voice, decisions, and supported Q&A
- evidence-backed decision and judgment capture
- template-driven presentation publishing through Mimir

Norner is not a wiki. `wiki/` is generated output. The system of record is the database plus the original source archives and external references.

## Current Implementation

The current app is backend-first and CLI-first. That is deliberate. The evidence contracts need to be boring and correct before a UI starts bending the shape of the system.

Implemented:

- Laravel 13 application
- MySQL canonical storage
- intake records
- run/event/artifact/provenance infrastructure
- importer commands and actions
- source handoff builders
- Scout/Meilisearch search projection
- Gmail OAuth/API import and triage
- Pest feature/unit/architecture tests
- PHPStan, Pint, and Rector gates

Still rough or intentionally deferred:

- Mimir web UI
- durable Muninn biography workbench
- full Huginn personality synthesis beyond the repo-local skill
- judgment records for decisions, observations, contradictions, corrections, and promoted outputs
- generic public importers for Monique and FidoNet companion databases

## Core Concepts

### Norner

The application itself.

Responsible for:

- orchestration
- lifecycle management
- coordinating source import, search, evidence, and presentation flows

### Intake

The shallow boundary where source material enters the system.

Intake records:

- source type
- access mode
- concrete source locator
- accepted scope
- importer options
- review manifest path

Intake does not normalize source content. It records what was accepted, then hands a bounded payload to the importer. If this boundary gets vague, everything downstream starts guessing. That way lies spreadsheet archaeology.

### Import

The source-specific normalization layer.

Importers:

- read one accepted source shape
- preserve source ids and timestamps
- write canonical source-prefixed tables
- record import runs and artifacts
- remain idempotent across reruns
- avoid destructive deletion when later exports are thinner
- emit enough scope for a handoff

Import is source-specific on purpose. A fake universal importer would mostly be a place to hide bugs.

Current source families:

- ChatGPT
- Facebook
- X/Twitter
- LinkedIn
- Instagram
- Gmail
- Apple Messages
- Apple Health
- Spotify Extended Streaming History
- Wayback Machine
- media collection bridge from Monique/mostly-unique
- FidoNet bridge from GoldED/FidoNet

### Source Handoffs

A handoff is a bounded compile/evidence contract over canonical rows.

It says:

- which source is involved
- which run owns the slice
- which canonical tables matter
- which row set or source-set ids define the boundary
- how many rows are inside the slice

The handoff is not source data. It is the label that lets later biography tooling work from the right canonical slice without rescanning raw archives or querying too broadly.

### Agent Work Modes

Muninn, Huginn, and Mimir are repo-local agent skills and work modes. They are not Laravel subsystems that get to own truth. They read bounded Norner evidence, write reviewable outputs, and keep source support visible.

### Muninn

The evidence-bound biography mode.

Responsible for:

- dated facts
- events
- timeline candidates
- people
- places
- arcs
- relationships
- evidence bundles
- source maps
- unresolved gaps

Principles:

- all claims must be traceable to sources
- chronology is primary
- contradictions are surfaced, not smoothed away
- interpretation is constrained
- personality inference is out of scope

### Huginn

The LLM-WIKI-style runtime memory mode.

Responsible for:

- source summaries
- concepts
- decisions
- annotations
- supported Q&A outputs
- recurring behaviors
- preferences
- working style
- persona and voice pages
- thematic clusters
- evolving self-models
- deterministic personal memory review packs

Principles:

- interpretation is allowed
- outputs must be evidence-supported
- synthesis across sources is expected
- Huginn must not overwrite Muninn's factual boundary
- review packs are generated artifacts, not canonical source search
- generic trait sludge is deleted, not polished

### Judgment Records

The evidence-backed memory layer for decisions and recurring judgment.

Responsible for:

- decision candidates
- accepted decisions
- observations before synthesis
- contradictions
- user corrections
- promoted Q&A or analysis outputs

Principles:

- records are derived unless they are explicit user corrections
- accepted decisions need support
- observations come before personality claims
- contradictions are review targets, not prose problems
- generated markdown is output, not authority

### Mimir

The template-driven publisher mode.

Responsible for:

- static sites and views
- timelines and source exhibits
- arc and review pages
- presentation-ready summaries
- template-backed output from Muninn and Huginn work

Mimir does not own core domain logic. It publishes views from supported outputs instead of letting presentation copy become source truth.

## System Lifecycle

### 1. Intake

Raw material or source descriptors enter the system.

Examples:

- local archive paths
- extracted provider exports
- Apple Messages `chat.db`
- Apple Health XML
- Gmail API query scopes
- Wayback host/prefix/exact URL scopes
- external database connection descriptors

Output:

- intake record
- review manifest
- importer dispatch payload

### 2. Import

The source-specific importer normalizes the accepted source into canonical rows.

Examples:

- Gmail message and thread rows
- Facebook Messenger threads and posts
- LinkedIn positions, messages, recommendations, and endorsements
- Twitter authored tweets and media refs
- Apple Messages conversations and participants
- Apple Health records and workouts
- Spotify listening events
- Wayback captures

Output:

- source-prefixed canonical tables
- source-set or observation rows where needed
- run/event/artifact rows
- provenance links where applicable

### 3. Search Projection

Search builders turn canonical rows into disposable `search_documents` rows and Scout/Meilisearch documents.

Search projection is derived state. Rebuild it when the canonical rows or builders change.

### 4. Handoff

`handoff:*` commands produce bounded `WikiCompilationHandoffData` payloads from canonical rows.

The downstream layer should consume handoffs instead of raw archives.

### 5. Muninn Processing

Muninn resolves evidence into biography-facing structures:

- event candidates
- timelines
- people and place references
- arcs
- evidence bundles

This layer is specified and partly scaffolded, but the durable workbench is still upcoming.

### 6. Judgment Capture

Judgment records capture decisions, observations, contradictions, corrections, and promoted analysis outputs.

This layer turns useful accumulated judgment into queryable derived state while keeping source support visible.

### 7. Huginn Processing

Huginn applies the LLM-WIKI runtime pattern to evidence-supported source summaries, decisions, persona and voice observations, Q&A outputs, annotations, health checks, and generated review artifacts such as the personal memory pack.

This layer comes after the evidence contracts are solid enough to keep interpretation honest.

### 8. Presentation

Mimir will publish static presentation layers from Muninn and Huginn outputs once the source support is strong enough.

Until then, the useful surfaces are CLI commands, MySQL, generated handoffs, search, and review artifacts.

## Data Strategy

Tracked in git:

- application code
- migrations
- tests
- configuration templates
- specs and docs

Never tracked in git:

- raw archives
- extracted exports
- OAuth tokens
- credentials
- generated markdown
- run artifacts
- database dumps

Local ignored roots:

- `data/`
- `wiki/`

Canonical imported source truth lives in MySQL. Generated markdown is output, not source truth.

## Application Structure

Use Laravel conventions. Do not add artificial domain architecture when the framework already gives good places to put things.

Current important areas:

- `app/Actions/Import/`
- `app/Actions/Intake/`
- `app/Actions/Gmail/`
- `app/Console/Commands/`
- `app/Data/`
- `app/Models/`
- `app/Search/`
- `app/Services/Gmail/`
- `app/Services/Norner/`
- `app/Services/Wayback/`
- `database/migrations/`
- `tests/Feature/`
- `tests/Unit/`
- `tests/Architecture/`

## Dependency Rules

Allowed:

- commands call actions
- import actions write canonical source tables
- handoff actions read canonical rows
- search builders read canonical rows and write derived search documents
- Muninn consumes canonical rows and handoffs
- judgment records consume source evidence, Muninn evidence bundles, validated generator output, and explicit corrections
- Huginn consumes judgment observations and evidence-supported outputs
- Mimir consumes Muninn/Huginn outputs and backend contracts

Forbidden:

- importers writing biography/personality conclusions
- Muninn or Huginn fetching raw external data directly
- accepted decisions or personality claims without support
- manual wiki edits as the correction mechanism
- source-specific branching monoliths
- Mimir owning core domain rules
- generated claims without provenance

## Provenance

Every derived or claim-bearing output must be traceable to:

- source row or evidence bundle
- import/process run
- origin file, API scope, or external reference

Applies to:

- events
- arcs
- observations
- patterns
- decisions
- contradictions
- corrections
- compiled pages
- review bundles

## AI Integration

AI usage must be:

- orchestrated by code
- logged
- repeatable enough to audit
- tied to runs and outputs
- constrained by evidence

AI outputs are candidates and interpretations. They are never silent truth.

## Guiding Principles

- keep biography and personality separate
- preserve provenance everywhere
- keep source boundaries explicit
- import broadly enough to preserve truth, then select downstream
- favor clarity over cleverness
- prefer source-specific correctness over fake universal models
- prioritize usefulness over completeness
