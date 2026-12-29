# BeMusic — System Overview

## What it is

Laravel BeMusic is a commercial (CodeCanyon-licensed, purchase-code gated) music-streaming platform: catalog (tracks/albums/artists/genres/tags), playlists, listening history, favorites/reposts, artist "Backstage" verification requests, curated "Channels," search, subscriptions/billing, and an admin area — built on Laravel 12 / PHP 8.2+.

Verified via `bemusic/composer.json`, `bemusic/package.json`, and direct directory inspection, 2026-12-29.

## Two-package structure

- **`bemusic/app`** — the music-specific product application. 185 PHP files, 15,453 lines (`app/` only). Controllers, Services, Models, Resources, Policies, Console Commands specific to music streaming.
- **`bemusic/common/foundation`** — a git submodule (`common/foundation`, repo `RamunasO/common-new`), 677 PHP files. A generic "platform core" this vendor reuses across its product line: Auth (Fortify-driven), Billing/Subscriptions, Permissions/Roles, Files (uploads, S3, resumable Tus), Images, Search (Scout drivers), Websockets (pluggable broadcast providers), Notifications, Comments, Votes, Workspaces, Localizations, AI (present but not deeply researched this pass), Admin/Analytics, Settings.

## Stack (verified)

- Backend: Laravel ^12.0, PHP ≥8.2, Sanctum, Fortify, Socialite, Horizon, Pulse, Scout (MySQL fulltext default; Algolia/Elasticsearch/Meilisearch opt-in), Reverb/Pusher/Ably (pluggable broadcast), Sentry, Clockwork, intervention/image, james-heinrich/getid3, moneyphp/money.
- Frontend: React 19 + React Router 7 (client-side SPA, no SSR/Inertia), TanStack Query, Zustand, Tailwind 4, Vite 8. API contract generated via `dedoc/scramble` (OpenAPI) → `orval` (typed TS client).
- Database: 252 total migrations (105 app + 147 foundation). Zero enforced foreign keys anywhere (see `07-database-schema.md`, `08-database-relationships.md`).
- Testing: `tests/` contains only unmodified Laravel skeleton stubs — essentially no real coverage (see `16-code-quality-and-technical-debt.md`).

## Role in this project

BeMusic is researched as a **functional/architectural reference**, not copied — see `.claude/CLAUDE.md` and `sns-docs/architecture/cross-system-analysis/` for what's adopted, what's excluded, and why, compared against the earlier Sngine research.

## Index

See `20-file-reference-index.md` in this directory for the full source-area → finding-doc map.
