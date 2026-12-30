# BeMusic — Controller → Service → Model Flow & Functional/Domain Architecture

Research scope: `sngine/bemusic/app/{Http,Services,Models,Policies}` (the music-domain application layer). Read-only research; nothing under `bemusic/` was modified. BeMusic is a licensed CodeCanyon product — no large verbatim code blocks are reproduced below, only short illustrative fragments and paraphrased logic.

Label legend used throughout: **VERIFIED** (read the actual file), **ASSUMPTION** (inferred, not directly confirmed), **RECOMMENDATION** (advice for the independent SNS platform), **UNRESOLVED** (not established in this pass).

---

## A. The actual Controller → Service → Model pattern

**VERIFIED, from reading ~20 controllers and ~25 service classes.** BeMusic is not "fat controller" Laravel. The consistent shape is:

1. **Controller action**: resolves route-model-bound Eloquent models, authorizes (`Gate::authorize(...)` or `$this->authorize(...)` — see inconsistency below), validates input (inline `$request->validate([...])` or a `FormRequest`), and delegates the actual work to a single-purpose **Service** class, almost always instantiated as `app(ServiceClass::class)->execute(...)` or `new ServiceClass()`.
2. **Service class**: one class per operation (`CrupdateAlbum`, `DeleteArtists`, `PaginateTracks`, `LogTrackPlay`, `ApproveBackstageRequest`, …), each with a single public `execute()` (or domain-named) method. Services call Eloquent models directly, occasionally raw `DB::table(...)` for pivot-table bulk operations.
3. **Loader classes** (`TrackLoader`, `AlbumLoader`, `ArtistLoader`, `PlaylistLoader`, `UserProfileLoader`, `GenreToApiResource`): a second service family, responsible only for turning a model (or paginated query) into an **API-resource shape**, parameterized by a `loader` name/context (e.g. `'trackPage'` vs `'editTrackDatatable'` vs `'editAlbumPage'`) that changes which relations/fields are included. This `loader` string is the same value later written into the SPA's `bootstrapData.loaders.<name>` payload (see `09-frontend-and-blade-architecture.md`), so one backend method serves both the page's initial SSR-ish bootstrap and subsequent `fetch()` calls from the SPA.

Example (paraphrased, not verbatim) — `TrackController::show()` (`app/Http/Controllers/TrackController.php:60-72`):
```php
Gate::authorize('show', $track);
$loader = request('loader', 'trackPage');
$data = (new TrackLoader())->load($track, $loader);
return $this->clientSideOrPrerenderedResponse(['loader' => $loader, 'data' => $data]);
```
This exact three-step shape (authorize → loader-aware service call → `clientSideOrPrerenderedResponse`) repeats verbatim in `AlbumController::show`, `ArtistController::show`, `PlaylistController::show`, `UserProfileController::show` — VERIFIED by direct comparison of all five files.

**Does the controller delegate cleanly, or is there logic leakage?** Mostly clean. Two real exceptions found:

- `PlaylistTracksController::updateImage()` (`app/Http/Controllers/PlaylistTracksController.php:61-74`) contains actual business logic (fallback playlist-cover selection: first track's image, else its album's image) living directly in the controller rather than in a service — **VERIFIED leakage**, minor.
- `PlaylistController::store`/`update` (`app/Http/Controllers/PlaylistController.php:75-109`) build and save the `Playlist` model directly from the controller (`$request->user()->playlists()->create(...)`, `$playlist->fill(...)->save()`) instead of going through a `CrupdatePlaylist` service — inconsistent with `CrupdateAlbum`/`CrupdateArtist`/`CrupdateTrack`, which all exist as dedicated service classes. **VERIFIED** (no `CrupdatePlaylist` class exists under `app/Services/Playlists`, which only has `DeletePlaylists`, `PaginatePlaylists`, `PlaylistLoader`).

**Authorization idiom is not consistent across the codebase** — VERIFIED: `AlbumController`, `TrackController`, `PlaylistController`, `LyricsController`, `GenreController`, `TagsController`, `BackstageRequestController` extend plain `Illuminate\Routing\Controller` and call the static `Gate::authorize(...)` facade; `ArtistController`, `WaveController`, `RadioController`, `RepostController`, `PlaylistTracksController`, `MinutesLimitController` extend `Common\Core\BaseController` and call the instance method `$this->authorize(...)`. Functionally equivalent (both resolve to the same Gate/Policy call), but it's two parallel idioms for the same thing in one codebase — a stylistic inconsistency, not a bug.
- **RECOMMENDATION**: the independent SNS platform should standardize on one authorization call style (a single `BaseController::authorize()` or a single policy of always using `Gate::authorize` in actions) and enforce it via static analysis/code review, to avoid this split.

### Requests / Resources / Policies conventions

- **`app/Http/Requests/*`** (`CrupdateBackstageRequestRequest`, `CrupdateChannelRequest`, `ModifyAlbums`, `ModifyArtists`, `ModifyPlaylist`, `ModifyTracks`, `ModifyUsers`) — VERIFIED only 7 `FormRequest` classes exist for the whole music domain; most `index`/simple `show` validation is done **inline** in the controller via `$request->validate([...])` rather than a dedicated Request class (seen in `TrackController::index`, `AlbumController::index`, `PlaylistController::index`, `LyricsController::index`, all with near-identical `query/per_page/page/sort/...` validation arrays). **RECOMMENDATION**: for the SNS platform, extract this repeated list/pagination validation shape into one reusable base `FormRequest` or a shared validation-rule-set helper rather than repeating the same array in every `index()` — reduces drift risk (the per-page max is `100` everywhere here, VERIFIED, but a copy-pasted rule is one typo away from an inconsistent cap).
- **`app/Resources/*`** — only one class, `TagResource.php`. Most "resourcing" of models for API output is actually done by the **Loader** classes (previous section) returning plain arrays/`toApiResource()` calls on the model itself, not `JsonResource` classes. **VERIFIED**: BeMusic's API-shaping convention is model-defined `toApiResource()` methods + context-aware Loader classes, with Laravel's own `JsonResource` used only for the one case (`TagResource`) and in `Common\Billing\Products\ProductResource` (framework-level, not app-level).
- **`app/Policies/*`** — one policy per model (`AlbumPolicy`, `ArtistPolicy`, `BackstageRequestPolicy`, `ChannelPolicy`, `GenrePolicy`, `LyricPolicy`, `PlaylistPolicy`, `TagPolicy`, `TrackPolicy`, `TrackCommentPolicy`, `AppUserPolicy`, `MusicUploadPolicy`), all extending a shared `Common\Core\Policies\BasePolicy` that provides `hasPermission($user, $permission)` and `deny($message, $extra)` helpers. Authorization checks are **permission-string based**, not simple role checks — e.g. `TrackPolicy::store()` (`app/Policies/TrackPolicy.php:38-71`) checks `tracks.create` / `music.create` / `music.update` permission strings, then separately enforces a **per-user upload-minutes quota** (`$user->getRestrictionValue('music.create', 'minutes')` compared against `SUM(duration)` of the user's own uploaded tracks) before allowing a new track — a real business rule inside a policy, not just yes/no authorization. Ownership-based authorization is layered on top of permissions almost everywhere: `TrackPolicy::show/update` (`:20-36`, `:73-88`) and `BackstageRequestPolicy::show/update/destroy` all check "does the caller have the blanket permission, **or** is this their own row / their own managed artist" — VERIFIED consistent pattern across policies.
  - **REUSABLE ENGINEERING CONCEPT**: permission-string checks (`hasPermission`) + quota checks (`getRestrictionValue`) + ownership fallback, all composed inside one Policy method, is a clean way to express "admins can do X unconditionally, regular users can do X only to their own resources and only up to their plan's quota" without scattering that logic across controllers. Directly reusable for the SNS platform's own tiered permissions (e.g. free vs. paid posting/upload limits).

---

## B. Functional / domain modules

### B.1 Music catalog — tracks, albums, artists, genres, tags

**VERIFIED relations** (`app/Models/Track.php:39-109`, `Album.php`, `Artist.php`): `Track belongsTo Album`, `Track belongsToMany Artist` (pivot `artist_track`, select-limited to `id,name,image_small,verified,disabled` to keep listing queries cheap), `Track morphToMany Tag` (`taggable`), `Track morphToMany Genre` (`genreable`), `Track belongsToMany Playlist` (pivot carries `position`), `Track morphOne/morphMany Like/Comment/Repost` via polymorphic `likeable`/`commentable`/`repostable`. `Album belongsToMany Artist` through `artist_album` with a `primary` pivot flag (first artist = primary). Tags and Genres are **both** implemented as separate polymorphic taxonomies (`taggable`/`genreable`) attachable to Track, Album, Artist, Playlist — i.e. two independent free-form/controlled vocabularies rather than one generic "category" system.

Controllers: `AlbumController`, `ArtistController`, `ArtistAlbumsController`, `Artist/ArtistTracksController`, `GenreController`, `TagsController`, `TagMediaController`, `TrackController`. CRUD write path for albums/tracks goes through `App\Services\Albums\CrupdateAlbum` and `App\Services\Tracks\CrupdateTrack` respectively; `CrupdateAlbum::execute()` (`app/Services/Albums/CrupdateAlbum.php:18-130`) is the richest example — in one transaction-less sequence it: fills inline album fields, resolves an `'artists' => ['CURRENT_USER', ...]` sentinel to "create-or-fetch the logged-in user's own Artist profile" (`Auth::user()->getOrCreateArtist()`), re-syncs the `artist_album` pivot (full delete+reinsert rather than `sync()`, to control the `primary` flag per row), syncs tags/genres via an `insertOrRetrieve()` "find-or-create by name" helper on the `Tag`/`Genre` models, delegates per-track creation/update/reordering to `CrupdateTrack` (passing the track's array index as its `number`), and — only for a **newly created, already-released** album — notifies the primary artist's followers (`ArtistUploadedMedia` notification, chunked 1000 at a time) that new media dropped.
- **REUSABLE ENGINEERING CONCEPT**: "fan out a creator's followers when the creator publishes" (chunked `Notification::send`) generalizes directly to a feed/notification fan-out for any SNS "creator posts something" event — the `chunkById(1000, ...)` guards against loading the whole follower list into memory, worth keeping.
- **LIMITATION**: `CrupdateAlbum` is not wrapped in a DB transaction despite touching 4+ tables (album row, `artist_album` pivot, tag/genre pivots, N track rows) — a mid-sequence failure (e.g. one bad track payload) can leave an album with inconsistent artist/tag associations. **RECOMMENDATION**: wrap the independent platform's equivalent multi-table write services in `DB::transaction()`.

### B.2 Playlists (incl. drag-reorder)

Controllers: `PlaylistController` (CRUD, follow/unfollow), `PlaylistTracksController` (add/remove tracks), `PlaylistTracksOrderController` (reorder). **VERIFIED order persistence**: the `playlist_track` pivot table has an integer `position` column. Reordering (`PlaylistTracksOrderController::change`, `app/Http/Controllers/PlaylistTracksOrderController.php:10-31`) takes a validated `ids: array of integers` (the new order, as the SPA would send after a drag-drop) and issues **one bulk `UPDATE ... CASE WHEN track_id=$id THEN $position END`** query per request — i.e. the entire new order is written in a single SQL statement rather than N row updates. Adding tracks (`PlaylistTracksController::add`, `:26-46`) first `increment('position', count($ids))` on all existing rows to make room at the front, then `sync()`s the new tracks in with `position => index+1`.
- Note on safety: the raw SQL is built with string interpolation of `$id`/`$position` (`app/Http/Controllers/PlaylistTracksOrderController.php:20-23`), but both values are constrained by the prior `'ids' => 'array', 'ids.*' => 'integer'` validation and a PHP-incremented integer counter, so this is **VERIFIED not exploitable** as currently written — but it is a fragile pattern (any future relaxation of that validation rule becomes a SQL-injection bug) rather than using parameter binding or `DB::raw('position = ?', ...)`.
- **REUSABLE ENGINEERING CONCEPT**: the "ordered many-to-many pivot + single bulk `CASE WHEN` reorder query" pattern generalizes to **any** user-curated ordered collection on the SNS platform (ordered photo albums, ordered "pinned posts", drag-sortable gallery items) and avoids N round-trips for a reorder.
- **RECOMMENDATION**: reproduce the pattern but build the `CASE` clause with parameter bindings (`DB::raw` placeholders + a bindings array) instead of string interpolation, even though today's inputs happen to be safe integers.

### B.3 Audio streaming/playback & waveform

`WaveController::show()` (`app/Http/Controllers/WaveController.php:21-75`) is **not** itself the audio-streaming endpoint (that's `PlayerTracksController`/`TrackFileMetadataController`, outside this agent's detailed scope — flagged for the queue/job researcher) — it serves **pre-computed waveform peak data** (`waves/$track->id.json`, stored on a configurable "wave storage disk" via `Track::getWaveStorageDisk()`) plus the **comments pinned to specific waveform positions** for that track (a `Comment` model with a `position` column, deduplicated to the latest comment per position via a `MAX(created_at)` self-join, capped at 30). This is the SoundCloud-style "comment pinned to a point on the waveform" feature.
- **REUSABLE ENGINEERING CONCEPT**: "polymorphic `Comment` with an optional numeric `position` field, scoped to a timeline/media position" is directly reusable for any SNS feature needing position-anchored annotation (video comments at a timestamp, image comments at an x/y point).
- **UNRESOLVED**: how/when `waves/$id.json` is generated (ffmpeg/getid3-based peak extraction likely happens in a queued job at upload time — out of this agent's scope, flagged for the jobs/queue researcher).

### B.4 Favorites/Likes & Reposts

`Like` (`app/Models/Like.php`) is a minimal polymorphic join table (`likeable_id`/`likeable_type`, no `updated_at`) attached via `morphToMany`/`morphOne` from `Track`/`Album`/etc. `Repost` (`app/Models/Repost.php`, controller `RepostController`) is the same shape but for reposting/resharing a Track or Album. `RepostController::toggle()` (`app/Http/Controllers/RepostController.php:64-96`) does simple existence-check-then-create-or-delete toggling.
- **SECURITY FINDING — VERIFIED, not just a style nit**: `RepostController::toggle()` calls `$this->middleware('auth');` **inside the action method body** (`app/Http/Controllers/RepostController.php:66`). In Laravel, controller middleware must be registered in the constructor (or via route-level `->middleware()`) to actually run *before* the action — calling `$this->middleware()` from inside an already-executing action is a documented no-op; it does not retroactively block the request. Checking the route registration (`routes/api.php:55` wraps the whole `v1` group in `['optionalAuth:sanctum', 'verified']` — i.e. **auth is optional at the route level**, not required) confirms this endpoint (`POST reposts/toggle`, `routes/api.php:169`) has **no actual authentication enforcement**. A guest request reaches `Auth::id()` (returns `null`) and `Repost::create(['user_id' => null, ...])` would execute — either inserting a `NULL`-owner repost row (if the `user_id` column is nullable) or throwing an unhandled DB exception (if it has a `NOT NULL`/FK constraint), neither of which is the intended "please log in" 401/419 response.
  - **RECOMMENDATION for the SNS platform**: never rely on `$this->middleware(...)` called from inside an action; require authentication either in the controller constructor (`__construct() { $this->middleware('auth'); }`) or at the route-definition level, and add a regression test that asserts a guest request to the reactions/repost-equivalent endpoint returns 401/419, not 200/500.
- **REUSABLE ENGINEERING CONCEPT**: Like/Repost generalize directly to a generic "reaction" and "share/reshare" primitive for the SNS platform — a `(user_id, reactable_type, reactable_id)` polymorphic table, toggled, is exactly BeMusic's `Like`/`Repost` shape and needs no music-specific redesign. `RepostController::index()` (`:16-62`) also shows a clean pattern for **merging two different underlying model types (album reposts + track reposts) into one chronologically-paginated feed** by partitioning a single `Repost` query by `repostable_type` and re-hydrating each half through its own Loader — directly applicable to a unified "activity" feed that mixes post types.

### B.5 Listening history & recommendations (Radio)

`TrackPlay` (model) + `TrackPlaysController` + `App\Services\Tracks\LogTrackPlay`: `LogTrackPlay::execute()` (`app/Services/Tracks/LogTrackPlay.php:16-61`) **rate-limits logging to once per user per track per rolling minute** (checked via a `whereBetween(now()-1min, now())` query before inserting), then on an actual log: inserts one `TrackPlay` row capturing `location` (GeoIP country from request IP), `platform`/`browser`/`device` (via `jenssegers/agent` UA parsing), and **separately increments denormalized `plays` counters** on `Track`, `Album`, and every attached `Artist`, plus the originating `Playlist` if the play came from one (`queueId` parameter, parsed as `"playlist.<id>"`).
- **LIMITATION — denormalized counter drift risk**: the `plays` increments are plain `Model::where(...)->increment(...)` calls, not wrapped in the same transaction as the `TrackPlay` insert, and not derived from `COUNT(track_plays)` at read time. If the increment step fails/is skipped for any reason (deploy mid-request, queue failure if this were ever moved to a job, etc.), `Track.plays`/`Album.plays`/`Artist.plays` silently drift from the true count of `track_plays` rows — the same class of integrity risk this project's own `engineering/security-audit.md`/CLAUDE.md flags for money-ledger balance columns. **RECOMMENDATION**: for the SNS platform's own engagement counters (post views, likes, etc.), either wrap the counter increment in the same transaction as the event-log insert, or treat the counter as a cache of `COUNT(*)` that can be rebuilt/reconciled from the log table — never the sole source of truth.
- **Radio / "recommendations" — VERIFIED NOT ML-based.** `RadioController::getRecommendations()` (`app/Http/Controllers/RadioController.php:19-52`) resolves a seed (artist/genre/track), then calls `App\Services\Providers\MusicMetadataProvider::getRecommendations($model)` (`app/Services/Providers/MusicMetadataProvider.php:220-231`), which does nothing more than **delegate to whichever external metadata provider is configured** (`SpotifyMetadataProvider` or `DeezerMetadataProvider`, chosen by the `metadata_provider` setting) and ask *that provider's* "related tracks" API, then persist whatever it returns into the local DB. The whole response is cached for **2 days per seed** (`Cache::remember("radio.$type.$id", now()->addDays(2), ...)`). There is **no in-house collaborative-filtering or ML recommendation model** in this codebase — "Radio" is a thin, cached proxy over a third-party API's own recommendation feature. Similarly, `GetSimilarArtists::execute()` (`app/Services/Artists/GetSimilarArtists.php:10-47`) — used for "similar artists" elsewhere — is explicitly **rule-based**: it counts shared genre tags between artists (`genreables` pivot `GROUP BY genreable_id ORDER BY count(*) DESC`) and returns the top-N artists with the most overlapping genres. No embeddings, no behavioral/collaborative signal.
  - **RECOMMENDATION**: if the independent SNS platform wants real recommendations (not just "borrow it from a third-party API"), that is new work, not something to port from BeMusic — document this explicitly as a greenfield decision rather than assuming BeMusic already solved it.

### B.6 User profiles & the "Backstage" artist-verification/upgrade flow

User profile: `ProfileDetails`/`ProfileImage`/`ProfileLink` models (one-to-one/one-to-many "extra profile data" tables kept separate from the core `User` table — a "core user row + satellite profile tables" split), surfaced through `UserProfile\UserProfileController` + `App\Services\Users\UserProfileLoader`. `UserProfileController::update()` (`app/Http/Controllers/UserProfile/UserProfileController.php:36-84`) is a good example of **one endpoint coordinating three different models in one request** (core `User` fields via `Common\Auth\Actions\UpdateUser`, `ProfileDetails` via `updateOrCreate`, and a full delete-then-recreate of `ProfileLink` rows) — a clean "profile aggregate" update pattern.

**Backstage requests** (`BackstageRequest` model, `BackstageRequestController`, `app/Services/Backstage/{CrupdateBackstageRequest,ApproveBackstageRequest}`) — VERIFIED this is a **moderated, admin-approved artist/creator-verification upgrade flow** with three distinct sub-flows keyed by a `type` column:
- `become-artist`: a regular user asks to become an Artist; on approval (`ApproveBackstageRequest::approveBecomeArtistRequest`, `app/Services/Backstage/ApproveBackstageRequest.php:34-51`) the system creates (or reuses) an `Artist` profile for them (`getOrCreateArtist()`), optionally marks it `verified` immediately if the admin checks `markArtistAsVerified`, and attaches a dedicated `artists` **Role** to the user (role-based gate, not just a flag) — guarded against double-creation (`if ($user->primaryArtist()) throw ...`).
- `verify-artist`: an already-artist user requests the blue-check equivalent; approval is a one-line `$artist->update(['verified' => true])`.
- `claim-artist`: a user claims an *existing, unclaimed* Artist profile (e.g. one auto-imported from Spotify); approval attaches the user to that artist via a pivot with a `role` column (defaults `'artist'`) — guarded against double-claiming the same artist.
- Every approval path converges on `$backstageRequest->fill(['status'=>'approved'])->save()` + a `BackstageRequestWasHandled` notification to the requester (approve **and** deny both notify — `BackstageRequestController::deny`, `:132-147`). `BackstageRequestPolicy` (`app/Policies/BackstageRequestPolicy.php`) gates `index`/`show`/`destroy` as "admin with `backstageRequests.*` permission, or the request's own owner" and `approve` as admin-only.
- **REUSABLE ENGINEERING CONCEPT — this is a strong, directly-portable pattern for the SNS platform's "verified creator" / "claim this business page" feature**: (1) one polymorphic-by-`type`-column request table rather than three separate tables, (2) a JSON `data` column for type-specific free-form payload (e.g. `passport_scan_id` for identity docs — surfaced back out through `FileEntry::find()` in `BackstageRequestController::show`, `:71-73`), (3) admin approve/deny actions that branch on `type` and perform the actual privilege grant (role attach, flag flip, ownership attach) atomically with the status change, (4) double-submission guards before granting. **RECOMMENDATION**: port the shape (request table + typed sub-handlers + role/claim side-effects on approval + notify-both-outcomes), not the artist-specific field names.
- **LIMITATION**: like `CrupdateAlbum`, `ApproveBackstageRequest::execute()` is not wrapped in a DB transaction despite doing multiple writes (request row, artist row/pivot, role pivot) per approval — a failure partway (e.g. notification send is **inside** the same method, after the saves, so that part is at least safely last) could leave a role attached without the request marked approved, or vice versa. **RECOMMENDATION**: wrap in `DB::transaction()`.

### B.7 Artist followers

`Artist\ArtistFollowersController::index()` (`app/Http/Controllers/Artist/ArtistFollowersController.php`) is a thin wrapper delegating to `ArtistLoader::loadArtistFollowers()`; the follow/unfollow actions themselves live on the generic `FollowersController` (referenced from `routes/api.php:165-166`, `users/{user}/follow` / `unfollow` — this is the **user-to-user** follow graph, reused as-is for artist pages since an `Artist` is attached to a `User` account). **VERIFIED** artist-following and user-following share the same underlying follower mechanism (`app/Models/User.php`'s follower relation, not re-investigated in full here — out of this agent's scope, consistent with the social-graph skill's territory) rather than a separate "artist fan" table — a good precedent: don't build a parallel follow system for "pages"/"creators" if the user-follow graph can be reused by attaching the creator/page identity to a `User` row.

### B.8 Admin area

`app/Services/Admin/GetAnalyticsHeaderData.php` is the only app-specific Admin service (implements the framework's `GetAnalyticsHeaderDataAction` contract) — it reports four headline counts (New users, New songs, New artists, Likes) over an admin-selected date range, each computed via a shared `Common\Database\Metrics\ValueMetric` helper. All other admin capability (the admin React pages under `resources/client/admin/*`: albums/artists/backstage-requests/channels/genres/lyrics/playlists/tags/tracks datatable pages, settings, reports) is **just the same CRUD controllers covered above, reached through an admin-only route/permission gate**, not a parallel admin-specific controller/service layer. **VERIFIED**: there is no `app/Http/Controllers/Admin/*` directory for music entities — admin and regular users share one controller per resource, differentiated purely by policy/permission checks (e.g. `TrackPolicy::index` allowing `music.view`/`music.update` permission holders to list *all* tracks, vs. a regular uploader only seeing their own via the `show`/`update` ownership branches).
- **REUSABLE ENGINEERING CONCEPT**: one controller + one policy per resource, with admin-vs-owner distinction expressed entirely in the policy, scales better than a parallel `Admin\*Controller` tree and avoids duplicating business logic — worth following for the SNS platform rather than Sngine's likely separate admin-panel code paths (cross-check against `sns-docs`/`engineering` Sngine findings when doing the comparison phase).

### B.9 Channels & Channel Presets

`Channel` (`app/Models/Channel.php`) extends the framework's `Common\Channels\BaseChannel` and is the app's one **generic curated-content container**: it can hold, via one shared polymorphic `channelable` pivot (with an `order` column), any mix of Artists, Albums, Tracks, Users, Genres, Playlists, **or nested child Channels** (`contentItemToApiResource()`, `:135-146`, dispatches by `model_type` to the matching Loader). A channel's content can be **manually curated** (items attached directly to the pivot) or **auto-populated** from an external source — `loadContentFromExternal()` (`:148-176`) dispatches on a per-channel `config.autoUpdateProvider` setting to `FetchContentForChannelFromSpotify`, `FetchContentForChannelFromDeezer`, or `FetchContentForChannelFromLocal` (e.g. "always show this Spotify playlist's tracks" or "always show the top-played local tracks"). So in this app's domain, a **"Channel" is a generic, optionally-externally-synced editorial/curated collection/landing surface** (used for the homepage, genre-browse pages, etc.) — not literally a "radio station" in the broadcast sense (that's the separate `RadioController`, B.5 above).

`App\Services\ChannelPresets::apply()` (`app/Services/ChannelPresets.php:28-51`) is an **install-time/onboarding helper**: it ships two JSON preset configs (`resource_path('defaults/channels/streaming-channels.json')` "like Spotify" vs. `sharing-channels.json` "like SoundCloud") merged with a shared base config, generates the actual `Channel` rows from that JSON via the framework's `GenerateChannelsFromConfig`, and — if the site's homepage is configured to show a channel — points the homepage setting at the newly generated channel. This is how a fresh BeMusic install gets a populated-looking homepage without any manual admin curation.
- **REUSABLE ENGINEERING CONCEPT**: (1) one polymorphic "channel/collection" model that can nest and that supports both curated and provider-synced content is a strong generalization for the SNS platform's own "curated feed / featured collection / discover shelf" needs — one data model instead of N bespoke "featured X" tables; (2) JSON-file "preset" configs applied at onboarding time to instantly populate a new install's homepage is directly reusable for the independent platform's own first-run/onboarding experience.
- **UNRESOLVED**: full internals of `Common\Channels\BaseChannel`/`GenerateChannelsFromConfig` and the `Datasource` pagination helper it relies on were only partially read (not in scope for this agent) — flagged for whoever does the deeper `common/foundation` service-layer pass.

### B.10 SEO: sitemap generation

`App\Services\SitemapGenerator extends Common\Admin\Sitemap\BaseSitemapGenerator` (`app/Services/SitemapGenerator.php`) feeds the base sitemap generator a **list of Eloquent query objects** (one per sitemap-worthy entity: Artists filtered to `fully_scraped=true OR spotify_id IS NULL` i.e. exclude partially-imported external artists, Albums with the same filter, all Tracks, **public** Playlists only, Genres, Users) plus a static-URL list built from every `Channel` via `UrlGenerator::channel()`. Confirms the sitemap purposely excludes non-public playlists and half-imported external catalog rows from search indexing. JSON-LD/structured-data confirmed present and is covered together with the rest of the SEO/meta-tag pattern in `09-frontend-and-blade-architecture.md` (the `resources/views/seo/*/seo-tags.blade.php` files, e.g. `schema.org/MusicRecording` on track pages).

### B.11 Background/queued processing (flagged only — out of this agent's detailed scope)

Observed invocations suggesting queued work exists elsewhere in the app (for the jobs/queue researcher to verify in depth): `LogTrackPlay` does synchronous GeoIP/UA lookups per play (candidate for moving to a queued job at higher traffic); `CrupdateAlbum`'s follower-notification fan-out (`Notification::send` inside a `chunkById` loop) runs synchronously in the request unless Laravel's notification/broadcast queueing is enabled at the channel level; waveform JSON generation (consumed by `WaveController`) was not found to be triggered anywhere in this agent's scope, strongly suggesting it happens in a queued job triggered elsewhere (upload pipeline) — **UNRESOLVED**, not located.

---

## Representative request flow diagrams

### 1. User plays a track (streaming + play-count + radio seed)

```mermaid
sequenceDiagram
    actor User
    participant SPA as React SPA (web-player)
    participant TC as TrackController
    participant WC as WaveController
    participant TPC as TrackPlaysController
    participant LTP as LogTrackPlay (service)
    participant DB as Database

    User->>SPA: opens a track page
    SPA->>TC: GET /v1/tracks/{track} (loader=trackPage)
    TC->>TC: Gate::authorize('show', $track)
    TC->>DB: TrackLoader->load(track, 'trackPage')
    TC-->>SPA: track JSON (+ bootstrapData on first load)
    SPA->>WC: GET /v1/tracks/{track}/wave
    WC-->>SPA: waveform peaks + pinned comments
    User->>SPA: presses play
    SPA->>TPC: POST /v1/tracks/{track}/plays {queueId}
    TPC->>TPC: Gate::authorize('show', $track)
    TPC->>LTP: execute(track, queueId)
    LTP->>DB: rate-limit check (1/min/user/track)
    alt not rate-limited
        LTP->>DB: insert track_plays row
        LTP->>DB: increment tracks.plays, albums.plays, artists.plays[, playlists.plays]
    end
    TPC-->>SPA: 200 OK
```

### 2. User creates a playlist and reorders its tracks

```mermaid
sequenceDiagram
    actor User
    participant SPA as React SPA
    participant PC as PlaylistController
    participant PTC as PlaylistTracksController
    participant PTOC as PlaylistTracksOrderController
    participant DB as Database

    User->>SPA: "New playlist"
    SPA->>PC: POST /v1/playlists {name, ...}
    PC->>PC: Gate::authorize('store', Playlist::class)
    PC->>DB: user->playlists()->create(...) [owner_id = current user]
    PC-->>SPA: playlist JSON
    User->>SPA: adds tracks
    SPA->>PTC: POST /v1/playlists/{id}/tracks {ids:[...]}
    PTC->>PTC: authorize('modifyTracks', playlist)
    PTC->>DB: increment existing positions, sync new tracks with position
    PTC-->>SPA: updated playlist
    User->>SPA: drag-reorders tracks
    SPA->>PTOC: PUT /v1/playlists/{id}/tracks-order {ids:[new order]}
    PTOC->>PTOC: authorize('update', playlist)
    PTOC->>DB: single bulk UPDATE ... CASE WHEN track_id=x THEN position END
    PTOC-->>SPA: success
```

---

## Labels summary for this file

**VERIFIED**: controller→service→loader pattern and its repetition across Album/Artist/Playlist/Track/UserProfile `show()`; two parallel authorization idioms (`Gate::authorize` vs. `$this->authorize`); `PlaylistController` write path bypasses a dedicated service (no `CrupdatePlaylist` exists); `CrupdateAlbum`/`ApproveBackstageRequest`/`CrupdateBackstageRequest` full logic; playlist-order bulk `CASE WHEN` SQL and its parameter safety given current validation; `Like`/`Repost` polymorphic shape; `RepostController::toggle()`'s dead `$this->middleware('auth')` call combined with the `optionalAuth:sanctum` route group (`routes/api.php:55,169`) — real authorization gap; `LogTrackPlay`'s rate-limiting and unguarded denormalized counters; `RadioController`/`MusicMetadataProvider`/`GetSimilarArtists` are rule-based/third-party-proxy, not ML; Backstage three-sub-flow approval logic and its role/claim side effects; `Channel`'s polymorphic content model and external-provider auto-population; `ChannelPresets`'s onboarding JSON presets; `SitemapGenerator`'s entity/filter list; Policy permission-string + quota + ownership composition pattern.
**ASSUMPTION**: none beyond what's explicitly marked.
**RECOMMENDATION**: standardize authorization call style; extract repeated list/pagination validation rules; wrap multi-table write services (`CrupdateAlbum`, `ApproveBackstageRequest`) in DB transactions; fix the auth-gap pattern class (never gate via in-action `$this->middleware()`); treat engagement counters as reconcilable caches of a log table, not sole truth; build the reorder `CASE` SQL with bindings, not interpolation (even though currently safe); port Backstage's request+typed-approval shape for "verified creator"/"claim this page"; port the polymorphic Channel model for curated/auto-synced collections; reuse the user-follow graph for creator/page follows rather than building a parallel one; recommendations/radio are a greenfield build, not something to port from BeMusic.
**UNRESOLVED**: exact trigger point for waveform-peak generation; full `BaseChannel`/`GenerateChannelsFromConfig`/`Datasource` internals; whether other background/queued work exists beyond what's flagged in B.11 (handed to the jobs/queue researcher).
