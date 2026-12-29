# Performance analysis: Sngine v5.1 (as studied)

Sourced from `sns-docs/database/indexing-performance-notes.md`, `sns-docs/modules/newsfeed-engine.md`, `engineering/algorithm-patterns.md`, and the media/realtime docs. No load testing was performed — this is a static-analysis review of query/algorithm shape, not measured benchmarks.

## Confirmed bottleneck risks, ranked

1. **News feed query cost grows unbounded with social-graph size.** `newsfeed_sources_clause()` (`includes/traits/posts.php:415-460`) inlines the viewer's complete friends/followings/pages/groups/events id arrays as a literal SQL `IN(...)` on every feed load. There is no cap. A user with a large connection count pays an ever-growing query-text and evaluation cost on every page view, forever — this is the single highest-priority item for a rewrite to not repeat.
2. **`posts_cache` ("seen posts" table) grows without bound per active user.** No TTL; only cleared on an empty-feed-result trigger. Left alone, this becomes one of the largest tables in the system at scale.
3. **Missing composite indexes on hot tables.** `notifications` has no `(to_user_id, seen)` composite; `conversations_messages` has no `(conversation_id, <ordering column>)` composite; `friends` lacks the `(user_x_id, status, id)` pattern its sibling `dating_matches` already uses correctly. These are exactly the indexes that matter most as the tables grow — unread-count queries and message-pagination queries will degrade first.
4. **Poll post-type reads bypass the N+1-avoidance prefetch registry** (`post_details_queries()` / `prefetch_posts()`), always issuing 2-3 fresh queries per poll post instead of joining through the declarative registry the other ~19 post types use. A feed with many poll posts pays this cost per-post.
5. **Monetization dashboard runs on hardcoded sample data when the module is absent**, which is not a runtime performance issue but means the admin-facing performance/revenue view cannot be trusted as a signal at all in that state.

## Caching

- Redis (via `predis/predis`) is used for relation caches (`relations_cache_get`) and widget pools (`widget_pool_ids`, `widget_cache`) — a real caching layer exists, it's just not applied to the feed query itself.
- `posts_cache` is the closest thing to feed caching, but it tracks *seen* posts for de-duplication, not a materialized feed — it doesn't reduce the cost of problem #1 above.

## Pagination

Three different pagination mechanisms are used across the codebase (confirmed by the social-graph/feed research pass): cursor/keyset pagination in some places, last-id polling in others, plain offset pagination elsewhere. This inconsistency means some endpoints will degrade gracefully with deep pagination (keyset) and others will get measurably slower per page (offset) — worth auditing per-endpoint if reusing any of this logic.

## Media/storage

- Storage backend selection is a single active provider at a time with **no fallback or replication** — an outage at the configured provider is a full media-serving outage, not a degraded one.
- ffmpeg transcoding runs synchronously via `shell_exec` inside the request-ish path for some operations (exact sync/async boundary not fully traced) — a Laravel rewrite should push all transcoding onto queued jobs unconditionally.

## Realtime

- The WebSocket layer (PHP Workerman or Node, admin's choice) is a single shell-spawned daemon process, not container-orchestrated or horizontally scaled in the shipped Docker reference stack. This is a single point of failure and a ceiling on concurrent realtime connections.
- The in-app notification unread badge is poll-based (DB column reset on page view), not actually pushed over the socket — so "realtime" notifications have a UI-refresh-interval floor on perceived latency, not true push latency.

## What to measure before committing to a Laravel architecture

Since this was a static-analysis pass, the following should be load-tested (not assumed) before finalizing the rewrite's feed/cache design:
- Actual feed-query latency at p50/p95/p99 for users with small (<100), medium (~1,000) and large (>10,000) connection counts, to quantify how bad finding #1 really is in practice at this platform's expected scale.
- `notifications` and `conversations_messages` table size and query latency under the current (sub-optimal) index set, to validate finding #3's priority.
- Concurrent WebSocket connection ceiling of the current Workerman/Node daemon, to size the Reverb replacement's deployment.

## Recommended Laravel-side performance defaults (not optional, given the above)

- Hybrid fan-out-on-write (`feed_items` table + queued fan-out job on publish) for any account above a configurable connection-count threshold, fan-out-on-read below it — directly fixes bottleneck #1.
- Real composite indexes from the first migration, matched to actual query predicates (not added reactively) — fixes #3 before it exists.
- All media transcoding on Laravel queues (`ShouldQueue`), never inline — fixes the sync-ffmpeg risk.
- Laravel Reverb (horizontally scalable via Redis broadcasting) instead of a single shell-spawned socket daemon — fixes the realtime single-point-of-failure.
- Cache-tagged, explicitly-invalidated feed/profile reads (Laravel cache tags), not an unbounded "seen posts" table — fixes #2.
