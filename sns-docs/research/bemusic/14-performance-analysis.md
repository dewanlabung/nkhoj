# BeMusic — Performance Analysis

Scope: `bemusic/app/**` and `bemusic/common/foundation/src/**`, read-only reverse-engineering. Labels: **VERIFIED** (code read and confirmed), **ASSUMPTION** (inferred, not fully traced), **NEEDS DEEPER REVIEW**.

## Findings table

| # | Area | Finding | Severity | Status |
|---|---|---|---|---|
| P1 | N+1 risk | List/paginate services (`PaginateTracks`, `PaginateAlbums`) consistently eager-load (`with()`/`withCount()`) before mapping to API resources — **no N+1 found** in the sampled list endpoints | — (positive) | VERIFIED |
| P2 | N+1 guard-rail | `Model::preventLazyLoading(!app()->isProduction())` in `AppServiceProvider::boot()` throws on lazy-loaded relations **outside production only** — catches N+1 in dev/CI but silently allows it (no throw, just a query) if one slips through to prod | **Medium** (process gap, not a bug) | VERIFIED |
| P3 | Synchronous external API call on the read path | `AlbumLoader::load()` calls `MusicMetadataProvider::importAlbum()` synchronously inside the `albumPage` request when `$album->needsUpdating()`, i.e. a user's page view can block on a live Spotify/Deezer HTTP call | **Medium** | VERIFIED |
| P4 | Queueing | Laravel Scout's `queue` config defaults to `false` (`vendor/laravel/scout/config/scout.php:45`, `env('SCOUT_QUEUE', false)`) and the app's own `common/foundation/config/scout.php` does not override it — every `Searchable` model save (Track/Album/Artist/User, via `BaseUser`'s `Searchable` trait and presumably the music models) **reindexes synchronously inside the request** unless `SCOUT_QUEUE=true` is set at the environment level | **Medium–High** | VERIFIED (config default), environment value **NEEDS DEEPER REVIEW** (no `.env` present in this workspace) |
| P5 | Queueing (positive) | Thumbnail generation (`CreateThumbnailForUploadedFile`), CSV exports (`BaseCsvExportJob`, `ExportUsersCsv`, `ExportRolesCsv`), and several notifications implement `ShouldQueue` | — (positive) | VERIFIED |
| P6 | Caching | `Cache::remember()` is used for genuinely expensive/external-bound reads: Spotify global charts (`SpotifyCharts::getData`, 6-day TTL), per-model "radio" recommendations (`RadioController::getRecommendations`, 2-day TTL), Deezer radio genres (`DeezerGenre`) | — (positive) | VERIFIED |
| P7 | Caching (config) | Default cache store is `file` (`common/foundation/config/cache.php:4`, `env('CACHE_STORE', 'file')`) | **Medium** (scalability) | VERIFIED |
| P8 | Pagination | All sampled listing endpoints (tracks, albums, playlists, user-library tracks/albums) go through a shared `Datasource`/`Paginator` abstraction with `per_page` capped at `max:100` in controller validation (`TrackController::index`, `AlbumController::index`, `PlaylistController::index`) — no unbounded `get()`/`all()` found on a user-facing listing endpoint | — (positive) | VERIFIED |
| P9 | Query pattern needing an index | `FetchContentForChannelFromLocal::nonEmptyGenres()` joins `genres` to `genreables`, `GROUP BY genres.id`, `ORDER BY COUNT(genreables.genre_id) DESC` — a join+aggregate+sort with no visible covering index in the code sampled | **Medium** | VERIFIED query shape; actual index presence is a DB-schema question — **defer to database-analysis findings** |
| P10 | Query pattern (raw SQL "case" position updates) | `PlaylistTracksOrderController`/`ChannelContentOrderController` build `UPDATE ... SET position = (case $queryPart end)` from a loop of IDs (bulk positional reorder) — functionally fine and a reasonable single-query bulk-update pattern, but worth confirming an upper bound on list size (no server-side cap seen on number of track IDs in a single reorder call) | **Low** | VERIFIED pattern; no cap found — **NEEDS DEEPER REVIEW** for very large playlists |
| P11 | Horizon/Pulse | No `config/horizon.php` or `config/pulse.php` is published in the app (`config/` / `common/foundation/config/`); both packages are present in `composer.json` (`laravel/horizon ^5.3`, `laravel/pulse ^1.4`) but run on **vendor defaults only** — no evidence of custom supervisor/queue-worker tuning or Pulse recorder configuration for this app's actual workload | **Low–Medium** (operational readiness, not a code defect) | VERIFIED absence of app-level config; whether this is intentional (defaults are fine) or an oversight is **ASSUMPTION** |

## Detailed findings

### P1/P2 — N+1 posture
Sampled list/paginate services eager-load relations up front:
- `PaginateTracks::asPaginator()` (`app/Services/Tracks/PaginateTracks.php:38-41`): `->with('album.artists')->with(['artists','genres','uploadedSrc'])->withCount(['likes','reposts'])` before pagination, then maps items through `TrackLoader::toApiResource()`.
- `PaginateAlbums::asPaginator()` (`app/Services/Albums/PaginateAlbums.php:50-80`): `->with(['artists'])`, conditional `withCount('tracks')`, and a scoped `with(['tracks' => ...->with(['artists','uploadedSrc'])])` when tracks are requested inline — avoids per-row relation hits.
- `AlbumLoader::load()` (`app/Services/Albums/AlbumLoader.php:27-33`) uses `$album->load([...])` / `$album->loadCount([...])` for the single-resource page view.

This is the correct Eloquent pattern and should be the template adopted in the new platform's feed/list services.

The codebase also enforces `Model::preventLazyLoading(!app()->isProduction())` in `app/Providers/AppServiceProvider.php` — an excellent, cheap guard-rail that turns any accidental lazy-loaded relation into a hard exception during local dev/CI/tests. The caveat (P2) is that this protection is explicitly **disabled in production** (standard Laravel advice, to avoid crashing users on an edge case caught too late), meaning an N+1 that wasn't exercised in tests can still ship and simply degrade performance silently rather than erroring. **Recommendation:** keep this exact guard-rail in the new platform, and pair it with either (a) CI running with `APP_ENV=testing` so the guard is active for the full test suite, or (b) a periodic slow-query-log / APM check (Pulse, Telescope, or equivalent) specifically watching for query-count-per-request outliers in production.

### P3 — Synchronous third-party fetch on `albumPage` request
`app/Services/Albums/AlbumLoader.php:20-26`:
```php
if ($loader === 'albumPage' && $album->needsUpdating()
    && ($updatedAlbum = (new MusicMetadataProvider())->importAlbum($album))) {
    $album = $updatedAlbum;
}
```
When a visited album is stale per `needsUpdating()`, the **user's own page-view request** blocks on a live call out to Spotify/Deezer (`MusicMetadataProvider::importAlbum`) before the page can render. Under provider latency/outages this directly inflates p95/p99 response time for an ordinary content page, and a burst of visits to stale albums could pile up concurrent outbound calls. **Recommendation:** serve the cached/stale album immediately and refresh asynchronously (dispatch a queued job when `needsUpdating()` is true, update on completion), matching the caching pattern already used correctly for charts/recommendations (P6).

### P4 — Scout search indexing defaults to synchronous
Laravel Scout's own default config (`vendor/laravel/scout/config/scout.php:45`) sets `'queue' => env('SCOUT_QUEUE', false)`. The app publishes `common/foundation/config/scout.php` but that file only adds `scout_mysql_mode`, `disable_scout_auto_sync`, and driver-specific (`meilisearch`/`tntsearch`) settings — it does **not** set `queue`, so the vendor default stands unless `SCOUT_QUEUE=true` is set in the deployment's actual `.env` (not present in this read-only workspace, so the live value could not be confirmed — flagged as **NEEDS DEEPER REVIEW** for the specific environment, but the **code-level default is verified**). If left at the default, every save of a `Searchable` model (tracks, albums, artists, users via `BaseUser`) triggers a **synchronous** call to the configured search engine (Algolia/Meilisearch/Elasticsearch/TNTSearch) inside the HTTP request that created/updated the record — directly adding external-service latency to write paths like track/album upload and profile edits.

**Recommendation:** set `SCOUT_QUEUE=true` (or the new platform's equivalent) by default in production config, and treat synchronous search indexing as a reviewable exception, not the default — mirroring the `ShouldQueue` discipline already correctly applied to thumbnails/CSV exports (P5).

### P6/P7 — Caching strategy and store
What's cached, and for how long, is well-targeted at genuinely expensive/external calls:
- `SpotifyCharts::getData()` (`app/Services/Providers/Spotify/SpotifyCharts.php:107-117`): `Cache::remember('charts-spotify-com-service.spotify.com', now()->addDays(6), ...)` around a live Spotify charts fetch.
- `RadioController::getRecommendations()` (`app/Http/Controllers/RadioController.php:25-37`): per-model recommendations cached 2 days, keyed by `radio.{morphClass}.{id}`.
- `DeezerGenre` radio-groups cache (`app/Services/Providers/Deezer/DeezerGenre.php:18`).

No invalidation strategy beyond TTL expiry was found for any of these — acceptable for third-party chart/recommendation data that changes slowly, but worth being explicit about in the new platform's cache design (TTL-only vs. tag-based invalidation, chosen deliberately per cache entry rather than copied by habit).

The cache **store** itself defaults to `file` (`common/foundation/config/cache.php:4`). A file-based cache is fine for a single-box deployment but has two concrete costs at scale: (1) it is **not shared** across multiple app servers — each instance builds/holds its own copy of the same "radio recommendations" / "Spotify charts" entries, multiplying the exact external calls this caching is meant to avoid, and each instance can serve stale/inconsistent data relative to its siblings; (2) filesystem I/O is slower than an in-memory store under concurrent load. **Recommendation:** default `CACHE_STORE` to `redis` (already a `predis/predis` dependency in `composer.json`) for any horizontally-scaled deployment target, reserving `file`/`array` for local dev only.

### P8 — Pagination discipline
Every sampled listing endpoint validates and caps page size before building the query:
- `TrackController::index`, `AlbumController::index`, `PlaylistController::index`: `'per_page' => 'integer|min:1|max:100'`.
- `UserLibraryTracksController::index`/`UserLibraryAlbumsController::index`: fixed `perPage = 30`.

All of them delegate to the shared `Datasource`/`Paginator` classes (`common/foundation/src/Database/Paginator.php`) rather than calling `->get()`/`->all()` on a user-facing collection. No unbounded listing endpoint was found in the sampled controllers. **Adopt the "validate and cap `per_page` in the FormRequest/controller, route everything through one paginator abstraction" pattern as-is.**

### P9 — Aggregate query without a visibly dedicated index
`app/Services/Channels/FetchContentForChannelFromLocal.php:145-155`:
```php
Genre::select('genres.*')
    ->join('genreables', 'genres.id', '=', 'genreables.genre_id')
    ->groupBy('genres.id')
    ->orderBy(DB::raw('COUNT(genreables.genre_id)'), 'desc')
    ->orderBy('popularity', 'desc')
    ->limit(20)
    ->get();
```
This is a join + `GROUP BY` + aggregate `ORDER BY` + secondary sort, run presumably on every "non-empty genres" content-channel resolution. Whether `genreables.genre_id` carries a usable index (as opposed to only `genreable_id`/`genreable_type`) is a schema question outside this controller-level pass — flagged here as a query *shape* worth cross-checking against the database-analysis findings for a composite/covering index on `genreables(genre_id)` (and ideally `(genre_id, genreable_type)` if the polymorphic type also needs filtering elsewhere).

### P10 — Unbounded bulk reorder
`PlaylistTracksOrderController`/`ChannelContentOrderController` (`common/foundation/src/Channels/ChannelContentOrderController.php:33` and the app equivalent) build a single `UPDATE ... SET position = (CASE id WHEN ... END)` from the full list of reordered IDs in one request. This is a reasonable, single-round-trip pattern for small-to-medium lists (most playlists), but no explicit upper bound on the number of IDs accepted per call was found in the sampled code — an extremely large playlist (or a crafted request) could produce a very large single `CASE` expression. **Recommendation:** cap the batch size server-side (reject or chunk requests beyond e.g. 500–1000 items) regardless of how large playlists are allowed to grow.

### P11 — Horizon/Pulse present but unconfigured at the app layer
`composer.json` requires `laravel/horizon` and `laravel/pulse`, but no `config/horizon.php` or `config/pulse.php` override was found under `config/` or `common/foundation/config/` — meaning (absent a config file this read-only pass couldn't see, e.g. one generated at deploy time outside the repo) both run on **package defaults**: Horizon's default queue/supervisor topology and Pulse's default recorders, not anything tuned to BeMusic's actual job mix (thumbnails, CSV exports, notifications, and — if P4 isn't addressed — Scout indexing). This isn't necessarily wrong (defaults are a legitimate starting point), but it means there's no verified evidence of deliberate production capacity planning (worker counts, queue priorities/balancing between e.g. a `default` queue and a hypothetical `search`/`thumbnails` queue) baked into the reference app. **Recommendation:** for the new platform, publish and deliberately tune `horizon.php` (separate queues/priorities for user-facing vs. background work, e.g. keep search indexing off the same queue as password-reset emails) and `pulse.php` (at minimum enable slow-query and slow-job recorders) rather than inheriting framework defaults silently.

## Positive findings (summary)

1. List/paginate services eager-load consistently — no N+1 found in the sampled endpoints (P1).
2. `Model::preventLazyLoading()` gated to non-production is a cheap, effective dev-time N+1 trip-wire (P2).
3. Expensive external-API-backed reads (Spotify charts, radio recommendations, Deezer genres) are cached with sensible multi-day TTLs (P6).
4. Thumbnail generation, CSV exports, and several notifications are correctly queued (`ShouldQueue`) rather than run inline (P5).
5. Every sampled listing endpoint caps `per_page` and goes through one shared pagination abstraction — no unbounded collection loads found (P8).
6. `predis/predis` is already a dependency, so moving the cache store to Redis (P7's recommendation) requires configuration only, not a new dependency.

## Unresolved / needs deeper review
- Actual production value of `SCOUT_QUEUE` and `CACHE_STORE` for the live BeMusic deployment (no `.env` present in this workspace) — code-level defaults are verified; live configuration is not (P4, P7).
- Whether `genreables.genre_id` (and related polymorphic join columns used elsewhere in `Channels`/`Votes`/`Comments` modules) has a matching index — hand off to the database-architecture research track (P9).
- Whether any server-side cap exists on bulk reorder payload size, and what BeMusic's largest real-world playlist sizes look like in practice (P10).
- Whether Horizon/Pulse are configured outside the repository (e.g. via a deploy-time `.env`/published config not present in this workspace) — absence here is evidence of "not found in-repo," not proof of "never configured" (P11).
