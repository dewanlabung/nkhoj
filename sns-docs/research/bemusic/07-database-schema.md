# BeMusic — Database Schema Inventory (Reverse-Engineering Research)

Scope: `bemusic/database/migrations/` (105 files, main app) and `bemusic/common/foundation/database/migrations/` (147 files, shared "common" package the app is built on). This document inventories tables, columns, indexes and — the single most important comparison point against Sngine — whether real foreign-key constraints exist anywhere in the schema.

All claims are file-path cited. Labels: **VERIFIED** (read directly in a migration/model), **ASSUMPTION**, **RECOMMENDATION**, **UNRESOLVED**.

---

## 0. Headline finding — foreign keys

**VERIFIED: BeMusic declares ZERO real foreign-key constraints anywhere in its schema**, across all 105 app migrations and all 147 foundation-package migrations.

Evidence:
- `grep -rn "foreign(\|constrained(\|->references("` over both migration directories → 0 matches.
- `grep -rn "onDelete\|cascadeOnDelete\|nullOnDelete"` over both directories → 0 matches.
- `foreignId(...)` (Laravel's typed FK-column helper) is used exactly **once** in the entire codebase, in `common/foundation/database/migrations/2023_05_13_132948_active_sessions_table.php:20`: `$table->foreignId('user_id')->index();` — and critically it is **not** chained with `->constrained()`, so Laravel generates only an `unsignedBigInteger` column with an index, not an actual FK constraint. No table anywhere uses `->constrained()`.
- Every relationship column across both migration sets (`artist_id`, `album_id`, `track_id`, `user_id`, `playlist_id`, `channel_id`, `tag_id`, `subscription_id`, `workspace_id`, etc.) is a plain `integer`/`bigInteger`/`unsignedBigInteger`/`foreignId()`-without-`constrained()` column, optionally with `->index()` or part of a `->unique([...])` composite — never an enforced FK.

This directly contradicts the planning assumption (stated in the BeMusic research brief) that BeMusic would be the "do this correctly" counter-example to Sngine's zero-FK schema. **It is not** — BeMusic, despite being a well-structured modern Laravel application in most other respects (service classes, typed casts, query builders, relationship methods), relies entirely on **application-level referential integrity** (Eloquent relationship methods, cascade-delete listeners/observers) rather than database-level constraints. See `08-database-relationships.md` for the FK/index verdict and recommendation in detail.

---

## 1. Main app tables (`database/migrations/`)

PK convention legend: `increments` = legacy `INT UNSIGNED AUTO_INCREMENT`; `id()` = `BIGINT UNSIGNED AUTO_INCREMENT` (Laravel 5.8+ default). Mixed use within the same schema era is noted.

### 1.1 Music catalog domain

| Table | Migration (file) | Key columns | Indexes / uniques | PK style | FK? |
|---|---|---|---|---|---|
| `artists` | `2015_09_04_155015_create_artists_table.php` | `name`, `spotify_followers`, `spotify_popularity`, `image_small`, `fully_scraped`, `updated_at`; later alters add `verified` (bool, `2021_04_25_173110`), `disabled` (bool, `2025_07_17_114145`), name index (`2019_11_14_195518_add_name_index_to_artists_table.php`) | index on `spotify_popularity`; later name index | `increments` | No |
| `albums` | `2015_09_06_161342_create_albums_table.php` | `name`, `release_date` (string, indexed), `image`, `spotify_popularity`, `owner_id` (bigint, indexed, added for user-uploaded albums), `fully_scraped`; later `record_type` becomes tinyint (`2026_03_15_120000_convert_album_record_type_to_tinyint.php`), `plays` column added (`2021_05_18_163931`) | indexes on `release_date`, `spotify_popularity`, `owner_id` | `increments` | No |
| `tracks` | `2015_09_06_161348_create_tracks_table.php` | `name`, `album_id` (int, indexed, nullable), `number` (tinyint, indexed), `duration`, `youtube_id` (indexed), `spotify_popularity`, `owner_id` (bigint, indexed); `src` added later replacing `url`/`youtube_id` (`2023_04_23_103944_rename_url_field_to_src_in_tracks_table.php`, `2023_04_23_104050_move_youtube_id_column_to_src.php`); created_at indexed later (`2020_03_30_150052`) | indexes on `album_id`, `number`, `youtube_id`, `spotify_popularity`, `owner_id`, `created_at` | `increments` | No (`album_id` is a plain indexed int, not a constrained FK) |
| `similar_artists` | `2015_09_11_145318_create_similar_artists_table.php` | `artist_id`, `similar_id` (both unsigned int) | unique `(artist_id, similar_id)` | `increments` | No |
| `track_user` → renamed `likes` | `2015_09_17_135717_create_track_user_table.php`, renamed+polymorphized by `2019_09_22_131758_rename_track_user_table_to_liked_tracks.php` | originally `track_id`, `user_id`; migration renames table to `likes`, renames `track_id`→`likeable_id`, adds `likeable_type` (string, default `App\Models\Track`) | original unique `(track_id,user_id)` dropped, replaced with unique `(likeable_id, likeable_type, user_id)` | `increments` | No |
| `playlists` | `2015_09_26_124652_create_playlists_table.php` | `name`, `public` (bool); later alters add `image`, `description` (`2016_03_28`), `collaborative` (`2021_05_01_174819`), `owner_id` (`2021_05_02_174158`), `spotify_id` (`2021_05_05_195829`) | — | `increments` | No |
| `playlist_track` | `2015_09_26_131215_create_playlist_track_table.php` | `playlist_id`, `track_id`; `position` added (`2016_03_03_143235`), `added_by` added (`2021_05_02_172541`) | unique `(track_id, playlist_id)` | `increments` | No |
| `playlist_user` | `2015_09_26_135719_create_playlist_user_table.php` | `playlist_id`, `user_id`, `owner` (bool, indexed, default 1); `owner` column renamed to `editor` later (`2021_05_02_194925_rename_owner_column_to_editor_in_playlist_user_table.php`) | unique `(playlist_id, user_id)` | `increments` | No |
| `genres` | `2015_10_16_135253_create_genres_table.php` | `name` (string 100) | unique `name` | `increments` | No |
| `genre_artist` → `genreables` | `2015_10_16_135754_create_genre_artist.php`, upgraded to polymorphic by `2019_09_30_152608_update_genre_artist_table_to_v2.php`, indexed by `2019_11_16_150409_add_indexes_to_genreables_table.php` | originally `genre_id`, `artist_id`; v2 migration converts it into a generic `genreables` polymorphic pivot (`genreable_id`, `genreable_type`) so Genre can attach to Artist/Album/Track | unique `(artist_id, genre_id)` → superseded by polymorphic indexes on `genreable_id`, `genre_id` | `increments` | No |
| `artist_track` | `2019_09_18_131640_create_artist_track_table.php` | `artist_id`, `track_id` (both indexed), `primary` (bool, indexed) | unique `(artist_id, track_id)` | `increments` | No |
| `artist_album` | `2021_04_28_153802_create_artist_album_table.php` | `artist_id`, `album_id` (both indexed), `primary` (bool, indexed) | unique `(artist_id, album_id)` | `increments` | No |
| `reposts` | `2019_10_02_192908_create_reposts_table.php` | `repostable_id`, `repostable_type` (polymorphic), `user_id` | unique `(repostable_id, repostable_type, user_id)` | `increments` | No |
| `lyrics` | `2017_09_16_155557_create_lyrics_table.php` | `text`, `track_id` (unique+indexed = enforced 1:1); later `is_synced`, `duration` added (2024) | unique `track_id` | `increments` | No |
| `bio_images` → `profile_images` | `2019_10_31_154730_create_bio_images_table.php`, renamed `2021_04_17_175627_rename_bio_images_table_to_profile_images.php` | `url`, `artist_id` (indexed) | — | `increments` | No |
| `user_profiles` → `profile_details` | `2019_10_04_140608_create_user_profiles_table.php`, renamed `2026_01_01_134917_rename_user_profiles_table_to_profile_details.php` | `description`, `city`, `country`, `user_id` (unique+indexed = 1:1 user profile); `artist_id` added later (`2021_04_16_184910`) for artist bios folded in (`2021_04_16_185035_move_artist_bios_to_user_profiles.php`) | unique+index `user_id` | `increments` | No |
| `user_links` → `profile_links` | `2019_10_04_140907_create_user_links_table.php`, renamed `2021_05_09_180332_rename_user_links_table_to_profile_links.php` | `url`, `title`, `user_id` (indexed); morph columns added later (`2021_05_09_180652_add_columns_to_profile_links_table.php`) to become polymorphic `linkeable` | — | `increments` | No |
| `channels` | `2019_10_06_122651_create_channels_table.php` | `slug` (unique), `name`, `internal`, `description`, `type` (indexed), `public` (indexed), `user_id` (bigint, nullable, indexed), `config` (longText, JSON-encoded settings blob) | unique `slug` | `id()` (bigint) | No |
| `channelables` | `2019_10_06_132717_create_channelables_table.php` | `channel_id`, `channelable_type`, `channelable_id`, `order` | unique `(channelable_type, channelable_id, channel_id)` named `channelables_unique` | `increments` | No (note: column spelled `unsgined()` — a typo in the source that still works but is a code-quality smell) |
| `track_plays` (migration file named `plays`) | `2019_10_15_171019_create_plays_table.php` | `user_id` (nullable, indexed), `track_id` (indexed), `created_at` (timestamp only, no `updated_at`), `platform`, `device`, `browser`, `location` (all indexed, for analytics slicing) | indexes on every dimension column; later a composite performance index added (`2026_01_22_114904_add_performance_index_to_track_plays_table.php`) | `increments` | No |
| `backstage_requests` | `2021_04_22_163240_create_backStage_requests_table.php` | `type` (indexed, default `become-artist`), `artist_name`, `artist_id` (bigint, nullable), `data` (text/JSON), `user_id` (bigint, indexed), `status` (indexed, default `pending`) | — | `id()` (bigint) | No |
| `user_artist` | `2021_04_24_164138_create_user_artist_table.php` | `user_id`, `artist_id` (both bigint, indexed), `role` (indexed, default `artist`) | unique `(user_id, artist_id)` | `id()` | No |

**RECOMMENDATION:** The `genre_artist` → `genreables` evolution (§ above) is a good **REUSABLE ENGINEERING CONCEPT**: a simple two-column pivot was migrated in-place into a generic polymorphic pivot once a second attachable type (Track, Album) was needed, instead of creating parallel `genre_album`, `genre_track` tables. The independent SNS schema should default new "tag-like" or "reaction-like" associations (likes, reactions, bookmarks, genres/categories) straight to a polymorphic pivot (`*able_id` / `*able_type`) from day one, rather than retrofitting later — BeMusic had to do a live-data migration (`2019_09_30_152608_update_genre_artist_table_to_v2.php`, `2021_04_28_153950_migrate_albums_to_many_to_many_artist_relation.php`) to get there.

### 1.2 Auth / misc main-app tables

| Table | Migration | Notes |
|---|---|---|
| `social_profiles` | `common/foundation/.../2015_04_127_156842_create_social_profiles_table.php` (foundation, not main app — see §2) | OAuth provider links |
| `personal_access_tokens` | `2019_12_14_000001_create_personal_access_tokens_table.php` — **identical filename exists in both `database/migrations/` and `common/foundation/database/migrations/`** (Laravel Sanctum's stock migration, duplicated because the app vendors its own copy alongside the common package's). **UNRESOLVED**: could not fully verify from migration content alone whether Laravel's migration-dedup (`Schema::hasTable` guard, present in many other duplicated files) guards this one; not fatal (idempotent `Schema::create` would simply throw if genuinely run twice, so in practice only one package's migration runs/wins at deploy time), but is file-level duplication worth cleaning up if forking this app. | 
| `failed_jobs` | `2021_05_20_190631_create_failed_jobs_table.php` | Stock Laravel queue-failure table |

---

## 2. Foundation package tables (`common/foundation/database/migrations/`)

The foundation package underlies auth, billing, roles/permissions, workspaces, settings, comments, notifications, uploads, moderation and CMS concerns shared by all apps built on this framework (BeMusic is one consumer). 147 migration files total; table below covers every `create_*` migration plus the significant `alter` migrations that changed a table's shape materially.

### 2.1 Auth / users

| Table | Migration | Key columns | Notes |
|---|---|---|---|
| `users` | `2014_10_12_000000_create_users_table.php` | `username`, `first_name`, `avatar_url`, `gender`, `permissions` (text/JSON — role permission overrides stored inline), `email` (unique), `password` (varchar 60 — bcrypt-sized), `card_brand`, `card_last_four`, `rememberToken` | `increments` PK (legacy int). `password` later made nullable (`2017_09_17_152854_make_password_column_nullable.php` — to support OAuth-only accounts). Many `add_columns_to_users_table` alters follow (billing fields, avatar, etc.) |
| `password_resets` | `2014_10_12_100000_create_password_resets_table.php` | stock Laravel reset-token table | No PK id column (token table pattern) |
| `social_profiles` | `2015_04_127_156842_create_social_profiles_table.php` | OAuth provider identity records, `user_id` | No FK |
| `active_sessions` | `2023_05_13_132948_active_sessions_table.php` | `session_id`, `token` (both indexed), `user_id` (`foreignId()` — the one place a typed FK column helper is used, **without `constrained()`**), `ip_address`, `user_agent` | `id()` bigint PK |
| `otp_codes` | `2024_05_16_142030_create_otp_codes_table.php` | `code`, `user_id` (plain int, indexed), `type`, `expires_at` (indexed) | No soft delete, no FK |
| `bans` | `2023_05_09_124348_create_bans_table.php` | `morphs('bannable')`, `nullableMorphs('created_by')`, `comment`, `expired_at` (indexed), **`softDeletes()`** | One of only two tables in the entire codebase using soft deletes (see §4) |

### 2.2 Roles / permissions

| Table | Migration | Notes |
|---|---|---|
| `groups` → `roles` | `2016_07_14_153703_create_groups_table.php`, renamed `2018_07_26_142339_rename_groups_to_roles.php` | `name` (unique), `permissions` (text/JSON blob — **not normalized**, role-level permissions stored as a serialized blob rather than rows), `default`, `guests` (bools) |
| `user_group` → `role_user`-equivalent | `2016_07_14_153921_create_user_group_table.php`, columns renamed `2018_07_26_142842_rename_user_role_table_columns_to_roles.php` | pivot, `created_at` column added later (`2021_07_17_093454`) |
| `permissions` | `2019_06_18_133933_create_permissions_table.php` | `name` (unique, varchar 30), `group` (varchar 30) — this is a catalog of *permission definitions*, separate from the role's inline `permissions` blob above (two parallel permission systems coexist) |
| `permissionables` | `2019_06_18_134203_create_permissionables_table.php` | polymorphic grant table: `permission_id`, `permissionable_id`, `permissionable_type`, `restrictions` (text/JSON) — lets a permission be granted to an arbitrary model, not just a role |

**RECOMMENDATION:** The dual permission system (role's inline JSON `permissions` column *and* a normalized `permissions`/`permissionables` polymorphic grant table) is architecturally messy — two sources of truth for "can this actor do X." The independent SNS should pick one: either a normalized Gate/Policy + `permissionables`-style polymorphic grant table (closer to Laravel idioms), or a role-based blob, not both.

### 2.3 Billing / monetization

| Table | Migration | Amount column type | Notes |
|---|---|---|---|
| `billing_plans` | `2018_01_10_161706_create_billing_plans_table.php` | **`amount` = plain `integer`** (nullable), `currency`, `currency_symbol` | Legacy plan table. `uuid` column present but used only as a secondary identifier, **not the primary key** (PK is still `increments`). `parent_id` int with no FK. |
| `subscriptions` | `2018_01_10_140732_create_subscriptions_table.php` | — (plan amount lives on `billing_plans`/`prices`, not duplicated here) | `user_id`, `plan_id` (string, references `billing_plans`/`products` loosely), `gateway`, `gateway_id` (unique), `quantity`, `trial_ends_at`/`ends_at`/`renews_at` |
| `invoices` | `2019_07_20_141752_create_invoices_table.php` | **No amount column at all** — only `subscription_id`, `paid` (bool), `uuid`, `notes` | **Significant gap**: the invoice record does not itself store a line-item amount/currency; actual amounts presumably come from the gateway's own invoice object at render time, not persisted locally. This is a ledger-integrity risk: there is no durable, queryable local record of how much was actually charged per invoice. |
| `products` | `2022_08_11_170041_create_products_table.php` | — | Newer Stripe/Paypal-products-style catalog, superseding/complementing `billing_plans`: `name`, `description`, `uuid`, `feature_list` (text/JSON), `position`, `recommended`, `free`, `hidden` |
| `prices` | `2022_08_11_160401_create_prices_table.php` | **`amount` = `decimal('amount', 13, 2)`** — correct fixed-point money type | `currency`, `interval`, `interval_count`, `product_id` (plain int, indexed, no FK), `stripe_id`, `paypal_id`, `default` (bool) |

**VERIFIED — significant and directly useful finding:** BeMusic's billing schema **evolved from an incorrect money type to a correct one within the same codebase**. The original `billing_plans.amount` (2018) is a plain `integer` with no documented unit convention (could be cents or whole currency units — ambiguous, and the model/migration gives no hint either way). The newer `prices.amount` (2022, apparently introduced to support a more modern products/prices billing model alongside or replacing billing_plans) correctly uses `decimal(13,2)`. **RECOMMENDATION:** the independent SNS platform should start directly with the `prices`-style pattern — `decimal(13,2)` (or `decimal(19,4)` if multi-currency rounding headroom is wanted) for every money column, never a bare `integer`/`float`, and should additionally persist the charged amount+currency directly on any `invoices`/`transactions`/`ledger` row rather than only a `paid` boolean as BeMusic's `invoices` table does — that boolean-only design is itself a ledger-integrity gap worth not repeating, parallel to the "no transactional link between balance and ledger rows" risk flagged for Sngine in `engineering/security-audit.md` / `engineering/database-analysis.md`.

### 2.4 Content / CMS / moderation

| Table | Migration | Notes |
|---|---|---|
| `tags` | `2016_05_12_190852_create_tags_table.php` | `name` (unique, indexed), `display_name`, `type` (indexed, default `custom`) — generic tag catalog; BeMusic's `App\Models\Tag` and `App\Models\Genre` (which **extends** `Tag`, overriding `$table = 'genres'` — a single-table-inheritance-flavored pattern, see `app/Models/Genre.php`) both ultimately key off this shared concept, though `genres` is physically a separate table, not literally rows in `tags` |
| `taggables` | `2016_05_12_190958_create_taggables_table.php` | `tag_id`, `taggable_id`, `taggable_type`, `user_id` (nullable) — polymorphic pivot; unique `(tag_id, taggable_id, user_id, taggable_type)` |
| `uploads` → `file_entries` | `2016_05_26_170044_create_uploads_table.php`, renamed by `2018_08_07_124200_rename_uploads_to_file_entries.php` + `2018_08_07_124327_refactor_file_entries_columns.php` | `name` (indexed), `file_name` (unique, varchar 36 — UUID-shaped), `file_size`, `mime`, `extension`, **`user_id` declared as `string`, not integer** (a latent type bug carried from 2016), `url`, `thumbnail_url` | Later migration (`2018_08_07_140440_migrate_file_entry_users_to_many_to_many.php`) moves file ownership to a many-to-many model |
| `uploadables` → file-entry pivot, renamed `2018_08_31_104145_rename_uploadables_table.php` | `2016_05_27_143158_create_uploadables_table.php` | `upload_id`, `uploadable_id`, `uploadable_type` — polymorphic attachment pivot (what BeMusic's `HasAttachedFileEntries` trait / `attachedFileEntriesRelation()` calls use, e.g. `Album::uploadedImage()`) |
| `custom_pages` (renamed from `pages`) | `2017_07_02_120142_create_pages_table.php`, renamed `2019_06_15_114320_rename_pages_table_to_custom_pages.php` | CMS page content; gets `type`/`title` columns later (`2018_11_26`), `user_id` (`2019_06_13`), and — notably — **gains `softDeletes()` in `2026_03_13_110000_add_deleted_at_to_custom_pages_table.php`**, the *second* of only two soft-delete adopters in the whole schema |
| `comments` | `2019_10_20_143522_create_comments_table.php` | `content`, `parent_id` (nullable, self-referential, indexed — threaded replies), `path` (materialized path string, indexed — efficient thread-tree reads), `user_id`, `commentable_id`/`commentable_type` (polymorphic) | Later alters (`2019_10_20_150654_add_columns_to_comments_table.php`, `2025_08_11_123921_add_position_created_at_index_to_comments_table.php`) add ordering/position support and a composite perf index |
| `comment_reports` | `2023_06_11_124655_create_comment_reports_table.php` | Moderation/report queue for comments |
| `notifications` | `2019_10_23_134520_create_notifications_table.php` | Stock Laravel DB-notifications table: `uuid` **primary key** (the one table in the schema where UUID is the actual PK, not a side column), `type`, `morphs('notifiable')`, `data` (text/JSON), `read_at` |
| `notification_subscriptions` | `2020_01_26_143733_create_notification_subscriptions_table.php` | per-user notification-channel opt-in/opt-out rows |
| `localizations` | `2017_07_11_122825_create_localizations_table.php` | i18n string overrides |
| `css_themes` | `2019_07_08_122001_create_css_themes_table.php` | admin-customizable theme/CSS presets |
| `custom_domains` | `2019_06_08_120504_create_custom_domains_table.php` | multi-tenant custom-domain mapping; `global` column added later (`2019_08_19_121112`) |
| `csv_exports` | `2021_06_05_182202_create_csv_exports_table.php` | async export job tracking, `uuid` secondary column |
| `schedule_log` | `2024_05_12_133925_create_schedule_log_table.php` | scheduled-command run history |
| `outgoing_email_log` | `2024_05_15_123455_create_outgoing_email_log_table.php` | sent-email audit trail |
| `pulse tables` | `2023_06_07_000001_create_pulse_tables.php` | Laravel Pulse (first-party app-performance monitoring) stock tables |

### 2.5 Multi-tenant / workspaces

| Table | Migration | Notes |
|---|---|---|
| `workspaces` | `2020_07_22_165126_create_workspaces_table.php` | `name`, `owner_id` (int, indexed) |
| `workspace_invites` | `2020_07_23_145652_create_workspace_invites_table.php` | `uuid` secondary column used as the invite token |
| `workspace_user` | `2020_07_23_164502_create_workspace_user_table.php` | `user_id`, `workspace_id`, `role_id` (nullable), `is_owner` (bool); unique `(user_id, workspace_id)` |

**Note:** BeMusic itself does not appear to put music-catalog data behind workspace scoping in the main app's own tables (no `workspace_id` on `tracks`/`albums`/`artists`), but the foundation package carries full multi-tenancy primitives available to any app built on it — relevant if the independent SNS wants workspace/community-space scoping (see `social-graph` skill for groups/pages precedent from Sngine).

### 2.6 Queues

| Table | Migration | Notes |
|---|---|---|
| `jobs` | `2019_02_24_141457_create_jobs_table.php` and again `2024_06_15_123230_create_jobs_table.php` | Two separate `create_jobs_table` migrations exist at different dates in the same foundation package directory — almost certainly the newer one is guarded by `Schema::hasTable()` (consistent with the guard pattern seen throughout this package) so it's a no-op on an app whose jobs table already exists; **ASSUMPTION** (not fully read line-by-line) that both carry the `Schema::hasTable` idempotency guard seen elsewhere in this package. |
| `failed_jobs` | main app `2021_05_20_190631_create_failed_jobs_table.php` | — |

---

## 3. Indexing posture

**VERIFIED**, by direct grep count:
- Main app migrations: 53 files contain at least one explicit `->index(`.
- Foundation migrations: 63 files contain at least one explicit `->index(`.

Indexing is generally **reasonably well-matched to query shape** for the hot paths that were specifically optimized after the fact — e.g. `2020_03_30_150052_index_created_at_in_tracks_table.php`, `2023_02_01_172721_add_admin_sorting_indexes.php`, `2025_08_11_123921_add_position_created_at_index_to_comments_table.php`, `2026_01_22_114904_add_performance_index_to_track_plays_table.php` are all later, dedicated migrations whose names show they were added in response to real slow-query findings, not designed upfront. **RECOMMENDATION:** the independent SNS should front-load composite indexes (foreign-key column + the sort/filter column it's commonly combined with, e.g. `(owner_id, created_at)`) in the *first* migration for a table rather than bolting them on reactively years later, which is the pattern BeMusic repeatedly followed.

Pivot/polymorphic tables consistently get a composite `unique()` on their natural key tuple (e.g. `(likeable_id, likeable_type, user_id)`, `(tag_id, taggable_id, user_id, taggable_type)`, `(channelable_type, channelable_id, channel_id)`) — this is a **good REUSABLE PATTERN**: every polymorphic pivot in this schema enforces idempotency (can't like/tag/attach the same thing twice) via a composite unique index even though it never enforces referential integrity via FK. **RECOMMENDATION:** adopt the same composite-unique discipline on every pivot/polymorphic table in the new schema, and additionally add the FK constraints BeMusic omits (see `08-database-relationships.md` §FK verdict).

---

## 4. Soft deletes / timestamps / PK convention

**VERIFIED:**
- **Soft deletes are the exception, not the rule.** Only two tables in the entire 252-migration schema use `softDeletes()`: `bans` (`common/foundation/.../2023_05_09_124348_create_bans_table.php`) and `custom_pages` (added retroactively in `2026_03_13_110000_add_deleted_at_to_custom_pages_table.php`). Every other table — including the core catalog (`tracks`, `albums`, `artists`, `playlists`) and billing (`subscriptions`, `invoices`) — uses hard deletes, backed by application-level cascade-delete services (e.g. `app/Services/Tracks/DeleteTracks.php`, `app/Services/Albums/DeleteAlbums.php`, `app/Services/Artists/DeleteArtists.php`, `app/Listeners/DeleteModelsRelatedToUser.php` — discovered via grep for `'likes'` usage, confirming cascade-cleanup is handled in PHP listeners rather than DB `ON DELETE CASCADE`).
- **Timestamps are inconsistent.** Most tables have full `timestamps()` (`created_at`+`updated_at`), but several intentionally suppress `updated_at` at the model level via `const UPDATED_AT = null;` for high-volume, append-only tables: `TrackPlay` (`app/Models/TrackPlay.php`) and `Like` (`app/Models/Like.php`). `track_plays` additionally only has a plain `timestamp('created_at')` column in its migration (no `updated_at` column exists at all), consistent with the model-level suppression — a sensible **REUSABLE PATTERN** for high-write analytics/event tables (no point paying for an `updated_at` column/index on rows that are never updated).
- **PK convention is mixed, not consistent.** Main app: 21 migrations use legacy `->increments()` (int) vs. 4 using `->id()` (bigint) — the newer tables (`channels`, `backstage_requests`, `user_artist`) use `id()`, everything from the pre-2019 music-catalog core uses `increments()`. Foundation: 23 `increments()` vs. 11 `id()`, same era-based split. **This means `JOIN`s between an old `increments()`-PK table and a column that was later widened, or between int and bigint FK-shaped columns, can have subtle type mismatches** — worth checking column-by-column if forking this schema rather than assuming uniform `bigint` throughout.
- **UUIDs are never used as a primary key** except for the stock Laravel `notifications` table (`uuid('id')->primary()`). Everywhere else `uuid()` appears (`billing_plans`, `workspace_invites`, `csv_exports`, `products`), it is a **secondary** column alongside the real auto-increment PK, used as an external-facing token/identifier — a deliberate and reasonable pattern (don't expose sequential IDs in public URLs, but don't pay UUID's indexing/storage cost as the join key either).

**RECOMMENDATION for the independent SNS:** pick one PK convention (bigint `id()`) and apply it uniformly from the first migration — do not repeat BeMusic's multi-era drift. Adopt BeMusic's UUID-as-secondary-token pattern for anything user-facing (public profile slugs, invite links, export download tokens) while keeping bigint as the actual join key. Use `const UPDATED_AT = null` + timestamp-only (no `updated_at` column) for append-only event tables (plays, impressions, feed-ranking signals) exactly as BeMusic does for `track_plays`/`likes`.

---

## 5. Known gaps in this inventory (UNRESOLVED)

- Not every one of the ~180 non-`create_*` alter migrations was individually read line-by-line; the ones covering structurally significant changes (renames, column-type changes, polymorphic conversions, index additions) were specifically located and read via targeted grep + read, but a small number of narrowly-scoped alters (e.g. single nullable-column additions) were inferred from filenames only. None found change the FK-constraint verdict (§0), which was verified by exhaustive grep across both full directories, not sampling.
- `common/foundation/src/*/Models/*` (Auth, Billing, Roles, Workspaces, Settings model classes) were **not** read in this pass — this document is migration/schema-focused; model-level relationship/cast/fillable detail for the foundation package's own models (as opposed to BeMusic's own `app/Models/*`, which are fully covered) is reserved for a follow-up pass if needed. `08-database-relationships.md` covers the `app/Models/*` relationships in full and notes this gap again.
- Two same-named `create_jobs_table` migrations (§2.6) and two same-named `create_personal_access_tokens_table`/`create_follows_table` migrations existing in *both* `database/migrations/` and `common/foundation/database/migrations/` were identified but not traced to confirm which one actually executes at deploy time (almost certainly guarded by `Schema::hasTable()`, consistent with the guard pattern used throughout this package, but not individually confirmed for every duplicate).
