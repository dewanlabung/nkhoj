---
name: sns-feed-engine
description: Use when designing, building, or debugging the news feed (ranking, pagination, fan-out strategy, caching) for the independent SNS platform — grounded in a verified trace of Sngine v5.1's fan-out-on-read feed algorithm and its specific scaling failure mode.
---

# SNS feed engine

## Purpose

Build a news feed that scales with connection-graph size, unlike the verified bottleneck found in Sngine v5.1, where feed query cost grows unboundedly with the viewer's friend/follow/page/group/event count.

## When to activate

- Designing the feed query/data model for any new SNS platform work.
- Reviewing a PR that touches feed generation, ranking, or pagination.
- Investigating a feed performance complaint.
- Deciding how aggressively to cache or precompute feed content.

## Architectural principles (verified from Sngine)

1. **Fan-out-on-read has a hard ceiling.** Sngine's `get_posts()` (`includes/traits/posts.php:23-406`) rebuilds a literal SQL `IN(...)` clause from the viewer's *entire live* friends/followings/pages/groups/events id lists on every single feed request (`newsfeed_sources_clause()`, same file, lines 415-460). There is no cap — a user with 10,000 connections pays that cost on every page load, forever. This is documented as the single biggest feed-scaling risk found across the whole platform (`engineering/algorithm-patterns.md`). **Do not build a pure fan-out-on-read feed without a connection-count ceiling.**
2. **Hybrid fan-out is the recommended design.** Fan-out-on-write (a `feed_items` table populated by a queued job when a post is published, for accounts/connections below some threshold) combined with fan-out-on-read for low-activity or very-high-fan-in accounts (e.g. a celebrity page with millions of followers, where writing to every follower's feed on every post is itself a scaling problem in the other direction). Choose the threshold deliberately, don't default to either extreme.
3. **Ranking: start chronological, add relevance deliberately.** Sngine's ranking is pure `ORDER BY time DESC` (plus a separate, non-blended "popular" mode and a naive `array_merge()` of differently-ordered queries for an optional "merge" mode — not real interleaving). Per the mission's "no ML without a justified requirement" rule: ship chronological first; only add weighted/relevance ranking when there's a concrete product reason, and keep the ranking function pure and testable (input: candidate posts + signals, output: ordered list) rather than baked into the SQL query.
4. **Unbounded caches are still a scaling risk even when they help.** Sngine's `posts_cache` ("seen posts," used for feed de-duplication) grows without bound per active user, with no TTL — only cleared on an empty-feed-result trigger. Any "seen"/dedup cache needs an explicit eviction policy from day one.

## Implementation guidelines

- Model: `feed_items` table (user_id, post_id, created_at, source) populated by a job on publish, for fan-out-on-write accounts; a query-time union with direct friend/follow/page/group/event lookups for fan-out-on-read accounts and for backfilling a new user's empty feed.
- Pagination: cursor/keyset (signed cursor encoding the last seen `(created_at, post_id)` pair), never offset — Sngine mixes three different pagination mechanisms across its codebase (cursor, last-id-polling, offset) inconsistently; this platform should pick one and apply it everywhere.
- Privacy filtering (blocks, hidden posts, audience) must be applied at read time regardless of fan-out strategy — never assume a fanned-out feed row is still visible without re-checking current block/privacy state, since relationships change after a post is written.
- Cache the feed page (not just dedup state) with an explicit TTL or tag-based invalidation (Laravel cache tags), invalidated on new-post-from-a-followed-entity, not left to grow unbounded like Sngine's `posts_cache`.

## Database considerations

See `database-architecture` skill for general schema rules. Feed-specific: index `feed_items` on `(user_id, created_at)` at minimum; if using fan-out-on-read for any segment, ensure the friends/followings/pages/groups/events lookup tables have the composite indexes Sngine itself is missing on `friends` (`sns-docs/database/indexing-performance-notes.md`).

## Security requirements

- A feed query must never leak a post from a blocked user or a privacy-restricted audience, even transiently during fan-out-on-write (e.g., a post fanned out before a block takes effect must be filtered at read time, not just at write time).

## Common failure patterns to avoid

- Shipping fan-out-on-read with no connection-count ceiling (Sngine's actual, documented mistake).
- An unbounded per-user cache table with no TTL or eviction policy (Sngine's `posts_cache`).
- Blending multiple differently-ranked result sets with `array_merge()` instead of a real weighted interleave (Sngine's "merge" mode).
- Offset pagination on a frequently-mutating, high-volume table (slow and prone to skipped/duplicated rows as new posts arrive between page loads).

## Debugging procedures

- Feed slow for one user? Check their connection count first — this is the documented primary cost driver in the reference platform.
- Feed showing content it shouldn't? Check privacy/block filtering is applied at read time, not assumed from fan-out time.
- Feed missing content? Check whether the user falls on the fan-out-on-write or fan-out-on-read side of the threshold, and whether the job that should have fanned-out a recent post actually ran.

## Testing requirements

- Load test feed latency at multiple connection-count tiers (small/medium/large) before shipping — this was explicitly flagged as unmeasured (static analysis only) in `engineering/performance-analysis.md` and must be measured for this platform's actual implementation.
- Unit test the ranking function in isolation from the query layer.
- Test privacy/block filtering with a post fanned out before a block is created.

## Documentation requirements

- Document the chosen fan-out threshold and why, in `sns-docs/decisions/`.
- Keep `engineering/algorithm-patterns.md`'s feed section updated once this platform's actual implementation diverges from (or confirms) the hybrid recommendation.

## Cross-system update (BeMusic, 2026-12-29)

Laravel BeMusic (`sns-docs/research/bemusic/`) has no social feed to compare against — it confirms, by absence, that neither reference system gives this platform a safe feed algorithm to copy (see `sns-docs/architecture/cross-system-analysis/05-business-logic-comparison.md`). Two findings are still directly useful for the ranking/distribution layer:

5. **Wilson-score-interval ranking is a correct, reusable "best"-sort algorithm** (found in BeMusic's generic Votes module, `sns-docs/research/bemusic/12b-search-notifications-comments-votes.md`) — a statistically sound alternative to raw upvote-count or chronological-only sort for any "best"/"top" feed or comment-ranking mode this platform adds, worth implementing deliberately rather than inventing a weighting formula from scratch.
6. **A denormalized engagement counter updated outside a transaction is the same risk class as money**, just lower stakes. BeMusic's play-count/vote-count increments aren't wrapped in a DB transaction with the event row that caused them — the same failure mode flagged for Sngine's wallet balances in `database-architecture`. Any feed-relevant counter (like-count, share-count, view-count used for ranking) needs the same transactional discipline, or it will silently drift from the underlying event log it's supposed to summarize.
7. **BeMusic's `Channel`/`channelables` polymorphic curated-collection pattern** is a reasonable reference for "featured/curated content" surfaces (a Discover tab, editorial collections) distinct from the core personalized feed — don't conflate the two; a curated-collection table doesn't need the same fan-out-cost analysis as a personalized feed because its membership is admin/algorithm-curated, not per-viewer.

## References

- `sns-docs/modules/newsfeed-engine.md` — full traced algorithm with file:line citations.
- `sns-docs/modules/social-graph.md` — friends/follow/block semantics the feed must respect.
- `engineering/algorithm-patterns.md` — formalized complexity/failure-scenario analysis.
- `engineering/performance-analysis.md` — the load-testing gaps to close before launch.
- `sns-docs/research/bemusic/12b-search-notifications-comments-votes.md` — the Wilson-score ranking and vote-counter findings.
- `sns-docs/architecture/cross-system-analysis/05-business-logic-comparison.md`, `08-performance-comparison.md` — the direct comparison this update summarizes.
