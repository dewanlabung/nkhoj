---
name: database-migration-management
description: Use when writing, reviewing, or rolling back a Laravel migration for the independent SNS platform — grounded in a verified finding that BOTH reference systems (Sngine's 204-table schema and Laravel BeMusic's 252 migrations) have zero enforced foreign keys, plus BeMusic's specific migration-discipline gaps (PK/soft-delete convention drift, missing down() methods, stale tooling config).
---

# Database migration management

## Purpose

Enforce migration-level discipline (real constraints, reversibility, consistent conventions) as its own review concern, distinct from schema *design* (see `database-architecture` skill) — because both reference systems researched for this platform got migration discipline wrong in ways that schema-design review alone wouldn't have caught.

## When to activate

- Writing any new migration.
- Reviewing a PR that adds, modifies, or reverses a migration.
- Planning a migration for a live/production table (vs. a fresh table).
- Auditing the migration history for convention drift (PK style, soft deletes, timestamps).
- Periodically, to check CI's migration-rollback check and static-analysis tooling haven't fallen out of sync with the actual stack.

## Architectural principles (verified across both reference systems)

1. **Real foreign-key constraints, every time, no exceptions.** Sngine: 204 tables, zero FK/CONSTRAINT clauses. Laravel BeMusic: 252 migrations (105 app + 147 shared-package), also zero — the one `foreignId()` call found doesn't chain `->constrained()`, so it's a typed+indexed column, not an enforced FK. **This is not a framework limitation either vendor ran into** — Laravel makes `->foreign()->constrained()->cascadeOnDelete()` (or an explicit `onDelete` policy) trivial. Every migration that creates a column referencing another table's primary key uses a real FK with an explicit `onDelete`/`onUpdate` policy, decided deliberately (cascade, restrict, set null, no action) — never left to PHP-level enforcement alone.
2. **Every migration needs a correct, tested `down()` — not just the forward path.** BeMusic has 11 of 105 app migrations missing `down()`, skewed toward genuinely-hard-to-reverse data migrations rather than careless omission — a reasonable bar to match, not a reason to skip writing `down()` as the default. When a migration truly can't be cleanly reversed (a data-transforming migration, an irreversible column drop that already ran in production), say so explicitly in the migration's `down()` body (e.g., throw with a clear message) rather than silently leaving it empty.
3. **Pick one PK/soft-delete/timestamp convention and apply it from the first migration — don't let it drift across the product's lifetime.** BeMusic mixes `increments()` (legacy `int`) and `id()` (`bigint`) across different eras of migrations, and retrofitted soft deletes onto only 2 of ~150+ tables years after those tables were created. Decide upfront: `id()`/`bigint` auto-increment as the default PK (UUID only where a publicly-exposed, non-enumerable identifier is a genuine requirement), soft deletes on anything user-facing that needs an undo window (decided per-table at creation time, not retrofitted), and `created_at`/`updated_at` on everything except genuinely append-only tables (which should explicitly suppress `updated_at` via `const UPDATED_AT = null`, a detail BeMusic itself gets right for `likes`/`track_plays`).
4. **Generic polymorphic behavior tables need both a composite unique index AND a real FK on each side.** BeMusic's likeable/commentable/repostable/taggable pivot tables correctly enforce a composite UNIQUE index for idempotency but — consistent with finding 1 — have no FK. A pivot table referencing a concrete table (not a true polymorphic target) gets a real FK; a genuinely polymorphic pivot (multiple possible target tables) still gets the unique index and, where the application layer can enumerate the valid target tables, consider a DB-level check constraint or a narrowly-scoped application-level guard — don't treat "it's polymorphic" as a reason to skip all integrity enforcement.
5. **Static-analysis/lint tooling configuration must track the stack it's meant to check.** BeMusic's `rector.php` targets PHP 8.0/Laravel 9.0 rule sets while the app runs PHP 8.2+/Laravel 12 — a two-to-three-version drift. Treat migration/schema tooling (and its config) the same way: review it against the current `composer.json` constraints on a recurring cadence, not just when it was first set up.

## Implementation guidelines

- Every `Schema::create`/`Schema::table` call that adds a column ending in `_id` (or referencing another table conceptually) gets a real FK in the same migration, not a follow-up "add constraints" migration that may never land.
- Write `down()` first, or immediately after `up()`, in the same sitting — never as an afterthought once the PR is otherwise done.
- Before merging a migration for a frequently-queried table, write out the actual queries it will serve and index for those predicates (see `database-architecture` skill) — this skill is about constraint/convention discipline, that one is about index-to-query-shape matching; review both.
- For a migration against a live/production table: plan the maintenance-window policy (even if brief) for any non-purely-additive change, per `deployment-devops` skill, and verify a backup exists and is restorable before running it.

## Database considerations

See `database-architecture` skill for schema-design principles (polymorphic modeling, money columns, indexing). This skill is specifically about migration-file discipline: FK presence, `down()` correctness, and convention consistency across the migration history.

## Security requirements

- A migration that adds a column holding secrets/API keys/tokens must use an encrypted cast at the model layer (not enforceable in the migration itself, but the migration's PR review should check the corresponding model change exists).
- Never a migration that silently drops or truncates production data without an explicit backup-verification step noted in the PR.

## Common failure patterns to avoid

- Shipping a migration with a foreign-key-shaped column (`user_id`, `post_id`, etc.) and no `->constrained()` call — the single most common mistake found across *both* reference systems researched for this platform.
- An empty or missing `down()` "because we'll never roll this back" — until a deploy needs to.
- Introducing a new PK/timestamp/soft-delete convention mid-project without migrating existing tables to match, leaving two conventions to reason about indefinitely.
- A polymorphic pivot table with no unique constraint, allowing duplicate "likes"/"votes"/"tags" rows for the same pair.

## Debugging procedures

- Orphaned-row bug (a child row pointing at a deleted parent) → check whether the relationship has a real FK with an `onDelete` policy, or is PHP-enforced only (the default state in both reference systems unless this skill's principle 1 was followed).
- "Can't roll back this deploy" → check whether the migration being rolled back has a correct, tested `down()`; if not, that's the root cause, not a tooling issue.
- Duplicate-row bug on a pivot table (double-like, double-vote) → check for a missing composite unique index first.

## Testing requirements

- Every migration gets a rollback tested in CI (`migrate:rollback` or equivalent), not just a forward-migrate check — this is the single cheapest test in the whole platform relative to the bugs it catches.
- A dedicated test (or a one-time audit script) asserting every `*_id` column in the schema has a corresponding FK constraint, run periodically as a regression guard against this exact mistake recurring.
- A concurrency test for any migration introducing a uniqueness constraint on a table with existing write traffic patterns that could race against it.

## Documentation requirements

- A migration that deliberately deviates from the conventions above (e.g., a UUID PK for a specific public-facing reason) gets a one-line comment in the migration file plus an ADR entry in `sns-docs/decisions/` if the deviation sets a pattern other tables will follow.

## References

- `database-architecture` skill — schema-design principles this skill's migration-discipline rules support.
- `sns-docs/research/bemusic/07-database-schema.md`, `08-database-relationships.md` — the BeMusic migration audit (252 migrations, zero FKs, PK/convention drift, `down()` gaps).
- `sns-docs/research/bemusic/19-upgrade-and-maintenance-guide.md` — the tooling-drift finding (Rector targeting a stale PHP/Laravel version).
- `engineering/database-analysis.md` — the equivalent Sngine-side findings (204 tables, zero FKs).
- `sns-docs/architecture/cross-system-analysis/04-database-comparison.md`, `10-anti-patterns.md` — the direct cross-system comparison this skill is grounded in.
