# Sngine v5.1 Database — Executive Summary

> Full detail in `sns-docs/database/schema-inventory.md`, `relationships.md`, `indexing-performance-notes.md`. This document is the condensed brief for planning the independent Laravel rewrite's schema.

## Headline numbers

- **204 tables**, verified by parsing every `CREATE TABLE` statement in `sngine/install.php` (10,055 lines) programmatically — 204 `CREATE TABLE`, 204 index-`ALTER TABLE` blocks, 190 `AUTO_INCREMENT`-`ALTER TABLE` blocks (14 tables intentionally use a natural/composite primary key instead).
- **Zero foreign-key constraints** anywhere in the schema. 100% of referential integrity is enforced in PHP application code, not the database.
- Uniform `InnoDB` / `utf8mb4` / `utf8mb4_general_ci` / `ROW_FORMAT=DYNAMIC` across all 204 tables — no storage-engine inconsistency to worry about when planning the migration.

## Domain breakdown (204 tables, no overlap, no omission)

| Domain | Tables |
|---|---|
| Content / Posts family | 46 |
| Monetization / Payments / Wallet | 37 |
| Users, Auth & Identity | 27 |
| Groups / Pages / Events / Forums | 20 |
| Marketplace Verticals (dating/jobs/courses/movies/games/funding) | 16 |
| Social Graph | 9 |
| Stories | 9 |
| Reviews / Support / Moderation | 9 |
| Messaging | 7 |
| System / Admin / Plugins / CMS | 11 |
| Live Streaming | 5 |
| Notifications & Announcements | 3 |
| Developers / API | 3 |
| Media / Profile Photos | 2 |
| **Total** | **204** |

Nearly 40% of the entire schema (83 of 204 tables) is `Content` + `Monetization` — confirming Sngine is primarily a content-feed engine with a very large bolted-on commerce/billing layer, not a lean social graph.

## The 5 most architecturally significant tables

1. **`posts`** — the hub of a 25-satellite-table polymorphic content system (articles, photos, videos, jobs, products, polls, live streams, funding campaigns, etc., all keyed by `post_id`). Understanding this hub-and-satellite pattern is the single highest-leverage thing to get right in the rewrite, because it touches feed rendering, every "content type" feature, moderation, and the reaction/comment subsystems. See `relationships.md` §1 for the full satellite map and two concrete restructuring options.
2. **`users`** — a ~190-column "god object" mixing identity, credentials, every privacy toggle (20+), every notification preference (15+), OAuth provider links for 9 providers, 5 separate monetary balance columns, and a 10-tier affiliate commission schedule inlined as 20 columns. This table is both the most-queried table in the system and the hardest to safely evolve as-is; it's the top candidate for decomposition (profile, settings, balances, OAuth identities each as their own table/model) in the rewrite.
3. **`conversations_messages`** — the chat hot path, structurally sound but missing the one composite index (`conversation_id` + ordering column) that its single most common query needs; also the table where write-amplification (updating `conversations.last_message_id` on every send) and ephemeral state (`typing` persisted to disk via `conversations_users`) both need rethinking for scale.
4. **`friends`** / the social-graph tables collectively — because they feed every privacy check (`user_privacy_wall = 'friends'`, etc.) across the rest of the schema, their correctness and index quality (currently missing a composite index pattern that `dating_matches` — a near-identical mutual-pair table — already demonstrates is known and achievable) has outsized blast radius.
5. **The monetization ledger set** (`log_payments`, `log_points`, `log_commissions`, `log_subscriptions`, `wallet_transactions`, plus 5 separate balance columns on `users`) — architecturally significant not because any single table is complex, but because **money correctness depends on ~10 independently-written tables and 5 balance columns staying in sync with no database-level transactional linkage between them.** This is the highest financial/data-integrity risk in the legacy design and the clearest "do this differently from day one" mandate for the rewrite.

## Five concrete recommendations for the independent Laravel schema

1. **Add real foreign keys everywhere a relationship exists**, with explicit `cascadeOnDelete()` / `nullOnDelete()` per relationship, replacing today's "PHP code remembers to delete the children" approach. This alone would have caught several of the inconsistencies found in this audit (e.g. `conversations_messages_paid` missing the unique constraint that its sibling `posts_paid` has).
2. **Replace the ~10-table, 5-balance-column monetization system with a single double-entry ledger.** One `wallet_transactions`-style table as the *only* writer of balance, wrapped in a database transaction with its corresponding balance update, with running balances either computed on read or maintained by one well-tested service — not scattered increment/decrement calls triggered from a dozen different payment-gateway handlers.
3. **Consolidate the 14 near-identical category tables** (`blogs_categories`, `courses_categories`, `events_categories`, `funding_categories`, `groups_categories`, `jobs_categories`, `market_categories`, `merits_categories`, `offers_categories`, `pages_categories`, `posts_live_categories`, `posts_videos_categories`, `reports_categories`, `developers_apps_categories`) into one polymorphic `categories` table with a `categorizable_type` discriminator. Same for the handful of structurally-duplicated generic payment-ledger tables (`market_payments`, `monetization_payments`, `points_payments`, `wallet_payments`, `affiliates_payments`, `funding_payments` all share one shape).
4. **Formalize the `posts` polymorphic family with Laravel's `MorphMap` and a real `post_type` catalog/enum**, and seriously consider collapsing the lowest-complexity satellite tables (`posts_rich_text`, `posts_merits`, `posts_offers`, `posts_colored_patterns`) into a single JSON `payload` column or a `post_meta` key-value table, reserving dedicated relational tables only for types that need independent querying/indexing at scale (photos, videos, products, jobs). Pair this with proper soft deletes (`deleted_at`) on `posts` and its satellites instead of the current ad-hoc `is_hidden`/`spam_hidden` boolean flags, so moderation and genuine deletion are no longer conflated.
5. **Fix the money data type and missing-uniqueness issues found in this audit before writing a single migration**: standardize every monetary column on `decimal(15,2)` (several legacy tables store `amount` as `varchar(32)`), add the missing `UNIQUE` constraints that exist inconsistently across otherwise-identical tables (`hashtags.hashtag`, `invitation_codes.code`, `monetization_coupons.coupon_code` should be unique; `conversations_messages_paid` should match `posts_paid`'s unique pair), and add the handful of high-value composite indexes identified in `indexing-performance-notes.md` (`notifications(to_user_id, seen, notification_id)`, `conversations_messages(conversation_id, message_id)`, and give `friends` the same `(user_x_id, status, id)` composite pattern `dating_matches` already uses correctly).

## What this analysis is and isn't

This is a **schema-only** reverse-engineering pass: every fact above was read directly out of `sngine/install.php`'s `CREATE TABLE`/`ALTER TABLE` statements (204/204 tables parsed and cross-checked programmatically), not inferred from memory of Sngine or from PHP application source. Statements about "application code enforces X" are inferences from the *absence* of a database-level constraint, not a verified reading of the PHP model/controller layer (which was out of scope for this pass). Next step: a companion pass over the actual PHP `includes/`/model layer to confirm which of the integrity gaps flagged here are in fact already mitigated in code, before finalizing migration priority.

Full supporting detail (per-table columns, full index lists, and per-table design notes) lives in:
- `sns-docs/database/schema-inventory.md`
- `sns-docs/database/relationships.md`
- `sns-docs/database/indexing-performance-notes.md`
