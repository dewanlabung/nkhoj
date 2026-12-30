# BeMusic — Design Patterns Actually Observed

Scope: `bemusic/app` and `bemusic/common/foundation/src` (read-only research; no source modified). Every claim is labeled VERIFIED (confirmed by reading the cited file), ASSUMPTION, RECOMMENDATION, or UNRESOLVED.

## A. Patterns observed

### A.1 Service-layer / single-action "command" classes — VERIFIED, STRENGTH

Both `app/Services/*` and `common/foundation/src/*/Actions/*` are dominated by small, single-purpose classes named as an imperative verb phrase (`CrupdateTrack`, `DeleteTracks`, `PaginateTracks`, `CreateUser`, `DeleteUsers`, `CreateWorkspace`, `StoreFile`) that expose one public `execute()` method. This is the "Action"/command-object pattern (same idea as Laravel Actions / single-action controllers, applied to business logic instead of HTTP).

Evidence:
- `app/Http/Controllers/TrackController.php:79,93,108` — `app(CrupdateTrack::class)->execute(...)`, `app(DeleteTracks::class)->execute(...)`.
- `app/Http/Controllers/PlaylistController.php:121` — `app(DeletePlaylists::class)->execute($playlists)`.
- `common/foundation/src/Auth/Actions/CreateUser.php`, `DeleteUsers.php`, `UpdateUser.php`, `PaginateUsers.php` — same shape, under an explicit `Actions` namespace.

Controllers consistently stay thin: `Gate::authorize(...)` → validate → delegate to one action/service → shape the response. Confirmed by reading `PlaylistController.php` (152 lines total, 8 actions) and `TrackController.php` (112 lines, 5 actions) in full — no business logic (no DB writes beyond simple relation `create`/`fill`, no external API calls) lives in either controller.

**Naming inconsistency (WEAKNESS, VERIFIED):** the product package (`app/Services/*`) does not use the `Actions` suffix/namespace that the foundation package (`common/foundation/src/*/Actions/*`) uses for the identical pattern. A developer moving between the two packages has to remember two different directory conventions for the same architectural concept.

### A.2 Repository-like abstraction — PARTIAL, VERIFIED

There is no classic Repository pattern (no `TrackRepositoryInterface` + `EloquentTrackRepository`). Instead:
- `app/QueryBuilders/TagsQueryBuilder.php` and the per-domain `app/Services/Tracks/Queries/{Base,Album,Artist,History,Library,Playlist}TrackQuery.php` classes wrap filtering/sorting logic around Eloquent, each extending a common base (`BaseTrackQuery`).
- `common/foundation/src/Database/QueryBuilder/BaseQueryBuilder.php` is a genuine shared abstraction: an `abstract class` implementing filter-parsing, sorting, pagination, and workspace scoping as template methods, with `abstract protected function applyFilter(Filter $filter)` left for subclasses (Template Method pattern). Read in full — it is a clean, config-driven list/filter engine, not a thin Eloquent wrapper for wrapping's sake.

This is "repository-adjacent" (abstracts query *construction*, not persistence as a whole) rather than a true repository that would let the ORM be swapped out. Controllers and models still call `Model::query()` / Eloquent relations directly everywhere else (e.g. `PlaylistController.php:59` `Playlist::findOrFail($id)`, `:115` `Playlist::with('editors')->whereIn(...)->get()`). RECOMMENDATION for the new SNS: this template-method query-builder is a strong pattern to reuse; don't invent a full repository layer on top of Eloquent, it would add ceremony without the stated benefit (ORM swapping is not a real requirement here).

### A.3 Action classes in foundation — VERIFIED, consistent in that package

`common/foundation/src/{Auth,Files,Workspaces,Domains,Billing/Gateways,Admin/Analytics,Core/Prerender,Roles}/Actions/*` all follow the same one-class-one-verb convention. `Files/Actions/Deletion/{DeleteEntries,PermanentlyDeleteEntries,RestoreEntries,SoftDeleteEntries}.php` is a good example of decomposing what could have been one "do everything" `FileDeletionService` into four single-responsibility classes.

### A.4 Strategy pattern — VERIFIED where it exists, but inconsistently applied

Three genuine Strategy/Template-Method implementations, each behind an explicit contract:
- **Billing gateways** — `common/foundation/src/Billing/Gateways/Contracts/CommonSubscriptionGatewayActions.php` defines `isEnabled/syncPlan/deletePlan/changePlan/cancelSubscription/resumeSubscription/isSubscriptionIncomplete/isSubscriptionPastDue`; `Stripe/Stripe.php` and `Paypal/Paypal.php` implement it.
- **Websocket providers** — `common/foundation/src/Websockets/API/WebsocketProviderAPI.php` is an `abstract class` (template method, not a pure interface) with `abstract getAllChannels()`/`getActiveUsersInChannel()` and a shared cached-HTTP-client helper; `AblyAPI`, `PusherAPI`, `ReverbAPI`, `NullAPI` extend it.
- **Search drivers** — `common/foundation/src/Search/Drivers/{Mysql,Tnt}/*SearchEngine.php`, selected via Laravel Scout driver config.

**Anti-pattern counter-example (WEAKNESS, VERIFIED):** the music-provider "Channel" content sources (Spotify / Deezer / Local) are **not** wired through a contract at all. `app/Models/Channel.php:161-170` dispatches with a hardcoded `match`/switch on a string column directly inside the Eloquent model:
```
'spotify' => (new FetchContentForChannelFromSpotify())->execute(...),
'local'   => (new FetchContentForChannelFromLocal())->execute(...),
'deezer'  => (new FetchContentForChannelFromDeezer())->execute(...),
```
Adding a fourth source means editing `Channel.php` directly — this is exactly the kind of coupling the Strategy pattern elsewhere in the codebase was meant to avoid. The codebase demonstrates it knows the pattern (billing, websockets, search) but didn't apply it uniformly everywhere it would have fit. RECOMMENDATION: in the new SNS, any "pluggable content source" concept should follow the `CommonSubscriptionGatewayActions`-style contract-plus-registry approach, not the `Channel.php` match-statement approach.

- `app/Services/Providers/Contracts/MusicMetadataProviderContract.php` + `app/Services/Providers/{Spotify,Deezer}/*MetadataProvider.php` — a second, cleaner Strategy implementation for metadata providers, contract-based. So the product package (`app/`) is itself inconsistent: metadata providers use a contract, channel content sources do not.

### A.5 Observer pattern — NOT USED (VERIFIED, absence confirmed)

`grep -rn "observe(" app common/foundation/src` and a search for any `*/Observers/*` directory returned **zero matches** anywhere in the inspected tree. Eloquent model lifecycle logic (e.g. image sync on save, as in `Playlist`'s `syncUploadedImage()`) is instead called explicitly from controllers (`PlaylistController.php:86,104`) rather than via model events/observers. This is a deliberate-looking choice (explicit > implicit), consistent with the rest of the codebase's preference for visible, traceable call chains over framework magic — reasonable, but means a developer must remember to call these side-effect methods at every call site rather than it being guaranteed by the framework.

### A.6 Anti-patterns checked for, findings

- **God classes:** none found at the scale that would qualify. Largest model is `Album.php` at 263 lines (relations + two enum-like mapper methods + search/filter metadata) — cohesive, not a dumping ground. Largest controller is `PlaylistController.php` at 152 lines. No single class mixes unrelated responsibilities.
- **Static facades overused:** `Gate::authorize`, `Schema::hasColumn` are used idiomatically at controller/query-builder boundaries, not sprinkled through domain logic. Not flagged as a problem.
- **Business logic in Blade views:** N/A — this is a Vue/Inertia-style SPA front end (per `package.json`/`vite.config.ts`), not server-rendered Blade views for app logic, so this specific anti-pattern has no surface area here. (ASSUMPTION based on absence of `resources/views/*.blade.php` app templates beyond shell/email templates — not exhaustively enumerated.)
- **Fat models:** `Album.php` and `Channel.php` carry some logic (`needsUpdating()`, `addPopularityToTracks()`, the content-source match statement) that arguably belongs in a service, but it's domain-specific enough (and small enough) not to be a clear-cut violation except for the `Channel.php` dispatch noted in A.4.
- **Feature-flag spaghetti:** the one clear feature flag, `SPOTIFY_USE_DEPRECATED_API` (`config/services.php:7`), is checked cleanly via `config('services.spotify.use_deprecated_api')` at ~9 call sites (`AppBootstrapData.php`, `SpotifyAlbum.php`, `SpotifyArtist.php`, `SpotifyNewAlbums.php`, `SpotifySearch.php`, `SpotifyTopAlbums.php`, `SpotifyTopArtists.php`, `SpotifyTopTracks.php`) — each is a simple `if`/ternary choosing between two endpoints, not nested conditional spaghetti. Not a problem at its current scale.

## B. SOLID principles — assessed with examples

- **Single Responsibility — STRENGTH, VERIFIED.** The Action/Service convention (A.1) is SRP applied systematically: `DeleteTracks` only deletes, `PaginateTracks` only paginates. `Files/Actions/Deletion/*` (A.3) is a clean example of splitting one conceptual operation into four classes by actual behavioral difference (soft vs. permanent vs. restore).
- **Open/Closed — MIXED.** Billing gateways and websocket providers (A.4) are genuinely open for extension (add a new class implementing the contract) without modifying existing code. The channel content-source dispatch (A.4 counter-example) is the opposite: closed for extension, requires modifying `Channel.php`.
- **Liskov Substitution — STRENGTH where contracts exist.** `CommonSubscriptionGatewayActions` implementations (`Stripe`, `Paypal`) and `WebsocketProviderAPI` subclasses are consumed polymorphically by calling code (not individually type-checked at call sites in the gateway-selection code), consistent with LSP. Not exhaustively traced for every call site (ASSUMPTION beyond the contract definitions themselves).
- **Interface Segregation — reasonable.** Contracts are narrow and domain-specific (`CommonSubscriptionGatewayActions` has 8 cohesive methods, not a kitchen-sink interface). `MusicMetadataProviderContract` likewise scoped to metadata-provider concerns.
- **Dependency Inversion — PARTIAL, important nuance (WEAKNESS, VERIFIED).** The platform package `common/foundation/src` directly imports the *concrete* product class `App\Models\User` (and `App\Models\Channel`) in 88 files, e.g. `common/foundation/src/Core/BaseController.php:5`, `common/foundation/src/Auth/Models/BaseUser.php:5`, `common/foundation/src/CommonServiceProvider.php:5-6`. A package that is supposed to be the product-agnostic "platform" layer has a hard compile-time dependency on a concrete class that only exists in the consuming product. This works only by *convention* (every app built on this foundation must define `App\Models\User extends Common\Auth\Models\BaseUser` at that exact FQCN) rather than by an interface/container binding that Laravel's own `Authenticatable` contract or a configurable model-class pattern would provide. This is the single most consequential DIP violation found in the codebase — see `16-code-quality-and-technical-debt.md` for full detail and `18-extension-and-customization-guide.md` for its practical impact. RECOMMENDATION: the new SNS platform's own "generic" layer (if it adopts a platform/product split at all — see `17-reusable-laravel-patterns.md`) should bind against an interface (`AuthenticatableContract`, or a `config('auth.providers.users.model')`-style indirection) instead of a hardcoded `App\Models\X` import.

## C. Code organization & separation of concerns (app vs. foundation)

See full treatment of the DIP/leakage question in `16-code-quality-and-technical-debt.md`. Summary here: the **intended** direction of coupling (`app/` extends foundation base classes — `BaseModel`, `BaseController`, `BasePolicy`, `BaseBootstrapData`) is clean and traced: `app/Models/Album.php:6` `use Common\Core\BaseModel`, confirmed for `User`, policies, etc. The **unintended** direction (foundation importing concrete `App\*` classes) is real and systemic (88 files), not a one-off. Net assessment: the split is a deliberate, workable "platform package + product package" strategy (worth reusing — see file 17) but it is not a *hermetically* clean one-way dependency; it is closer to "foundation ships base classes the product must extend under fixed names" than "foundation has zero knowledge of the product."

## D. Testing

See `16-code-quality-and-technical-debt.md` §Testing for full detail — summary: `tests/` contains only the Laravel default stub files (`tests/Feature/ExampleTest.php`, `tests/Unit/ExampleTest.php`, `tests/CreatesApplication.php`, `tests/TestCase.php`); there is no real test suite for any domain logic in `app/` or `common/foundation/src`.

## E. Technical debt

See `16-code-quality-and-technical-debt.md` for the full inventory (TODO/FIXME count, deprecated-API flag, migration `down()` gaps, FK discipline).

## F. Extensibility

See `18-extension-and-customization-guide.md` for the full answer. Summary: there is **no plugin/module manifest or registration system** — `Core/Manifest/BuildManifestFile.php` builds the PWA `manifest.json` (icons/theme-color for the browser's "Add to Home Screen" feature), it has nothing to do with application modules/plugins. `Core/Install/*` is a self-update/installer pipeline (license check, download/extract/apply updates), not a plugin loader. Extension is via subclassing base classes (`BaseModel`, `BaseController`, `BasePolicy`) and adding new Strategy implementations where a contract already exists (billing gateway, websocket provider, search driver, metadata provider) — otherwise it is "edit the source."

## G. Upgrade/maintenance posture

See `19-upgrade-and-maintenance-guide.md` for the full answer (composer constraint audit, migration rollback discipline, observability stack).
