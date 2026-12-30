# BeMusic — Model Relationships, Polymorphism & FK/Index Verdict

Companion to `07-database-schema.md`. Covers every model in `bemusic/app/Models/*` (16 models, all read directly), the one custom query builder found (`app/QueryBuilders/TagsQueryBuilder.php`), and the cross-system FK comparison against Sngine. Labels: **VERIFIED**, **ASSUMPTION**, **RECOMMENDATION**, **UNRESOLVED**.

---

## 1. FK / index verdict (headline, repeated from `07-database-schema.md` for standalone reference)

**VERIFIED: BeMusic has zero enforced foreign-key constraints**, identical in kind (though smaller in table count — 252 migrations vs. Sngine's 204 tables) to the gap already documented for Sngine in `engineering/database-analysis.md`. Checked exhaustively via `grep -rn "foreign(\|constrained(\|->references("` across both `database/migrations/` and `common/foundation/database/migrations/` → 0 matches in either. The single `foreignId()` call in the codebase (`common/foundation/database/migrations/2023_05_13_132948_active_sessions_table.php:20`) is not chained with `->constrained()`, so it produces only a typed, indexed column — not a constraint.

**What BeMusic does instead of DB-level FKs (application-level integrity):**
- Eloquent relationship methods on every model declare the *intended* relationships precisely (see §2–4 below) — the schema's integrity is documented in PHP, not enforced in SQL.
- Dedicated delete-cascade services handle referential cleanup in application code: `app/Services/Albums/DeleteAlbums.php`, `app/Services/Artists/DeleteArtists.php`, `app/Services/Tracks/DeleteTracks.php`, and `app/Listeners/DeleteModelsRelatedToUser.php` (which explicitly walks `likes`, `reposts`, etc. when a user is deleted).
- Composite `unique()` indexes on every pivot/polymorphic table (see `07-database-schema.md` §3) enforce idempotency but not referential integrity — a like/tag/repost row can still point at a `track_id` that no longer exists; nothing at the DB layer prevents or flags this.

**RECOMMENDATION for the independent SNS (unchanged conclusion whether compared to Sngine or BeMusic):** use real FK constraints (`foreignId('x')->constrained()->cascadeOnDelete()` or explicit `->onDelete('set null')` as appropriate) from the first migration. Both reference systems — the one explicitly flagged as having the gap (Sngine) and the one that was expected to be the "does it right" architectural reference (BeMusic) — omit them entirely. This is not a pattern to inherit from either side; it is the single clearest point where the new platform should diverge from *both* references.

---

## 2. Model-by-model relationship inventory (`app/Models/*`)

All 16 models read directly from `bemusic/app/Models/`.

### Album (`app/Models/Album.php`)
- `artists()`: `belongsToMany(Artist::class, 'artist_album')` — selects a curated column subset, ordered by `artist_album.primary desc` (primary artist surfaces first)
- `comments()`: `morphMany(Comment::class, 'commentable')`
- `reposts()`: `morphMany(Repost::class, 'repostable')`
- `likes()`: `morphToMany(User::class, 'likeable', 'likes')->withTimestamps()`
- `tracks()`: `hasMany(Track::class, 'album_id')->orderBy('number')`
- `plays()`: `hasManyThrough(TrackPlay::class, Track::class)` — album play-count rolls up through tracks, no denormalized counter column beyond the `plays` integer added by `2021_05_18_163931_add_plays_column_to_albums_table.php`
- `tags()`: `morphToMany(Tag::class, 'taggable')`
- `genres()`: `morphToMany(Genre::class, 'genreable')`
- `uploadedImage()`: custom `attachedFileEntriesRelation('uploaded_image')` (from `HasAttachedFileEntries` trait, backed by `uploadables` polymorphic pivot)
- `$casts`: `id`, `owner_id`, `record_type`, `plays`, `views` → int; `fully_scraped` → bool; `release_date` → date. `$guarded = []` (mass-assignment fully open at the model layer — relies on controller-level request validation, not model guarding)

### Artist (`app/Models/Artist.php`)
- `albums()`: `belongsToMany(Album::class, 'artist_album')`
- `tracks()`: `belongsToMany(Track::class)` (conventional pivot name `artist_track`)
- `similar()`: `belongsToMany(Artist::class, 'similar_artists', 'artist_id', 'similar_id')` — **self-referential many-to-many**, ordered by insertion order (recommendation-graph precursor)
- `genres()`: `morphToMany(Genre::class, 'genreable')`
- `profile()`: `hasOne(ProfileDetails::class)`
- `profileImages()`: `hasMany(ProfileImage::class)`
- `links()`: `morphMany(ProfileLink::class, 'linkeable')`
- `followers()` / `likes()`: both are `morphToMany(User::class, 'likeable', 'likes')` — i.e. "following an artist" and "liking an artist" are **the same underlying relation**, just exposed under two method names. **RECOMMENDATION:** if the new SNS needs a real distinction between "follow" and "like" semantics for an entity (likely, given Sngine's separate `follows` concept), don't collapse them into one polymorphic table as BeMusic does here — keep `follows` and `likes` as separate tables/pivots even when both target the same model, since conflating them makes it impossible to query "followers who haven't liked" or apply different notification/feed-fanout rules per action type.

### Track (`app/Models/Track.php`)
- `likes()`: `morphToMany(User::class, 'likeable', 'likes')`
- `comments()`: `morphMany(Comment::class, 'commentable')`
- `reposts()`: `morphMany(Repost::class, 'repostable')`
- `album()`: `belongsTo(Album::class)`
- `artists()`: `belongsToMany(Artist::class)` (pivot `artist_track`)
- `plays()`: `hasMany(TrackPlay::class)`
- `tags()`: `morphToMany(Tag::class, 'taggable')`
- `genres()`: `morphToMany(Genre::class, 'genreable')`
- `playlists()`: `belongsToMany(Playlist::class)->withPivot('position')` — pivot `playlist_track`, ordering stored on the pivot row
- `lyric()`: `hasOne(Lyric::class)`

### Playlist (`app/Models/Playlist.php`)
- `owner()`: `belongsTo(User::class)`
- `users()`: `belongsToMany(User::class)` (pivot `playlist_user`)
- `editors()`: same pivot filtered `where('editor', true)` — **VERIFIED** the `playlist_user.owner` column was renamed to `editor` (`2021_05_02_194925_rename_owner_column_to_editor_in_playlist_user_table.php`); a separate `owner_id` column was added directly to `playlists` (`2021_05_02_174158_add_owner_id_column_to_playlists_table.php`) so "owner" moved from being a pivot flag to a first-class FK-shaped column — a cleaner design that the `editor` pivot flag then layered on top of for multi-editor collaboration.
- `tracks()`: `belongsToMany(Track::class)->withPivot(...)` (via `playlist_track`)

### Genre (`app/Models/Genre.php`)
- **Extends `Tag`**, overrides `protected $table = 'genres'` — a single-table-inheritance-flavored pattern where Genre reuses Tag's base Eloquent behavior (and the generic `taggable`-style `insertOrRetrieve()`/`getByNames()` logic) but points at its own physical table and its own polymorphic pivot name (`genreable` instead of `taggable`). **VERIFIED** directly in `app/Models/Genre.php` (`class Genre extends Tag`).
- `artists()`/`tracks()`/`albums()`: all `morphedByMany(X::class, 'genreable')` — the inverse side of the polymorphic genre tagging.
- **RECOMMENDATION:** this PHP-inheritance-over-shared-concept pattern (Genre-is-a-kind-of-Tag) is elegant for code reuse but means Genre rows live in a *separate physical table* from Tag rows despite conceptually extending it — worth being deliberate about if the new SNS wants genres/categories/hashtags/topics to be queryable as one unified concept (a single `tags` table with a `type` discriminator column, which the foundation package's `tags.type` column already supports per `07-database-schema.md` §2.4) vs. BeMusic's choice of a dedicated `genres` table reusing only the PHP class hierarchy, not the physical table.

### Channel (`app/Models/Channel.php`, extends `Common\Channels\BaseChannel`)
- `artists()`, `albums()`, `tracks()`, `users()`, `genres()`, `playlists()`: all `morphedByMany(X::class, 'channelable')->withPivot(['id','channelable_id','order'])` — Channel is a **generic, orderable curation container** that can hold any of six different content types through one polymorphic pivot (`channelables`), with an explicit `order` column for manual/curated sequencing. This is the **broadest polymorphic fan-out** in the schema (6 target types through one pivot table).
- **RECOMMENDATION:** this is a strong **REUSABLE ENGINEERING CONCEPT** directly transferable to an SNS "curated collection" feature (featured posts, admin-curated feed sections, saved/bookmarked mixed-content lists) — one polymorphic pivot with an `order` column, rather than a separate join table per content type.

### User (`app/Models/User.php`, extends `Common\Auth\Models\BaseUser`)
- `artists()`: `belongsToMany(Artist::class, 'user_artist')->withPivot(['role'])`, ordered so `role = 'artist'` rows sort first — models the "a user can operate multiple artist personas, with one marked primary" relationship; `primaryArtist()` and `getOrCreateArtist()` are convenience methods on top.
- `profile()`: `hasOne(ProfileDetails::class)`
- `likedTracks()` / `likedAlbums()` / `likedArtists()`: all three are `morphedByMany(X::class, 'likeable', 'likes')` — **confirms** the single `likes` polymorphic table (§1.1 of `07-database-schema.md`) is the inverse target for all three "liked content" relations from the User side, consistent with the Album/Artist/Track `likes()` methods above.
- `uploadedTracks()` / `uploadedAlbums()`: `hasMany(..., 'owner_id')` with `withCount('likes')`/`withCount('reposts')` eager-loaded — user-generated-content ownership modeled via a plain `owner_id` column (not a pivot), distinct from the curated-catalog `artist_id`/`album_id` ownership.
- `playlists()`: `belongsToMany(Playlist::class)`
- `reposts()`: `hasMany(Repost::class)`
- `links()`: `morphMany(ProfileLink::class, 'linkeable')`

### Like (`app/Models/Like.php`)
- `track()`: `morphOne(Track::class, 'likeable')` — a narrower, single-type convenience accessor on top of the generically polymorphic `likeable_id`/`likeable_type` columns.
- `const UPDATED_AT = null` — append-only row, no update timestamp tracked (consistent with `07-database-schema.md` §4).

### Repost (`app/Models/Repost.php`)
- `repostable()`: `morphTo()` — standard inverse polymorphic accessor.

### Tag (`app/Models/Tag.php`)
- `tracks()`: `morphedByMany(Track::class, 'taggable')`; `albums()`: `morphedByMany(Album::class, 'taggable')`
- `insertOrRetrieve(array|Collection $tags)`: find-or-create-by-slugified-name helper, directly reusable (as-is, conceptually) for an SNS hashtag/topic feature — slugifies, dedupes case-insensitively, bulk-inserts only the genuinely new names in one query.

### Lyric, ProfileDetails, ProfileImage, ProfileLink, BackstageRequest, TrackPlay
- `Lyric`: 1:1 with `Track` via unique `track_id` (see `07-database-schema.md`); not read in full but relationship is schema-enforced via the unique index, matched by `Track::lyric(): hasOne(Lyric::class)`.
- `ProfileDetails`: plain `Model`, `$guarded = []`, no relationship methods defined on this side (inverse-only, accessed via `User::profile()`/`Artist::profile()`).
- `ProfileImage`: `$casts` for `id`, `artist_id`, `user_id` as int — supports images belonging to either a User or an Artist profile (two nullable FK-shaped columns on one table rather than a polymorphic pair) — **ASSUMPTION** based on the cast list naming both columns; the migration for this table was not individually read in this pass.
- `ProfileLink`: polymorphic inverse (`linkeable`), `getUrlAttribute()` accessor normalizes bare domains to `https://` at read time.
- `BackstageRequest`: `user()`: `belongsTo(User::class)`; `artist()`: `belongsTo(Artist::class)` — a request-for-artist-status workflow row with plain FK-shaped `user_id`/`artist_id` int columns (not enforced, per §1), and a `getDataAttribute()` accessor that JSON-decodes a `data` text column on read — i.e. a classic "structured JSON blob in a text column" pattern for request-type-specific form fields.
- `TrackPlay`: `track()`: `belongsTo(Track::class)`; `const UPDATED_AT = null` (append-only, matches `track_plays` having no `updated_at` column at all).

---

## 3. Polymorphic relationship catalog (cross-reference, comparison point vs. Sngine's `posts` hub)

**VERIFIED**, consolidated from the model read-through above and the migrations in `07-database-schema.md`:

| Polymorphic pivot/morph | Morph name | Target models | Pattern |
|---|---|---|---|
| `likes` (table) | `likeable` | `Track`, `Album`, `Artist` (confirmed via `User::likedTracks/likedAlbums/likedArtists`, `Track/Album/Artist::likes()`) | `morphToMany`/`morphedByMany` + pivot timestamps |
| `reposts` (table) | `repostable` | `Track`, `Album` (confirmed `Repost::repostable()`, `Track/Album::reposts()`) | `morphMany`/`morphTo` |
| `taggables` (table, foundation) | `taggable` | `Track`, `Album` (confirmed `Tag::tracks()/albums()`, `Track/Album::tags()`) | `morphToMany`/`morphedByMany` |
| `genreables` (table) | `genreable` | `Artist`, `Track`, `Album` (confirmed `Genre::artists()/tracks()/albums()`) | `morphToMany`/`morphedByMany`, evolved from a flat `genre_artist` pivot (see `07-database-schema.md` §1.1) |
| `channelables` (table) | `channelable` | `Artist`, `Album`, `Track`, `User`, `Genre`, `Playlist` (confirmed in `Channel.php`, 6 target types — the broadest fan-out in the schema) | `morphedByMany` + `withPivot(['order'])` |
| `comments` (table, foundation) | `commentable` | `Track`, `Album` (confirmed) | `morphMany` |
| `uploadables` (table, foundation) | `uploadable` | any model using `HasAttachedFileEntries` (Album, Artist, Playlist, Track confirmed via `uploadedImage()` calls) | generic file-attachment pivot |
| `profile_links` (table) | `linkeable` | `User`, `Artist` (confirmed `User::links()`, `Artist::links()`) | `morphMany` |
| `bans` (table, foundation) | `bannable` + `created_by` (nullable morph) | **UNRESOLVED** — not traced to a specific moderation model in this pass; foundation-package moderation feature, likely targets `User` primarily | `morphs()` + `nullableMorphs()` |
| `notifications` (table, foundation) | `notifiable` | `User` (standard Laravel notifications) | stock Laravel pattern |

**Comparison to Sngine's `posts` polymorphic hub (per existing Sngine research, not re-read in this pass):** Sngine centralizes most social content (status updates, photos, videos, links) into one `posts` table with a `type` discriminator, then hangs comments/reactions/shares off that single hub via polymorphic or foreign-keyed relations to `posts.id`. BeMusic instead has **no single content hub** — it has *several* independent content types (`Track`, `Album`, `Artist`, `Playlist`) each of which is independently the target of the *same* set of generic polymorphic behaviors (`likeable`, `commentable`, `repostable`, `taggable`, `genreable`, `channelable`). **RECOMMENDATION:** for the independent SNS, BeMusic's approach — real, independently-identified content models (Post, Comment-as-content, Photo, Video, Poll, etc., each with its own table and business rules) that all *opt into* the same small set of generic polymorphic behaviors (likeable/commentable/shareable/taggable) — generalizes better than copying Sngine's single discriminator-typed `posts` hub, because it avoids a wide, sparse table with many nullable type-specific columns and lets each content type evolve its own schema independently while still sharing reaction/comment/tag infrastructure through the polymorphic pivots. This is the clearest "combine the strongest verified concepts" opportunity named in the mission's final engineering principle: Sngine's unified social feed *behavior* (one feed, one notification system, one moderation queue) + BeMusic's per-content-type table design + polymorphic generic behaviors, rather than either system's content-storage shape verbatim.

---

## 4. Pivot / many-to-many table catalog (consolidated)

All confirmed in §2 above and `07-database-schema.md`. Listed together here for the ER diagram's edge list:

- `artist_album` (Artist ↔ Album, with `primary` flag)
- `artist_track` (Artist ↔ Track, with `primary` flag)
- `playlist_track` (Playlist ↔ Track, with `position`, `added_by`)
- `playlist_user` (Playlist ↔ User, with `editor` flag — owner moved to `playlists.owner_id`)
- `user_artist` (User ↔ Artist "operates persona", with `role`)
- `similar_artists` (Artist ↔ Artist, self-referential recommendation graph)
- `likes` (polymorphic: User ↔ {Track, Album, Artist})
- `taggables` (polymorphic: Tag ↔ {Track, Album})
- `genreables` (polymorphic: Genre ↔ {Artist, Track, Album})
- `channelables` (polymorphic: Channel ↔ {Artist, Album, Track, User, Genre, Playlist}, with `order`)
- `uploadables` (polymorphic: FileEntry ↔ any attachable model)

---

## 5. Entity-relationship diagrams

### 5.1 Music catalog domain

```mermaid
erDiagram
    ARTISTS ||--o{ ARTIST_ALBUM : "primary flag"
    ALBUMS ||--o{ ARTIST_ALBUM : ""
    ARTISTS ||--o{ ARTIST_TRACK : "primary flag"
    TRACKS ||--o{ ARTIST_TRACK : ""
    ALBUMS ||--o{ TRACKS : "album_id (plain int, no FK)"
    ARTISTS ||--o{ SIMILAR_ARTISTS : "artist_id"
    ARTISTS ||--o{ SIMILAR_ARTISTS : "similar_id (self-ref)"
    PLAYLISTS ||--o{ PLAYLIST_TRACK : "position, added_by"
    TRACKS ||--o{ PLAYLIST_TRACK : ""
    PLAYLISTS ||--o{ PLAYLIST_USER : "editor flag"
    USERS ||--o{ PLAYLIST_USER : ""
    USERS ||--o{ PLAYLISTS : "owner_id"
    TRACKS ||--o| LYRICS : "1:1 (unique track_id)"
    ARTISTS ||--o{ PROFILE_IMAGES : "artist_id"
    ARTISTS ||--o| PROFILE_DETAILS : "artist_id / user_id"
    ARTISTS ||--o{ BACKSTAGE_REQUESTS : "artist_id, user_id"
    USERS ||--o{ USER_ARTIST : "role"
    ARTISTS ||--o{ USER_ARTIST : ""
    TRACKS ||--o{ TRACK_PLAYS : "track_id"
    USERS ||--o{ TRACK_PLAYS : "user_id (nullable)"
```

### 5.2 Polymorphic social layer (generic behaviors over catalog entities)

```mermaid
erDiagram
    LIKES }o--|| USERS : "user_id"
    LIKES }o--o{ TRACKS : "likeable (polymorphic)"
    LIKES }o--o{ ALBUMS : "likeable (polymorphic)"
    LIKES }o--o{ ARTISTS : "likeable (polymorphic)"
    REPOSTS }o--|| USERS : "user_id"
    REPOSTS }o--o{ TRACKS : "repostable (polymorphic)"
    REPOSTS }o--o{ ALBUMS : "repostable (polymorphic)"
    COMMENTS }o--|| USERS : "user_id"
    COMMENTS }o--o{ TRACKS : "commentable (polymorphic)"
    COMMENTS }o--o{ ALBUMS : "commentable (polymorphic)"
    COMMENTS ||--o{ COMMENTS : "parent_id (threaded)"
    TAGGABLES }o--o{ TRACKS : "taggable (polymorphic)"
    TAGGABLES }o--o{ ALBUMS : "taggable (polymorphic)"
    GENREABLES }o--o{ ARTISTS : "genreable (polymorphic)"
    GENREABLES }o--o{ TRACKS : "genreable (polymorphic)"
    GENREABLES }o--o{ ALBUMS : "genreable (polymorphic)"
    CHANNELABLES }o--o{ ARTISTS : "channelable (polymorphic, ordered)"
    CHANNELABLES }o--o{ ALBUMS : "channelable (polymorphic, ordered)"
    CHANNELABLES }o--o{ TRACKS : "channelable (polymorphic, ordered)"
    CHANNELABLES }o--o{ PLAYLISTS : "channelable (polymorphic, ordered)"
    CHANNELABLES }o--o{ USERS : "channelable (polymorphic, ordered)"
    CHANNELS ||--o{ CHANNELABLES : "channel_id"
```

### 5.3 Billing / permissions domain

```mermaid
erDiagram
    USERS ||--o{ SUBSCRIPTIONS : "user_id (plain int, no FK)"
    BILLING_PLANS ||--o{ SUBSCRIPTIONS : "plan_id (string, loose ref)"
    SUBSCRIPTIONS ||--o{ INVOICES : "subscription_id (no amount stored on invoice!)"
    PRODUCTS ||--o{ PRICES : "product_id, amount DECIMAL(13,2)"
    ROLES ||--o{ USER_GROUP : "role_user pivot"
    USERS ||--o{ USER_GROUP : ""
    PERMISSIONS ||--o{ PERMISSIONABLES : "permission_id"
    PERMISSIONABLES }o--o{ ROLES : "permissionable (polymorphic)"
    WORKSPACES ||--o{ WORKSPACE_USER : "role_id, is_owner"
    USERS ||--o{ WORKSPACE_USER : ""
```

---

## 6. Summary verdict for the unified SNS design

1. **Do not carry forward the absence of FK constraints from either reference system.** Both Sngine (204 tables, previously documented) and BeMusic (252 migrations, this document) skip them entirely in favor of application-level integrity. Start the new platform's first migration with real `foreignId()->constrained()->cascadeOnDelete()`/`nullOnDelete()` as appropriate per relationship.
2. **Adopt BeMusic's polymorphic-pivot-with-composite-unique-index pattern** for likes/reactions/tags/attachments — proven across six+ independent uses in this schema (`likes`, `taggables`, `genreables`, `channelables`, `comments`, `uploadables`) — but add the FK half that's currently missing.
3. **Adopt BeMusic's `Channel`/`channelables` generic ordered-curation pattern** for any "collection of mixed content types" feature (featured/curated sections, saved items, admin playlists of posts).
4. **Do not collapse distinct social actions into one polymorphic table** the way BeMusic collapsed "follow an artist" and "like an artist" into the same `likeable`/`likes` relation — keep action-distinct tables even when they share a target-model set, so each action can have independent feed/notification/analytics treatment.
5. **Adopt the `prices.amount DECIMAL(13,2)` pattern, not the legacy `billing_plans.amount INTEGER` pattern**, for all money columns, and always persist the actually-charged amount+currency on the invoice/transaction row itself — BeMusic's `invoices` table (no amount column, `paid` boolean only) is a gap to avoid, directly analogous to the balance/ledger disconnect already flagged for Sngine.
6. **Pick one PK convention (bigint) and one soft-delete policy up front** — BeMusic's multi-era drift (`increments()` vs `id()`, soft deletes on only 2 of ~150+ tables, added retroactively both times) should be a deliberate day-one decision for the new schema, not something resolved piecemeal over years as BeMusic's own migration history shows it was.

## 7. Scope gaps (UNRESOLVED, carried from `07-database-schema.md`)

- `common/foundation/src/*/Models/*` (the foundation package's own Eloquent model classes for Auth/Billing/Roles/Workspaces/Settings) were not read in this pass; this document's relationship inventory is complete for `app/Models/*` (all 16 models read directly) but the foundation package's model-level relationship declarations are inferred only from their migrations' column/pivot shapes, not confirmed against actual `hasMany`/`belongsTo` method bodies. Flagging for a follow-up pass if the unified platform ends up consuming this package's Billing/Workspaces/Roles models directly rather than reimplementing equivalents.
- `ProfileImage`'s exact belongs-to target (User vs Artist, or both via two nullable columns) is an **ASSUMPTION** based on its `$casts` list, not a migration read.
- `bans.bannable` target model was not traced to a specific controller/policy usage in this pass.
