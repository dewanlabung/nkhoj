# Sngine v5.1 — Newsfeed Generation Engine

Scope: `sngine/sngine` only. Verified against source; algorithms described in prose/pseudocode with `file:line` pointers, no large verbatim code blocks.

**Headline finding: this is a fan-out-on-read system.** There is no per-user precomputed feed table and no write-time push of a post into followers' inboxes. Every feed load re-runs a single, large, dynamically-assembled SQL `WHERE` clause against the live `posts` table, built from the viewer's current friends/followings/pages/groups/events id lists. Ranking is chronological (`ORDER BY posts.time DESC, posts.post_id DESC`) for the main feed, with one exception (`popular`, engagement-ordered) and one bolt-on merge feature that concatenates three separately-ordered queries.

Primary files:
- `includes/traits/posts.php` — `get_posts()` (the feed query builder), `newsfeed_sources_clause()`, `prefetch_posts()`, `get_post()` / `_check_post()` (privacy + hydration), `get_boosted_posts()`.
- `index.php` — the newsfeed controller (home page `/`).
- `includes/functions.php` — `cursor_encode/decode/where`, `sample_ids()` (random sampling used for boosted posts/suggestions).
- `includes/functions-cache.php` — Redis `widget_pool_ids()` / `cache_remember()` used by sampling, not by the feed query itself.

---

## 1. Request-to-render sequence (`index.php`)

1. `bootloader.php` runs first (not re-documented here) and produces `$user` (an instance of the big `User` class built from `class-user.php` + all `includes/traits/*.php`), `$system` (config array), `$smarty` (template engine).
2. `index.php:85-95` — logged-in branch: `user_access()` gate, then `switch ($_GET['view'])`.
3. Default view (`''`, i.e. `/`) (`index.php:94-164`):
   - If `$system['packages_enabled']`, fetch `get_boosted_posts()` separately (`index.php:130-132`) — **boosted posts are not spliced into the main feed query; they are a parallel list rendered by the theme wherever it chooses** (typically as a separate carousel/widget).
   - If `$system['newsfeed_merge_enabled']` is on (`index.php:135-154`): run **three independent `get_posts()` calls** — `newsfeed` (friends/follow/pages/groups graph, size `merge_recent_results`), `popular` (site-wide engagement leaderboard, size `merge_popular_results`), `discover` (public posts explicitly *excluding* the viewer's own network, size `merge_discover_results`) — tag the latter two with a `source` field, and `array_merge()` them in that fixed order. This is a **naive concatenation, not an interleaved/shuffled ranking** — whatever the theme does with the `source` tag (e.g. visually label "Popular" cards) is a template-layer concern, not a server-side blend.
   - Otherwise, a single `get_posts()` call (plain chronological newsfeed).
   - If `newsfeed_caching_enabled` and the result came back **empty**, call `clear_posts_cache()` and redirect (`index.php:155-161`) — explained in §5.
4. Other views (`popular`, `discover`, `saved`, `scheduled`, `memories`, `boosted_posts`, `boosted_pages/groups/events`) are thin wrappers that call `get_posts()`/`get_pages()`/etc. with a different `get` mode — same engine, different `WHERE` branch.
5. Template renders `$posts` (array of fully-hydrated post arrays from `get_post()`).

No country/location ranking exists for the main feed beyond an optional **filter** (not a ranking boost): if `newsfeed_location_filter_enabled` and the visitor picked a country, `get_posts()` adds a hard `AND` restricting to posts whose author's `user_country`/page's `page_country` matches (`includes/traits/posts.php:320-322`) — posts outside that country are excluded outright, not merely deprioritized.

## 2. `get_posts($args)` — the query builder (`includes/traits/posts.php:23-406`)

Think of it as: **mode selector → WHERE-clause assembler → common exclusion filters → pagination strategy → batch-hydrate**.

### 2a. Mode (`$args['get']`, default `'newsfeed'`)
Each mode sets its own `$where_query` and (for two of them) its own `$order_query`:

| mode | audience | order |
|---|---|---|
| `newsfeed` | graph-derived (see §3) or, if searching while logged out, public posts only | time DESC |
| `posts_profile` | a target user's wall — branches on viewer=target / friends / strangers, each excluding different things (hidden, anonymous, group/event posts) | time DESC |
| `posts_page` / `posts_group` / `posts_event` | that node's approved posts | time DESC |
| `posts_group_pending(_all)` / `posts_event_pending(_all)` | posts awaiting group/event moderator approval | time DESC |
| `popular` | all public posts within a rolling window (`popular_posts_interval`, e.g. "1 WEEK") | **engagement DESC**: comments, then each reaction type in a fixed priority order, then shares — no recency term, no decay |
| `discover` | public posts explicitly excluding everyone already in the viewer's network (friends, followings, liked pages, joined groups, joined events) | time DESC |
| `following` | viewer's own posts + friends'-privacy posts from the intersected friends∩followings set + followings' public posts + liked-page posts, but **only outside groups/events** | time DESC |
| `saved` | `posts_saved` join | ordered by **save time**, not post time |
| `scheduled` / `memories` / `boosted` | self-explanatory personal views | time DESC |

Every mode funnels through the same tail (`includes/traits/posts.php:304-364`): exclude the viewer's hidden posts (`posts_hidden`), optional post-type filter, exclude banned authors, exclude spam (`posts_visible_sql()`), exclude still-processing posts, optional location filter, optional category filter (video only, currently), optional global post-approval gate, optional "profile update posts" suppression, **the seen-posts cache exclusion** (§5), optional scheduling exclusion — then pagination (§4) — then per-id hydration via `get_post()` (§2c), which re-checks privacy per row even though the WHERE clause already filtered for it (defense in depth, not redundant given how dynamic the privacy rules are).

### 2b. `newsfeed_sources_clause()` — the graph-derived audience (`includes/traits/posts.php:415-460`)

This is the heart of "whose posts show up." For a logged-in viewer, the clause is a single large `OR` across:
1. The viewer's own posts (incl. collaborative posts they're tagged into).
2. Friends-**and**-followings-intersected authors' `privacy = 'friends'` posts (own posts, their wall posts, their collaborative posts) — i.e. the stricter audience (`get_friends_followings_ids()`, which intersects `friends_ids()` and `followings_ids()` when the friends feature is on — see social-graph.md §1).
3. Followings' `privacy = 'public'` posts (own, wall, collaborative) — followings alone, not intersected with friendship.
4. Liked pages' posts (any privacy — pages don't have a privacy concept).
5. Joined (approved-membership) groups' approved posts, **excluding the viewer's own** (already covered by #1) — same for events.

For a logged-out viewer, it collapses to "all public posts not inside an unapproved group/event."

This clause is rebuilt by calling four graph-id getters (`get_friends_followings_ids()`, `followings_ids()`, `get_pages_ids()`, `get_groups_ids(true)`, `get_events_ids()`) **every single request** — each is Redis-cached (friends/followings; see social-graph.md §10) or plain-queried (pages/groups/events have no Redis cache layer here), then inlined into the SQL as a literal `IN (1,2,3,...)` list via `spread_ids()`. There is no JOIN against a precomputed membership table — the id lists are computed first, in PHP, then baked into the SQL text.

### 2c. Hydration: `get_post()` / `_check_post()` (`includes/traits/posts.php:870-2440`)

For every post id survived by the WHERE clause, `get_post()`:
1. Loads the base row (from the prefetch batch if available — see §4b — else a fresh query via `post_row_query()`).
2. Re-validates: page-deleted, blocked-either-direction, author-banned, spam-hidden, processing, pending-approval (bypassed for admins/mods/the author).
3. Computes a large set of per-viewer flags (`is_page_admin`, `i_follow_author`, `manage_post`, monetization/subscription gates, etc.).
4. Loads post-type-specific detail rows (link/media/live/photos/article/product/funding/offer/...), each of which can return `false` (post effectively "soft-deleted" if its detail row vanished) — multiple early `return false`s make `get_post()` behave like a filter stage, not just a hydrator.
5. **Final gate**: `$pass_privacy_check || check_privacy($post['privacy'], $post['author_id'])` (`includes/traits/posts.php:2436`) — the actual privacy enforcement. In `get_posts()`, `$pass_privacy_check` is passed as `true` (`includes/traits/posts.php:373`), meaning the WHERE clause is trusted to have already restricted to the correct audience and this final check is effectively skipped for feed-sourced posts **except** that `pass_privacy_check` gets forced back to `false` for group/event posts when the install uses the `all_posts` newsfeed source mode (so closed/secret group content can't leak through a wide-open feed mode) — `includes/traits/posts.php:2357-2370`.

## 3. Pagination: three distinct mechanisms layered in one function

`get_posts()` supports three different paging strategies depending on how it's called — a real source of complexity to simplify in a rewrite:

1. **"New since" polling** (`$args['last_post_id']` set): a narrow query for posts with a strictly greater `post_id` **and** a time at or after the referenced post's time (guards against the fact that ids and times aren't perfectly correlated when scheduled/backdated posts exist) — used for live "N new posts" banners, not for scrolling.
2. **Cursor (keyset) pagination** (default for `newsfeed`/`discover`/etc., everything except `popular`/`scheduled`): `cursor_decode()`/`cursor_where()`/`cursor_encode()` (`includes/functions.php:1938-1989`) encode `(time, post_id)` as a **plaintext, pipe-joined string** (`"2026-12-28 10:00:00|41231"` — not signed or encrypted) and translate it into a `WHERE (time < X) OR (time = X AND post_id < Y)` tuple comparison, which is index-friendly (no `OFFSET`) and correct even as new posts are inserted between page loads.
3. **Offset fallback** (`$args['offset']` with no cursor, or `get_all` requests like "download my data"): classic `LIMIT offset, count` — only used for the *first* page when no cursor is yet known, or for small/bounded exports.

Because the cursor is unsigned plaintext, a client could craft an arbitrary cursor value; this is low-risk (it only lets someone construct a feed query starting from an arbitrary timestamp/id, which is no more sensitive than scrolling there manually) but is still worth signing/opaquing in a from-scratch implementation to avoid giving any hint about internal id ranges.

## 4. Performance mechanisms already present

### 4a. Per-request prefetching (`prefetch_posts()`, `includes/traits/posts.php:469-652`)
Before hydrating N posts one by one, `get_posts()` batch-loads, for the whole page of results in as few queries as possible: the base rows (including up to one hop through `shared`-post origins), per-viewer saved/reaction state, group/event membership + admin lists, page admin lists, first-comment/first-reply batches (with their own reactions), and review counts. This is the standard N+1-avoidance pattern — `_check_post()` / `get_post()` consult `$this->_posts_prefetch` first and only fall back to an individual query if a post wasn't in the prefetched batch (e.g. `get_post()` called directly for a single post page).

### 4b. The "seen posts" cache — `posts_cache` table (not a performance cache, a dedup/"don't resurface" mechanism)
When `newsfeed_caching_enabled` and the request is a vanilla `newsfeed`/`discover` (not a search, not reels/video filters), every post actually returned gets inserted into `posts_cache (user_id, post_id, cache_date)` (`includes/traits/posts.php:376-378`), and the *next* query for that mode explicitly excludes any `post_id` already in that table for this user (`includes/traits/posts.php:342-344`). This guarantees a scrolling user never sees the same post twice across pages **without needing a stable cursor across unrelated page loads** — but it means `posts_cache` grows without bound per active user and must be cleared somehow: `clear_posts_cache()` (`includes/traits/posts.php:2485-2493`) is that release valve, called automatically by `index.php`/the discover view whenever a query comes back empty (meaning "the user has now seen everything available, show it all again from the top"). This is a clever UX trick but is itself an unbounded table scanned by a `NOT IN (SELECT ...)` subquery on every feed load — a real scale risk (see algorithm-patterns.md).

### 4c. Redis-backed sampling and caching (used by boosted posts, "new people," trending hashtags — not by the core feed query)
- `get_boosted_posts()` (`includes/traits/posts.php:1410-1435`) uses `sample_ids()` (`includes/functions.php:1817-1903`), a **reservoir-style random sampler**: it maintains a shared Redis set of up to 1000 candidate ids per "pool" (`widget_pool_ids()`, `includes/functions-cache.php:497-545`, 300s TTL, invalidated instantly via `widget_pools_forget()` whenever a post/page/group/event gets boosted or unboosted — e.g. `includes/class-user.php:2408`), served from that shared pool first (so concurrent requests don't all hit the DB), falling back to a pivot-window DB scan when the pool is cold. This keeps "show me N boosted posts at random" cheap under load without a full table scan per request.
- Trending hashtags (`get_trending_hashtags()`, `includes/traits/hashtags.php:22-40`) are a site-wide (not per-user) Redis-cached (`widget_cache`, 300s TTL) `COUNT(*) ... GROUP BY ... ORDER BY frequency DESC` over a rolling window — pure frequency, no decay function, no per-user personalization (the per-profile variant bypasses the cache entirely since it's parameterized by `user_id`).

### 4d. Full-text search fallback (`posts_search_clause()`, `includes/traits/posts.php:662-699`)
If a maintained `posts_search` MyISAM/InnoDB fulltext index is ready (`system['posts_search_ready']`), queries use MySQL `MATCH ... AGAINST ... IN BOOLEAN MODE` with manual stopword stripping and up to 8 terms; otherwise it degrades to a plain `LIKE '%term%'` against `posts.text`, which cannot use an index and will table-scan on large installs. `rebuild_posts_search()` / `refresh_posts_search()` (`includes/traits/posts.php:708-829`, not reproduced here) maintain that index incrementally on write.

## 5. What is *not* in this engine

- No per-user "feed inbox" table — nothing is fanned out on write when a post is created. A user with 50,000 followers causes **zero** extra writes at post time (good for write amplification) but means every one of those followers' feed loads must evaluate that author's id against a (cached) id list and the post's `privacy`/`in_group`/`in_event` flags at read time (bad for read fan-out at very large audience sizes — see algorithm-patterns.md).
- No relevance/ML ranking signal (no affinity score, no recency decay beyond "sort by time," no click/dwell-time feedback loop). The only non-chronological ordering in the whole module is `popular` mode's fixed engagement-priority sort, and it is a separate mode, not blended into the main feed's row order.
- No per-post or per-author "why am I seeing this" explanation data is retained — the WHERE clause that selected a post is not recorded anywhere once the query runs.
