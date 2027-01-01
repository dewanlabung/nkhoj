# Sngine v5.1 — Entity Relationships, Integrity & Normalization Analysis

> Companion to `schema-inventory.md`. Everything below is derived from the actual column names, index definitions and `enum`/`varchar` constraints read out of `sngine/install.php`; relationship directions are inferred from column naming (`post_id`, `user_id`, `node_id`/`node_type` pairs) since **no `FOREIGN KEY` constraint exists anywhere in the schema** to state them formally.

## 0. The central fact: zero database-level referential integrity

A full scan of all 10,055 lines of `install.php` finds **no `FOREIGN KEY`, `REFERENCES`, or `CONSTRAINT` clause**. Every relationship described below is enforced only by PHP application code (presumably in model/query classes not covered by this schema-only pass). Practical consequences for a Laravel rewrite:

- Orphaned rows are possible today (e.g. a `posts_comments` row surviving after its `posts` row is deleted, if any code path deletes the parent without cascading to children). A migration importer must assume the live data may already contain orphans and either clean them or tolerate them.
- `ON DELETE CASCADE`/`ON DELETE SET NULL` behavior, where it "feels" like it should exist (deleting a post should delete its 46 satellite-table rows, its comments, reactions, saves, etc.), is handled by explicit PHP delete calls per-table today — easy to miss one when adding a new post type. Laravel's rewrite should restore this at the database layer (real FKs with `cascadeOnDelete()`) rather than only in model `deleting` events.
- Several polymorphic `node_type` columns are free `varchar`/`enum` with no catalog table enforcing valid values (e.g. `posts_comments.node_type enum('post','photo','comment')` is at least constrained by MySQL's enum; but `reports.node_type`, `subscribers.node_type`, `log_points.node_type`, `monetization_plans.node_type`, `custom_fields_values.node_type` are plain `varchar(32)`/`varchar(64)/varchar(128)` with **no** constraint at all — any string is accepted by the database).

## 1. The `posts` polymorphic family (hub-and-satellite pattern)

`posts` is a single hub table shared by every content type. Each row carries:
- Ownership: `user_id` + `user_type enum('user','page')` — a **manual polymorphic "morph" pair**, equivalent to Laravel's `morphTo()/morphs()` but hand-rolled with an enum instead of a class-string type column.
- Context: optional `group_id`, `event_id`, `wall_id` (profile-wall posting), each nullable and mutually non-exclusive at the schema level (a post could theoretically have both `group_id` and `event_id` set — the app must enforce "only one context" itself).
- Discriminator: `post_type varchar(32)` tells the application which satellite table(s) to join. There is **no catalog/enum of valid `post_type` values** in the schema (it's a free varchar) — the full list of valid types must be read from PHP constants, not the database.
- Rollup counters: 7 reaction counts, `comments`, `shares`, `views` — all denormalized, updated by application code whenever a child `posts_reactions`/`posts_comments`/`posts_views` row is inserted/deleted. No database trigger keeps them in sync; a Laravel rewrite should use model observers or (better) a scheduled reconciliation job as a safety net, since manual DB edits or bugs can desync these counts today with nothing to catch it.
- `origin_id` — self-referential FK-like pointer back to another `posts.post_id`, used for share/repost chains (`posts` also has `(origin_id,user_id)` and `(origin_id)` indexes supporting "who re-shared this post" lookups).

Satellite tables join to `posts` 1:1 (or 1:many for multi-row types) via a `post_id` column with a plain secondary `KEY` (never a unique key tying `post_id` back to a specific `posts.post_type`, so the database cannot prevent e.g. a `posts_videos` row from existing against a post whose `post_type` is `'photo'`). The 25 direct 1:1/1:many satellite tables are:

```
posts_articles, posts_articles_references, posts_audios, posts_collaborative_users,
posts_comments (via node_type='post'), posts_courses, posts_courses_applications,
posts_files, posts_funding, posts_funding_donors, posts_hidden, posts_jobs,
posts_jobs_applications, posts_links, posts_live, posts_live_users, posts_locations,
posts_media, posts_merits, posts_offers, posts_paid, posts_photos, posts_photos_albums
(indirect, via album not post_id), posts_polls, posts_polls_options (via poll_id, not
post_id, so it's two hops from posts), posts_products, posts_reactions, posts_reels,
posts_rich_text, posts_saved, posts_search, posts_videos, posts_views
```

This is the textbook case for Laravel's **Single Table Inheritance / polymorphic relations**. Two realistic rewrite strategies, both better than copying the pattern verbatim:

1. **Keep hub-and-satellite, but formalize it**: one `posts` table with real `morphs()`/foreign keys per satellite, each satellite table named consistently and only ever queried through a `post_type` → model-class map (an explicit `MorphMap`), with a DB-level check (e.g. a `post_type` enum or a lookup table) so invalid types are impossible.
2. **Collapse low-complexity satellites into a JSON `payload` column** on `posts` (or a single `post_meta` key-value table) for types whose satellite table is small and rarely queried independently (e.g. `posts_rich_text`, `posts_colored_patterns` reference, `posts_merits`, `posts_offers`) — reserve dedicated tables for types with real relational needs (comments on it, independent reactions, heavy indexing — `posts_photos`, `posts_videos`, `posts_products`, `posts_jobs`).

Either way, **do not** keep a 25-table satellite family with no DB-level link to a `post_type` catalog — that's the single biggest integrity gap in this part of the schema.

### Comments are a second hub-and-satellite layer, reusing posts' polymorphism
`posts_comments.node_id` + `node_type enum('post','photo','comment')` means a comment can attach to a post, a photo, **or another comment** (making replies self-referential within the same table, with no `parent_id` column — "comment on a comment" is only distinguishable from "comment on a post" by `node_type`, not by an explicit thread depth or parent pointer). A Laravel rewrite should likely split this into `comments` (polymorphic `commentable`) + an explicit `parent_id` for reply threading, which is both more standard and removes the ambiguity between "this is a reply" vs. "this is a top-level comment on something called a comment."

## 2. Social graph: `friends` vs `followings`

- `friends(user_one_id, user_two_id, status)` is a **single row per undirected pair**, with a `tinyint(1) status` whose meaning (pending vs accepted vs which side initiated) is not self-documenting at the schema level — must be read from PHP constants. The unique key `(user_one_id, user_two_id)` plus separate secondary keys on each column supports "my friends" and "my pending requests" queries from either side, but every query must handle checking **both column orders** (is user X in column 1 or column 2 for this row?) since there's no canonical ordering constraint. A rewrite should either canonicalize ordering (`LEAST`/`GREATEST` at write time) or — cleaner — split into a `friend_requests` table (directional, with status) and a `friendships` table (one row per confirmed pair, still needing a canonical order or a normalized two-row model).
- `followings(user_id, following_id)` is a clean directional one-way edge — no design concerns.
- Both friend status and follow relationship are **not** consulted by a foreign key when `posts.privacy`/`user_privacy_*` enums are evaluated (e.g. `privacy = 'friends'`) — that evaluation is pure application logic at read time, which is fine functionally but means there is no way to audit/enforce privacy rules at the database layer; it's worth keeping a Laravel policy/gate layer tightly tested given how many privacy enums exist on `users` and `posts`.

## 3. Messaging: `conversations` → `conversations_users` → `conversations_messages`

```
conversations (1) ──< conversations_users (membership + per-user read state) >── users
      │ 1
      │
      └──< conversations_messages (N) >── conversations_messages_media (N)
                     │                 >── conversations_messages_reactions (N)
                     │                 >── conversations_messages_paid (N)
                     └── reply_to (self-referential, nullable)
```

- `conversations.last_message_id`/`pinned_message_id` are **denormalized pointers forward** into `conversations_messages` — meaning `conversations` cannot be created before at least a first message exists, and every new message requires an `UPDATE conversations SET last_message_id = ...`, a write-amplification pattern that would map cleanly to a Laravel model observer/event but is worth flagging as a hot-row-contention risk on very active conversations (every message send writes two tables).
- `conversations_users` doubles as both the participant roster (who's in this conversation) and per-participant transient UI state (`seen`, `typing`, `deleted`). Mixing roster + ephemeral/live state in one durable table means `typing` toggles generate writes to the same table as permanent membership data — a rewrite should likely move `typing` state to a cache/broadcast channel (Redis/Pusher presence) rather than a database column, consistent with how most modern chat systems avoid persisting ephemeral typing indicators to disk.
- `conversations_messages_reactions` has a **unique key named `post_id_user_id`** even though the columns are `(message_id, user_id)` — a direct copy-paste artifact from the `posts_reactions` pattern, harmless functionally but a sign the schema was grown by copying existing tables rather than designed fresh each time (seen repeatedly elsewhere, e.g. `users_packages_points`'s unique key is literally named `user_id_poked_id`, copied from `users_pokes`).
- `conversations_messages_paid` has **no unique constraint** on `(message_id, user_id)` (only two separate non-unique keys), unlike the equivalent `posts_paid` table which *does* have a unique `(post_id,user_id)`. This is an inconsistency: the same "has this user unlocked this paid content" pattern is enforced at the DB level for posts but not for paid messages — a real duplicate-row risk in the current schema that a Laravel migration should fix by adding the missing unique constraint.

## 4. Monetization chain (packages → payment → ledger → wallet)

The "subscribe/purchase → get paid → record it" flow is **not a single linear chain** — it's several parallel, gateway-specific chains that converge only informally:

```
packages ──< packages_payments (package purchase, any gateway) 
                  │
                  ├── may also appear in: log_payments (generic payment log)
                  ├── may also appear in: payments_transactions (gateway+txn_id ledger)
                  └── may also appear in: users_recurring_payments (if subscription/recurring)

monetization_plans ──< subscribers (active sub record, polymorphic owner)
                  │
                  └──< log_subscriptions (payment history for that sub, with commission split)

Any purchase ──< one of: ccbill_payments / iyzico_payments / plisio_payments /
                 coinpayments_transactions / bank_transfers (gateway-specific record)
                  │
                  └── user's balance updated directly on `users.user_wallet_balance` /
                      `user_affiliate_balance` / `user_market_balance` / `user_funding_balance` /
                      `user_monetization_balance` / `user_points` (5 separate float balance
                      columns on `users`, each presumably incremented by application code when
                      the corresponding ledger table gets a row)

wallet_transactions ──  a generic in/out ledger against `users.user_wallet_balance`,
                        polymorphic source (node_id/node_type), but it's only one of at
                        least 6 ledger-like tables (log_payments, log_points, log_commissions,
                        log_subscriptions, wallet_transactions, users_spam_log-adjacent) —
                        none of them reference each other, so there is no single source of
                        truth for "why is this user's balance what it is."
```

**Key finding**: there is no single, authoritative ledger. Five separate float balance columns live directly on `users` (`user_wallet_balance`, `user_affiliate_balance`, `user_market_balance`, `user_funding_balance`, `user_monetization_balance`) plus `user_points`, each apparently maintained by incrementing/decrementing in application code whenever a row is written to one of ~10 different "log"/"payment" tables, with **no transactional linkage** (no FK, no shared transaction id format) between the balance mutation and the ledger row that justified it. This is the highest-risk area of the entire schema for money-handling correctness: a bug or a failed request between "insert payment row" and "update balance column" can desync them with no automatic way to detect or repair it.

**Recommendation for the Laravel rewrite**: Adopt a proper **double-entry style ledger** (a single `wallet_transactions` table that is the *only* writer of balance, with the running balance either computed on read or maintained via a single, well-tested service class / database transaction that always does "insert ledger row + update balance" atomically in one DB transaction) rather than 10 independently-written tables plus 6 balance columns. This is the single highest-value structural improvement available (see `database-analysis.md` recommendation #2).

Also note the **`amount` data type inconsistency**: `affiliates_payments.amount`, `funding_payments.amount`, `market_payments.amount`, `monetization_payments.amount`, `points_payments.amount`, `wallet_payments.amount`, `wallet_transactions.amount`, `payments_transactions.amount` are all `varchar(32)` (strings!), while `log_commissions.amount`, `log_subscriptions.price`, `iyzico_payments.amount`, `ccbill_payments.amount`, `plisio_payments.amount`, `payouts_items.amount decimal(15,2)` are numeric types. Storing money as a string prevents the database from enforcing numeric validity or doing arithmetic/aggregation in SQL, and risks locale/formatting bugs (e.g. `"1,234.56"` vs `"1234.56"`). A Laravel rewrite must standardize on `decimal(15,2)` (or an integer "cents" column) for every money column, matching the one subsystem that already does this correctly: `payouts_batches`/`payouts_items`.

## 5. Category taxonomies — 13 duplicate tables, same shape, never shared

`blogs_categories`, `courses_categories`, `developers_apps_categories`, `events_categories`, `funding_categories`, `groups_categories`, `jobs_categories`, `market_categories`, `merits_categories`, `offers_categories`, `pages_categories`, `posts_live_categories`, `posts_videos_categories`, `reports_categories` — **14 tables**, each with the identical column set (`category_id`, `category_parent_id`, `category_name`, `category_description`, `category_order`, and in `merits_categories`/`reports_categories` one extra field). None reference each other; each is scoped to exactly one feature by convention (the application only ever joins `posts_jobs.category_id` to `jobs_categories`, never cross-feature), but nothing in the schema prevents joining the wrong pair.

**Recommendation**: collapse into one `categories` table with a `categorizable_type` discriminator column (Laravel polymorphic-style, or simply a `scope` enum), each with its own `category_parent_id` self-reference scoped within the same `categorizable_type`. This removes 13 tables with zero loss of functionality and makes "show me all categories for feature X" a single parameterized query instead of 14 near-identical repository methods.

## 6. N+1 query risks inherent in the structure

Several patterns in the schema *guarantee* N+1-shaped access unless the Laravel rewrite deliberately eager-loads or denormalizes:

- **Feed rendering**: a single feed page must, for each `posts` row, conditionally join to the correct 1-of-25 satellite table based on `post_type` (a different join per row type), then separately join `posts_reactions`/`posts_comments` aggregates (already denormalized onto `posts`, so that part is fine) — but reaction/comment *content* (who reacted, the comment text) is a genuine N+1 risk when rendering "liked by Alice, Bob and 12 others" previews per post.
- **Profile pages**: `users` → `posts_photos_albums` (by `user_id`) → `posts_photos` (by `album_id`) is a two-hop relation with no composite index covering "get all photos across all of a user's albums" in one query — it requires fetching album IDs first, then photos, or a join.
- **Group/Page/Event parity**: because `groups`, `pages`, and `events` each duplicate their own cover/picture/album/boost columns rather than sharing an "ownable" polymorphic base, any feature built once for pages (e.g. "page boost analytics") must be reimplemented per table rather than queried generically — not strictly an N+1 risk, but a maintenance-cost multiplier that compounds query logic duplication across the codebase.
- **Notifications unread count**: `notifications` has a `(to_user_id)` index and a `(from_user_id,from_user_type)` index, but no composite `(to_user_id, seen)` index — see `indexing-performance-notes.md` — so computing an unread badge count likely does a full index scan filtered by `seen` rather than a tight range scan.
- **Monetization balance reconciliation**: as covered in §4, reconstructing "how did this balance get to its current value" requires scanning up to 6 separate ledger-like tables with no shared key, which is effectively an N+1 problem across *tables* rather than rows.

## 7. Other integrity gaps worth flagging explicitly

- `posts_reactions.reaction`, `posts_comments_reactions.reaction`, `posts_photos_reactions.reaction`, `stories_reactions.reaction`, `conversations_messages_reactions.reaction`, `forums_likes.reaction` are all free `varchar(32)` columns, **not** foreign keys into `system_reactions` (the actual reaction-type catalog table) — the catalog exists but is disconnected from every table that uses it. The 7 `reaction_*_count` denormalized columns on `posts`/`posts_comments`/`posts_photos`/`forums_threads`/`forums_replies`/`conversations_messages` hard-code exactly 7 reaction types (like/love/haha/yay/wow/sad/angry) as *columns*, so even though `system_reactions` is admin-manageable (implying reactions could be added/removed), the counter columns can't actually support a new reaction type without a schema migration — the catalog table's extensibility is illusory given how counts are stored.
- `hashtags.hashtag` has only a non-unique `KEY`, not a `UNIQUE KEY` — duplicate hashtag text rows are possible at the DB level.
- `invitation_codes.code` and `monetization_coupons.coupon_code` are both only non-unique `KEY`s, not unique — same risk for anything meant to be a redeemable code.
- `developers_apps.app_auth_secret` (OAuth client secret) and `developers_apps_users.access_token` are stored as plain `varchar`, with nothing in the schema indicating hashing — a security concern to carry into the rewrite's design (hash/encrypt at rest, as Laravel Passport/Sanctum already do by convention).
- `users.user_password` is `varchar(64)` — consistent with a hashed password (e.g. bcrypt output fits in 60 chars) rather than plaintext, but 64 chars would truncate a modern Argon2id hash; worth re-verifying against the actual hashing call before assuming compatibility in a migration.

---

*All relationships above were derived by cross-referencing column names and index definitions across all 204 tables in `install.php`; none assume behavior from PHP source files that were not part of this pass (only the schema was read for this task). Anything describing "application code enforces X" is an inference from the absence of a DB-level constraint, not a verified reading of the PHP model layer.*
