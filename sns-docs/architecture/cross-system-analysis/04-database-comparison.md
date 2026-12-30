# Database Comparison

## Foreign keys — the headline finding

**Both systems have zero enforced foreign-key constraints.**

- **Sngine**: 204 tables, zero FK/CONSTRAINT clauses anywhere (verified by direct grep of `install.php`, re-confirmed in the Phase 3 verification pass).
- **BeMusic**: 252 migrations total (105 in `bemusic/database/migrations` + 147 in `common/foundation/database/migrations`), **zero** `->foreign()`, `->constrained()`, or `->references()` calls across all of them. One `foreignId()` call exists (`common/foundation/.../active_sessions_table.php:20`) but without `->constrained()`, so it's a typed+indexed column only, not an enforced FK.

This directly overturns the working assumption (recorded in the original `.claude/CLAUDE.md`) that BeMusic would be the "does FKs correctly" counter-example. **It is not.** Both reference systems share this exact architectural gap. The independent SNS platform must use real FK constraints from its very first migration regardless of which codebase informs its design — this was already policy (`.claude/CLAUDE.md` rule 5, `database-architecture` skill) and remains unchanged, just no longer attributable to "BeMusic already proves this is easy."

## Content modeling

- **Sngine**: a single `posts` hub table with ~25 satellite tables, discriminated by an unconstrained `varchar` `post_type` column — hand-rolled single-table-inheritance for all feed content.
- **BeMusic**: **no equivalent hub table.** Each content type (Track/Album/Artist/Playlist) independently opts into shared generic behaviors — likeable, commentable, repostable, taggable, genreable, channelable — via **dedicated polymorphic pivot tables**, each enforcing a composite UNIQUE index (but, consistent with the FK finding above, no FK) for idempotency. `Channel` is a generic polymorphic curated-collection container spanning 6 content types via a `channelables` pivot (type + id + order column).

**Comparison**: Sngine's single hub table couples every content type's core columns together and makes adding a new post type a schema-and-code change in one place; BeMusic's per-behavior-pivot approach is more decoupled — a model becomes "likeable" by having rows in `likeables`, with no change to its own table. **Recommendation**: the independent platform should generalize BeMusic's per-behavior-pivot pattern (reactions, comments, tags, saves/bookmarks, curated-collection membership) rather than copying Sngine's single polymorphic hub — it composes better and doesn't force unrelated content types to share a table shape.

## Money / ledger integrity

- **Sngine**: ~10 independent ledger/payment tables + 5 separate float balance columns directly on `users`, no transactional link between a ledger write and a balance update; several `amount` columns are `varchar(32)`.
- **BeMusic**: mixed but trending correct — legacy `billing_plans.amount` is a bare `integer` (ambiguous unit, a leftover), but the newer `prices.amount` uses `decimal(13,2)` and invoice amounts are integer cents (commented as such). However, `invoices` has **no amount column at all** (only a `paid` boolean) — a ledger-integrity gap directly analogous in shape to Sngine's balance/ledger disconnect, just smaller in surface area since BeMusic has no wallet system at all (pure Stripe/PayPal subscription billing, no internal balance to desync).

**Verdict**: neither system is a safe reference for money handling. The independent platform's money/ledger design must be built from first principles — `decimal` columns (or an integer-minor-units convention applied consistently, never mixed), every balance change wrapped in a DB transaction with its ledger row, and an `invoices`-equivalent table that actually stores the amount it represents.

## Indexing

- **Sngine**: inconsistent even within its own schema — `dating_swipes`/`dating_matches` are well-indexed; `notifications`, `conversations_messages`, and `friends` are missing composite indexes their access patterns need.
- **BeMusic**: consistent eager-loading and generally sensible indexes per the performance research pass; one flagged query (`FetchContentForChannelFromLocal::nonEmptyGenres()`, a GROUP BY/aggregate-ORDER BY join on `genreables.genre_id`) needs its index confirmed but wasn't proven missing.

**Verdict**: BeMusic's indexing discipline is visibly better, though not perfect. Index every foreign-key-shaped column plus whatever the actual query's `WHERE`/`ORDER BY` needs — verified against real query plans, not assumed from the schema alone.

## PK/soft-delete/timestamp conventions

- **Sngine**: 190/204 tables use surrogate auto-increment PKs; 14 use natural/composite PKs — a minor inconsistency.
- **BeMusic**: a **bigger** inconsistency — `increments()` (legacy `int`) vs. `id()` (`bigint`) mixed throughout both migration sets across different eras of the product's life; soft deletes used on only 2 of ~150+ tables, both added years after the table was created; UUID used as a PK exactly once (`notifications`), elsewhere always a secondary token column alongside the real auto-increment PK. Append-only tables (`likes`, `track_plays`) correctly suppress `updated_at` via `const UPDATED_AT = null` — a small but genuinely good detail.

**Verdict**: pick one PK convention (recommend `bigint` auto-increment as the default, UUID only where a publicly-exposed, non-enumerable identifier is a real requirement) and apply it uniformly from migration #1 — don't let it drift across years of feature work the way both reference systems did.

## Permissions schema smell (BeMusic-specific, worth flagging)

BeMusic's foundation package has **two overlapping permission representations**: an inline JSON `permissions` blob on roles *and* a normalized `permissions`/`permissionables` polymorphic grant table. This is a design smell — two sources of truth for the same concept — not a pattern to repeat in the independent platform, even though the underlying "permissions attach polymorphically to user/role/plan" idea (see `03-authentication-comparison.md`) is worth keeping.
