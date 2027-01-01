---
name: database-architecture
description: Use when designing migrations, schema changes, or indexes for the independent SNS platform — grounded in a full reverse-engineering of Sngine v5.1's 204-table MySQL schema and its specific integrity/indexing gaps.
---

# Database architecture

## Purpose

Design migrations and schema changes that are correct, indexed appropriately, and keep real referential integrity — informed by a verified, table-by-table audit of Sngine v5.1's schema (204 tables, zero foreign keys, inconsistent indexing).

## When to activate

- Writing any new migration.
- Adding a column, index, or relationship to an existing table.
- Reviewing a PR that touches `database/migrations/`.
- Designing the schema for a new feature module from `engineering/feature-mapping.md`.

## Architectural principles (verified from Sngine)

1. **Real foreign keys, always.** Sngine's entire 204-table schema has zero `FOREIGN KEY`/`CONSTRAINT` clauses — every relationship is PHP-enforced only (`sns-docs/database/relationships.md`). This is explicitly called out as the single biggest schema-level finding. Every new table with a relationship gets a real FK with an explicit `onDelete` policy.
2. **Polymorphic relations over per-type table proliferation, but only where it's genuinely the same shape.** Sngine's `posts` hub + ~25 satellite tables is a defensible pattern for genuinely different, relationally-rich payloads (a poll's options vs. a job's requirements) — keep this shape for content types. But its ~14 near-identical category tables (`blogs_categories`, `jobs_categories`, `events_categories`, ...) are pure duplication with no cross-reference — consolidate these into one polymorphic `categories` table from the start.
3. **Money is always `decimal`, never float or varchar.** Sngine has both float balance columns on `users` and `varchar(32)` amount columns in several payment tables (`sns-docs/database/schema-inventory.md`). Every money column in this platform is `decimal(precision, scale)`.
4. **Ledger + balance must be transactionally linked.** Sngine has 5 separate float balance columns on `users` with no DB transaction tying a ledger write to the balance update — identified as the single biggest architectural risk in the whole platform (`sns-docs/modules/monetization-wallet.md`). Every balance mutation in this platform happens inside a DB transaction that writes the ledger row and updates the cached balance together, or (better) computes balance from the ledger with no cached column at all until proven necessary.

## Implementation guidelines

- Index for the actual query shape, not reactively. Sngine shows both good examples (`dating_swipes`/`dating_matches` have well-tuned composite indexes) and bad ones (`notifications` has no `(to_user_id, seen)` composite, `conversations_messages` has no `(conversation_id, <order column>)` composite, `friends` lacks the composite pattern its own sibling table uses correctly) — see `sns-docs/database/indexing-performance-notes.md`. Before merging a migration for a frequently-queried table, write out the actual queries it will serve and index for those predicates.
- Use enum columns (or a lookup table + FK) for type discriminators, never a free-text string with no constraint — Sngine's `posts.post_type` has no DB-level enum at all.
- Soft deletes (`deleted_at`) on anything user-facing that needs an undo window; hard deletes only for genuinely ephemeral data.

## Database considerations

- Normalize for cross-vertical queries that the product will plausibly need (e.g., "all categories across features") rather than letting each new feature invent its own category table.
- Keep `users` from becoming a 190-column god-table (Sngine's actual state, per `sns-docs/database/schema-inventory.md`) — extract cohesive column groups (addresses, social links, AI usage, affiliate data) into their own related tables from the start.

## Security requirements

- Never store secrets or API keys in plaintext columns reachable by a general-purpose query; use Laravel's encrypted casts for anything sensitive.
- Any column holding user-submitted content that might be rendered as HTML needs an explicit escaping/sanitization strategy decided at the model layer, not left to each view.

## Common failure patterns to avoid

- Adding a new `*_categories` table instead of reusing a shared polymorphic one.
- Shipping a migration without the index the feature's primary query actually needs, then discovering it under load (exactly what Sngine's `notifications`/`conversations_messages` indexing gaps suggest happened there).
- A cached balance/counter column with no transactional link to the source-of-truth rows that derive it.

## Debugging procedures

- Slow query? First check `EXPLAIN` against the actual composite index, not just "an index exists on this column."
- Data integrity bug (orphaned row, inconsistent balance)? Check whether the operation that created the inconsistency was wrapped in a DB transaction — this is the recurring root cause class identified in Sngine's wallet/ledger design.

## Testing requirements

- Every migration gets a rollback tested (`migrate:rollback` in CI), not just a forward-migrate check.
- Money/ledger logic gets a concurrency test (two simultaneous writes to the same balance) given this is explicitly the highest-risk pattern found in the reference platform.

## Documentation requirements

- Any schema decision that deviates from an obvious 3NF design (e.g., a deliberate denormalized counter) gets a one-line comment in the migration explaining why, and an entry in `sns-docs/decisions/` if it's significant.

## Cross-system update (BeMusic, 2026-12-29)

A second reference system (Laravel BeMusic, see `sns-docs/research/bemusic/07-database-schema.md` and `08-database-relationships.md`) was researched and compared (`sns-docs/architecture/cross-system-analysis/04-database-comparison.md`). It does **not** change rule 1 above — it reinforces it: BeMusic also has **zero enforced foreign keys** across all 252 migrations (105 app + 147 shared-package), despite being a modern Laravel 12 app where `->foreign()->constrained()` is trivial. Zero FKs is not a framework limitation either reference system ran into — it's a convention both vendors simply skipped. Treat "the reference app is Laravel" as no signal at all that FKs were handled correctly; verify independently every time.

Two additional, genuinely useful patterns from BeMusic:
- **Prefer per-behavior polymorphic pivot tables over a single content hub table** for generic reactions/attachments (likeable/commentable/votable/taggable), each with a composite UNIQUE index (and, unlike BeMusic, a real FK) — it composes better than Sngine's single `posts` hub + satellite-table design and doesn't force unrelated content types to share a table shape.
- **Pick one PK/soft-delete/timestamp convention and apply it in every migration from day one.** BeMusic mixes `increments()`/`id()` across its lifetime and retrofitted soft deletes onto only 2 of ~150+ tables years after creation — the same kind of convention drift to avoid here, just discovered in a different codebase than Sngine's own 190/14 PK-style split.

## References

- `sns-docs/database/schema-inventory.md` — all 204 Sngine tables, categorized, with design notes.
- `sns-docs/database/relationships.md` — the FK-less integrity model and the posts/messaging/monetization relationship chains.
- `sns-docs/database/indexing-performance-notes.md` — the specific missing-composite-index findings.
- `engineering/database-analysis.md` — executive summary and the 5 top recommendations.
- `sns-docs/research/bemusic/07-database-schema.md`, `08-database-relationships.md` — BeMusic's schema/relationships, independently audited.
- `sns-docs/architecture/cross-system-analysis/04-database-comparison.md` — the direct Sngine-vs-BeMusic comparison this update summarizes.
