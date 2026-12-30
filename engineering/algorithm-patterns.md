# Algorithm Patterns — Social Graph & Newsfeed (reverse-engineered from Sngine v5.1)

Companion to `sns-docs/modules/social-graph.md` and `sns-docs/modules/newsfeed-engine.md`. This document formalizes complexity, failure modes at scale, and the recommended independent Laravel design. All `file:line` references point into `sngine/sngine` as shipped; nothing here is copied vendor code, only behavior restated as pseudocode/complexity analysis.

---

## 1. Newsfeed query — complexity and assumptions

### 1a. Model
`get_posts('newsfeed')` builds one SQL statement whose `WHERE` clause is the disjunction described in `newsfeed-engine.md` §2b, then applies a keyset-paginated `ORDER BY posts.time DESC, posts.post_id DESC LIMIT n` (`includes/traits/posts.php:363`).

### 1b. Cost per request
Let `F` = viewer's friend count, `W` = following count, `P` = liked-pages count, `G` = joined-groups count, `E` = joined-events count, `N` = total rows in `posts` that satisfy *any* clause member before the `LIMIT`.

- **Building the clause**: O(F + W + P + G + E) in PHP to fetch/decode the id lists (friends/followings are Redis-cached O(1) round trips when warm; pages/groups/events are *not* cached and cost a DB query each, every request — `get_pages_ids()`/`get_groups_ids()`/`get_events_ids()` have no `relations_cache_get()` wrapper, unlike friends/followings/blocks). The id lists are then inlined as literal `IN (...)` lists of up to thousands of integers — this bloats the SQL text itself (network + parse cost) once a viewer has a few thousand connections.
- **Executing the clause**: the planner must evaluate a large `OR` of conditions, several of which are `column IN (<huge literal list>)`. MySQL can use an index per OR-branch and union the results (`index_merge`), but a sufficiently large `IN` list (Sngine does not cap the id lists before inlining them) degrades index-merge efficiency and can push the optimizer toward a full scan of `posts` ordered by the `(time, post_id)` index with a filter — i.e. **the worst case is effectively O(N) row inspection even though only `LIMIT n` rows are returned**, because MySQL must walk the global time-ordered index checking each row against the OR clause until `n` matches are found. If the viewer's network authored nothing recently (common for a newly-active but sparsely-connected user), MySQL may scan deep into the time-ordered index before finding `n` qualifying rows.
- **Per-row re-validation**: `get_post()` is still called once per candidate id (`includes/traits/posts.php:372-381`) even though the WHERE clause already filtered — each call does several more point-lookups (post-type detail tables, author ban/spam status, monetization checks) that are batched via `prefetch_posts()` but still scale O(n) in the page size, not O(F+W+...).

### 1c. What breaks at scale
- **10,000 friends**: `get_friends_followings_ids()`/`followings_ids()` return arrays of ~10,000 ints every request (cached in Redis as a JSON-serialized hash field, `relations_cache_get`, `includes/functions-cache.php:571-608` — deserializing a 10k-int JSON array on every request is nontrivial CPU, and the value is re-embedded as SQL literal text up to ~60-80KB for that one `IN()` list alone, repeated across ~6 different clause branches in `newsfeed_sources_clause()`). This is the single biggest scale risk identified: **query text size and `IN()`-list evaluation cost grow linearly with graph size, unbounded**, at `includes/traits/posts.php:415-460` (the clause is rebuilt, unbounded, on every feed load).
- **A "popular" account with 500,000 followers**: zero extra cost at post-creation time (no fan-out-on-write), but every one of those 500,000 followers now has that author's id baked into their own `followings_ids()` `IN()` list on every future feed load — cost is borne entirely by readers, forever, with no amortization. This is the classic fan-out-on-read ceiling: write-light, read-heavy-and-getting-heavier as the graph grows, with no mitigation in place beyond the id-list Redis cache (which saves the *lookup* of the ids, not the *cost of using* a huge id list in a query).
- **`posts_cache` "seen posts" table** (`newsfeed-engine.md` §4b): grows unboundedly per active user (one row per post ever shown in a feed/discover view until a "no more posts" event clears it). Every feed/discover query carries `AND post_id NOT IN (SELECT post_id FROM posts_cache WHERE user_id = ?)` (`includes/traits/posts.php:342-344`) — a correlated subquery whose cost grows with how long it's been since the user's cache was last cleared. A long-lived daily active user who rarely exhausts their feed (large/active network) will accumulate a large `posts_cache` row set with no natural eviction other than the "feed came back empty" trigger, which may rarely fire for such a user. **This is the second-biggest scale risk**: an effectively-unbounded per-user table, scanned on every page load, with no TTL-based eviction.
- **Offset pagination in `directory.php`** (`sngine/directory.php:38-44`, `109-116`, `148-155`, `181-188`): classic `COUNT(*)` + `LIMIT offset, n` via a generic `Pager` class — deep pages on a large `users`/`posts`/`pages` table degrade linearly with offset (MySQL must still scan and discard `offset` rows). Low risk today only because directory browsing is a secondary feature with few deep-paging users in practice, but it is the one place in the reviewed code that didn't adopt the cursor-pagination pattern used everywhere else (friends lists, feed, mutual friends, new people) — an inconsistency, not a deliberate trade-off.
- **"People You May Know" friend-of-friend sampling** (`includes/class-user.php:1830-1855`): bounded by design (`LIMIT 1500` per side, sampled from only 30 of the viewer's friends) — this *caps* cost deliberately rather than computing true second-degree reach, which is the right trade-off, but it means suggestion quality silently degrades (becomes a smaller, more random sample of the true friend-of-friend graph) for high-degree viewers without any explicit signal that this happened.

### 1d. Failure/degradation scenarios summarized
| Scenario | Symptom | Root cause |
|---|---|---|
| Viewer has very large friends/followings/pages/groups/events lists | Feed load latency grows with graph size per request, not O(page size) | Unbounded `IN()` literal lists rebuilt every request (`newsfeed_sources_clause`) |
| Long-lived user who rarely sees "no more posts" | `posts_cache` grows without bound; feed queries slow down over months | No TTL/eviction on `posts_cache`, only an empty-result trigger |
| Deep pagination in directory pages | Latency grows with page number | `OFFSET`-based `Pager`, not cursor-based, inconsistent with the rest of the codebase |
| Very sparse/new network with low posting frequency | Feed query may scan far back in time before satisfying `LIMIT` | No secondary index strategy for "give up and fall back to discover" — the `newsfeed_merge_enabled` 3-way merge is the only mitigation, and it's opt-in config, not automatic |
| Redis unavailable | Degrades gracefully to direct DB queries for ids (`relations_cache_get` fallback) | Correct fail-open design — not a risk, noted for completeness |

---

## 2. Social graph operations — complexity

- `friends_ids()`/`followings_ids()`/`blocks_ids()`: O(1) Redis hash-field read when warm (amortized), O(degree) DB query + cache populate when cold. Fine at any realistic scale per user; the risk is entirely in *how the resulting list is used downstream* (§1), not in fetching it.
- `get_mutual_friends_count()` (`includes/class-user.php:1688-1721`): O(|viewer friends|) to fetch (cached) + O(|target friends|) to fetch (**not cached — fresh query every call**, `get_friends_ids()`) + O(min(|A|,|B|)) PHP-side `array_intersect`. Called per-row on friend-request lists, directory listings, and search results (`includes/class-user.php:1625-1627`, `directory.php:58-63`, etc.) — batched via `preload_people_cards()` where the call site remembered to, but any call site that calls `get_mutual_friends_preview()` directly without pre-loading degrades to one extra DB query per row (N+1 risk if a future feature iterates a list calling it ad hoc).
- "People You May Know": O(30 sampled friends × up to 3000 friend-of-friend rows) bounded work, independent of true graph size — a deliberately capped approximation (good pattern, worth keeping the *shape* of in a rewrite, just make the cap configurable/observable).

---

## 3. Recommended Laravel architecture

### 3a. Social graph
Keep the same three core relations (bidirectional `friendships` via one row + status enum, one-directional `follows`, one-directional-but-symmetric-read `blocks`), but:
- Model `FriendshipStatus` as a proper enum (`pending`, `accepted`, `declined`) and decide explicitly whether `declined` expires (e.g. a scheduled job purges declines older than 30 days so re-requesting becomes possible — closes Finding F1 from `social-graph.md`).
- Make "friends-only" and "followed-only" **distinct** audience types on a post (`PostVisibility::Public | Followers | Friends | Private`) rather than one `friends` label whose meaning depends on a global feature flag.
- Raise domain exceptions (`MaxFriendsReachedException`, `AlreadyBlockedException`, ...) from the service layer; let a `FormRequest`/`ExceptionHandler` map them to HTTP responses — never terminate the response from inside a domain/service method (closes F3).
- Cache id-lists the same way (Redis, per-user, versioned invalidation) but make the *invalidation* event-driven via Laravel events (`FriendshipAccepted`, `UserFollowed`, ...) + queued listeners, so cache busting isn't hand-wired into every call site the way `connect()`'s `finally` block is today.

### 3b. Newsfeed: hybrid fan-out, not pure fan-out-on-read
The Sngine model is defensible at small-to-mid scale (write-cheap, and Redis-cached id lists keep the common case fast) but, per §1, **degrades as a user's graph grows**, because audience resolution happens inline in the read query every time. Recommended hybrid for the Laravel rewrite:

1. **Fan-out-on-write for "normal" accounts** (below a follower/friend threshold, e.g. 5,000): on post creation, queue a job that inserts one row per eligible follower/friend into a `feed_items(user_id, post_id, ranked_at)` table (or a Redis sorted set keyed by viewer, score = timestamp, for even faster reads). Reading the feed becomes `SELECT ... FROM feed_items WHERE user_id = ? ORDER BY ranked_at DESC` — O(page size) regardless of the viewer's graph size, because the fan-out cost was paid once at write time and spread across a queue instead of concentrated in one read request.
2. **Fan-out-on-read ("celebrity" exception) for accounts above the threshold**: for very-high-follower authors, skip the fan-out write (don't explode one post into hundreds of thousands of `feed_items` rows) and instead merge their recent posts into each viewer's feed at read time, exactly like Sngine does today — this is the same justification Twitter/X and Facebook historically gave for their hybrid models. Merge-on-read for this bounded set of accounts is cheap precisely because there are few celebrity accounts to check against per request, even though each one individually has a huge audience.
3. **Keep cursor (keyset) pagination** — it's already the right pattern (`cursor_encode/decode/where`) and should carry over essentially unchanged, just sign/HMAC the cursor token instead of shipping it as inspectable plaintext.
4. **Replace the unbounded `posts_cache` "seen posts" table** with either (a) a per-user Redis set with a TTL (e.g. 7 days) instead of an unbounded MySQL table with no eviction, or (b) drop the "never show twice" guarantee in favor of a simple "don't repeat within the last N cursor pages" window, which needs no persistent dedup table at all once feed reads come from a pre-sorted `feed_items`/sorted-set source (duplicates mostly stop being possible once the feed is write-time materialized rather than re-derived from a live, mutating WHERE clause each time).
5. **Ranking**: keep pure recency as the v1 default (matches current product behavior, zero migration risk), but design `feed_items` with a `score` column from day one (not just `created_at`) so a future relevance model (recency decay + affinity weight + engagement signal) can be swapped in by changing how `score` is computed at fan-out time, without a schema migration.

### 3c. Suggestions ("People You May Know")
Move off request-time computation entirely: a scheduled job (nightly, incremental) computes a bounded friend-of-friend candidate set per user (same capped-sampling shape Sngine uses is a fine starting point — it's a legitimate, cheap approximation) and writes it to a `connection_suggestions` table with a score and a "last shown"/"dismissed" marker, so (a) the suggestion list doesn't need to be rebuilt on every page view, and (b) per-suggestion dismissal becomes possible (closing Finding F5), unlike Sngine's all-or-nothing `user_suggestions_hidden` opt-out.

### 3d. Testing/acceptance gates before building any of this
- Load-test the feed read path with synthetic accounts at 100 / 1,000 / 10,000 / 100,000 connections *before* committing to fan-out-on-read for v1, to get real numbers instead of assumptions.
- Define an explicit SLO (e.g. "feed page load, p95, under 300ms up to 10,000 connections") that determines when an account crosses into the "celebrity" fan-out-on-read exception path.
- Any privacy-gate logic (friends/followers/blocks) must have unit tests enumerating the full state matrix (blocked×friend, declined×re-request, friends-disabled fallback semantics) given how many edge cases were found just by reading the code (§F1-F5 in `social-graph.md`).
