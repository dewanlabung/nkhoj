---
name: performance-optimization
description: Use when investigating or preventing performance/scale problems on the independent SNS platform — grounded in verified, ranked bottleneck findings from Sngine v5.1 (feed query cost, missing composite indexes, unbounded caches, single-daemon realtime).
---

# Performance optimization

## Purpose

Prevent and fix the specific classes of performance bottleneck verified in Sngine v5.1 (`engineering/performance-analysis.md`), rather than optimizing generically.

## When to activate

- Any feed, messaging, or notification feature design (these are the three areas with confirmed scaling risk in the reference platform).
- Index/migration review.
- Investigating a reported slowdown.
- Capacity/load-testing planning before a launch.

## Architectural principles (verified from Sngine, ranked by severity)

1. **Query cost that scales with a user's own data size is the most dangerous kind.** Sngine's feed query rebuilds a literal SQL `IN(...)` clause from the viewer's *entire* connection graph on every request, with no cap — cost grows unboundedly as users accumulate friends/follows/pages/groups/events. This is the top-ranked risk in the whole platform. The general lesson: any query whose cost scales with a *single user's* data size (not the system's total data size) needs either a cap, a precomputed/cached intermediate, or a fundamentally different access pattern (see `sns-feed-engine` skill for the specific fix).
2. **Composite indexes must match actual query predicates, not just "an index exists."** Sngine has both good examples (`dating_swipes`/`dating_matches`) and bad ones (`notifications`, `conversations_messages`, `friends` all missing the composite their query patterns need) in the *same* schema — proving indexing quality was inconsistent, not a blanket oversight. Review every new table's indexes against its actual query shape before shipping, every time, not just for "important" tables.
3. **Unbounded caches are a slow-motion version of problem #1.** Sngine's `posts_cache` grows without bound per active user, with no TTL. Any cache/dedup table needs an explicit eviction policy decided at design time.
4. **A single-instance daemon is a scaling ceiling and a single point of failure.** Sngine's realtime layer (PHP Workerman or Node, admin's choice) is a shell-spawned process, not container-orchestrated, with no documented horizontal story. Use infrastructure that's designed to scale horizontally (Laravel Reverb + Redis broadcasting) rather than a single long-running process.
5. **A dashboard/metric must never silently become fake data.** Sngine's admin dashboard shows hardcoded sample numbers when the monetization module is absent, indistinguishable from real data at a glance — not a performance bug, but a related "silent degradation" failure mode: any optimization (cache, fallback, degraded mode) must be visibly distinguishable from the real-data path, never silently substituted.

## Implementation guidelines

- Before building a feature whose cost might scale with a user's own data (feed, "mutual friends," large group member lists), explicitly ask: "what happens at 10,000x this user's current connection count?" and design for that answer, not just today's typical case.
- Add composite indexes for the query's actual `WHERE`/`ORDER BY` shape at migration time, informed by the index review checklist in `database-architecture`.
- Any cache/dedup table gets a TTL or a scheduled eviction job from its first migration.
- Measure before optimizing: `engineering/performance-analysis.md` is explicitly a static-analysis review, not a load test — this platform's actual implementation should be load-tested at the specific tiers listed there before launch, not assumed to behave like the static analysis predicts.

## Database considerations

See `database-architecture` and `sns-feed-engine` skills for the specific schema/index guidance this performance work depends on.

## Security requirements

Not primarily a security skill, but note: a performance fix (e.g., a cache) must never accidentally serve stale privacy-sensitive data past a block/privacy-state change — cross-reference `social-graph` skill's read-time filtering principle.

## Common failure patterns to avoid

- Adding an index reactively after a slowdown is reported, instead of reviewing the query shape at migration time.
- A "temporary" unbounded cache table that becomes permanent because no eviction job was ever written.
- Assuming a single realtime/queue worker process will scale "later" without a concrete horizontal-scaling plan already chosen.
- A fallback/sample/degraded data path that looks identical to the real one in the UI.

## Debugging procedures

- Slow endpoint → `EXPLAIN` the actual query first; confirm whether it's cost-scales-with-user-data (principle 1) before assuming it's a generic "add an index" fix.
- Intermittent slowdown under load → check for an unbounded table (principle 3) growing past what its (possibly absent) index can handle gracefully.
- Realtime feature degrading under concurrent load → check the single-process ceiling (principle 4) before assuming it's an application-level bug.

## Testing requirements

- Load test any feature flagged as scale-risk in `engineering/performance-analysis.md`'s "what to measure" section, at the specific connection-count/table-size tiers listed there.
- A regression test (query count assertion, e.g. Laravel's `assertQueryCountLessThan` equivalent) for any feature where an N+1 query pattern was identified as a risk (cross-reference the poll-post-type N+1 finding in `engineering/performance-analysis.md`).

## Cross-system update (BeMusic, 2026-12-29)

Laravel BeMusic's performance audit (`sns-docs/research/bemusic/14-performance-analysis.md`) found generally better indexing/eager-loading discipline than Sngine, but surfaced a different bottleneck class worth adding to the ranked list:

6. **Synchronous third-party API calls inside the request cycle are the same risk as an unbounded-cost query, just triggered by network latency instead of data size.** BeMusic's `AlbumLoader::load()` calls out to Spotify/Deezer synchronously when cached data is stale, blocking the page load on third-party response time. Any feature that calls an external service to enrich a response must do so via a queued job + cache-then-serve pattern, never inline in the request that a user is waiting on.
7. **A package's own "queue this expensive thing" setting can default to off.** Laravel Scout's `queue` config defaults to `false`; BeMusic doesn't override it in its own `scout.php`, so search reindexing may run synchronously in-request unless explicitly configured otherwise at deploy time. Don't assume a dependency's queueing behavior without checking its actual resolved config — verify it, and set it explicitly rather than relying on a package default that could silently change.
8. **A cache store that doesn't share state across app servers is a scaling trap, not just a missed optimization.** BeMusic's `CACHE_STORE` defaults to `file` even though Redis (`predis/predis`) is already a dependency — an easy config fix, but one that must actually be made at deploy time, not assumed. Pin the production cache driver explicitly in this platform's deployment config; don't inherit a local-dev-friendly default into production.
9. **A dev-time lazy-loading trip-wire is cheap insurance.** BeMusic enables `Model::preventLazyLoading()` outside production — a mechanical, low-cost way to catch N+1 regressions before they reach production. Adopt this from the first module, not after the first incident.

## References

- `engineering/performance-analysis.md` — the full ranked bottleneck list and the specific load-tests to run before launch.
- `engineering/algorithm-patterns.md` — the formalized feed/social-graph complexity analysis.
- `sns-docs/database/indexing-performance-notes.md` — per-table indexing findings.
- `sns-docs/research/bemusic/14-performance-analysis.md` — BeMusic's independently audited performance findings.
- `sns-docs/architecture/cross-system-analysis/08-performance-comparison.md` — the direct comparison this update summarizes.
