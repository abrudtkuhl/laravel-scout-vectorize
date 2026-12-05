# Changelog

All notable changes to `laravel-scout-vectorize` are documented here.

## [0.1.0] - 2026-12-04

### Added

- Laravel Scout engine for Cloudflare Vectorize.
- OpenAI embeddings with configurable model and dimensions.
- One Vectorize index per searchable model, resolved from `searchableAs()`.
- `where`, `whereIn`, `whereNotIn` and Scout 11 comparison operators mapped to Vectorize metadata filters.
- Artisan commands for documents and indexes.
- Configurable top-K, returned metadata and HTTP timeout.
- Test suite covering the client, engine, embedder, service provider and commands.

### Fixed

- Uses the current Vectorize V2 REST endpoints (`/upsert`, `/query`, `/delete_by_ids`, `/list`).
- Upserts vectors as newline-delimited JSON.
- Reads matches from the `result.matches` response envelope.
- Maps results to models in a single database query instead of one query per match.
- Supports Laravel 13 and Scout 11, including Scout 11's structured `where` clauses.
- Does not send the unsupported `namespace` query option to the Vectorize REST API.
