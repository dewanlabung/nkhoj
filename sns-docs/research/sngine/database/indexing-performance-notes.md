# Sngine v5.1 — Indexing & Performance Notes

> Scope: the tables most likely to be hot paths at scale — `posts` and its comment/reaction satellites, `conversations_messages`, `notifications`, `friends`, `followings` — evaluated against their **actual** `ADD PRIMARY KEY` / `ADD KEY` / `ADD UNIQUE KEY` definitions in `install.php` (not assumed). All index lists below are the literal indexes found on each table; nothing is inferred.

## `posts` — the home-feed table

Actual indexes:
```
PRIMARY KEY (post_id)
KEY group_id (group_id)
KEY event_id (event_id)
KEY wall_id (wall_id)
KEY colored_pattern (colored_pattern)
KEY origin_id (origin_id)
KEY boosted_by (boosted_by)
KEY user_id (user_id, user_type)
KEY boosted (boosted)
KEY time (time)
KEY boosted_post_type (boosted, post_type)
KEY user_id_user_type_time (user_id, user_type, time)
KEY origin_id_user_id (origin_id, user_id)
KEY pre_approved_has_approved (pre_approved, has_approved)
```

**Assessment**: 13 secondary indexes — more than most tables in this schema, showing the original authors did tune this table — but still missing coverage for the single most common query a social feed runs: *"posts visible to user X, ordered by time, filtered by privacy/approval, excluding hidden/spam."* Specifically:
- There is a plain `KEY time (time)` for global chronological ordering and a `KEY user_id_user_type_time` for "this author's posts over time" — good for profile timelines — but **no composite index combining `group_id`/`wall_id` with `time`** for "posts in this group, newest first" or "posts on this wall, newest first", which are extremely common pages. Those currently fall back to the single-column `group_id`/`wall_id` index plus a filesort on `time`.
- `pre_approved_has_approved` (moderation gate) has no `time` suffix either, so "pending-approval queue, oldest first" still needs a filesort.
- `is_hidden`, `spam_hidden`, `for_adult`, `comments_disabled`, `privacy` — all heavily-filtered boolean/enum columns on nearly every feed query — have **no index at all**. A real home-feed query (join against `friends`/`followings` for the audience, filter `is_hidden='0' AND spam_hidden='0'`, order by `time`) will likely use the `time` index and then filter the rest row-by-row, which is fine at moderate scale but becomes a full range-then-filter scan as the table grows into tens of millions of rows.
- **Recommendation for the rewrite**: add composite indexes shaped around actual query patterns, e.g. `(wall_id, is_hidden, time)`, `(group_id, group_approved, is_hidden, time)`, and reconsider whether "global public feed, newest first, not hidden/spam" should be served by a precomputed fan-out table (there's already a `posts_cache` table in the legacy schema that looks like an attempt at exactly this — see below) rather than a live filtered range scan, once volume is high.

## `posts_cache` — looks like an existing (partial) answer to the feed-scaling problem

```
PRIMARY KEY (cache_id)
KEY user_id (user_id)
KEY post_id (post_id)
```
Columns: `cache_id`, `cache_date`, `post_id`, `user_id`. This table's shape (a row per `(user_id, post_id)`, with a date) strongly suggests a **fan-out-on-write feed cache** — but it has no `UNIQUE (user_id, post_id)` constraint, and no composite `(user_id, cache_date)` index for "get this user's cached feed ordered by recency" without a filesort. If the Laravel rewrite keeps a fan-out cache table (a reasonable choice at scale, vs. fan-out-on-read), it should add that composite index and a uniqueness guarantee to prevent duplicate fan-out rows from a retried job.

## `posts_comments`

```
PRIMARY KEY (comment_id)
KEY node_id (node_id, node_type)
KEY user_id (user_id, user_type)
KEY spam_hidden (spam_hidden, user_id)
```

**Assessment**: `(node_id, node_type)` correctly supports "all comments on this post/photo/comment" — good, this is the primary access path and it's covered. But:
- There's no `time`/ordering column in any index, so "comments on this post, oldest/newest first, paginated" relies on `node_id` lookup + filesort by `time` (or by `comment_id`, which does correlate with insertion order since it's an auto-increment surrogate key — in practice `ORDER BY comment_id` after the `node_id` lookup would use the primary key's natural order and avoid a filesort, so this is **less bad than it first appears**, but an explicit `(node_id, node_type, comment_id)` composite would make the query plan's intent unambiguous rather than relying on incidental PK ordering).
- `spam_hidden` (used to hide spam comments from display without deleting them) is indexed with `user_id` but not with `node_id` — so "comments on this post, excluding spam" cannot use a single index; it's `node_id` lookup then a `spam_hidden` filter row-by-row. At high comment volume on viral posts, this is a realistic hot spot.
- **Recommendation**: `(node_id, node_type, spam_hidden, comment_id)` as a single composite covering the actual display query.

## `posts_comments_reactions` / `posts_photos_reactions` / `posts_reactions` / `stories_reactions` / `conversations_messages_reactions`

All five follow the same shape: `UNIQUE KEY (parent_id, user_id)` only (e.g. `posts_reactions` has `UNIQUE KEY post_id_user_id (post_id,user_id)` and nothing else). This correctly prevents duplicate reactions and supports "did user X react to this" and "all reactions on this post" (via the unique key's leading column), but:
- There is no secondary index with `user_id` leading (e.g. `(user_id, post_id)`), so "all posts this user has reacted to" (a reasonably common profile-activity or "liked posts" feature) must do a full scan or rely on the unique key being used right-to-left (MySQL generally cannot use a composite index efficiently when only the second column is filtered). `posts_photos_reactions` is the one table in this reaction family that *does* also add `KEY photo_id_user_id (photo_id,user_id)` in addition to its unique `(user_id,photo_id)` — inconsistent coverage across an otherwise-identical table family, and a sign the "did I add the reverse index" decision was made per-table rather than from a shared template.
- **Recommendation**: standardize every reactions table with both directions indexed (or rely on a covering unique index ordered the way the *more common* query needs, and add the reverse only where the "show what I've liked" feature actually exists in product scope).

## `conversations_messages` — chat hot path

```
PRIMARY KEY (message_id)
KEY conversation_id (conversation_id)
KEY user_id (user_id)
KEY page_id (page_id)
KEY call_id (call_id)
```

**Assessment**: This is the table most likely to see the highest write *and* read volume in the entire schema (every chat message, in every active conversation, forever). Yet it has **no composite index combining `conversation_id` with any ordering column** (`time` or `message_id`). "Load the last 50 messages in this conversation" — the single most frequent query against this table — currently does a `conversation_id` range scan and then either relies on `message_id`'s natural PK order (works, but again implicit rather than declared) or sorts by `time` with a filesort. At scale (millions of messages across active conversations), this is the single highest-priority composite index to add in a rewrite: `(conversation_id, message_id)` or `(conversation_id, time)` as a genuinely covering index for pagination (ideally with `message_id DESC` to match "most recent first" without a backward index scan, which MySQL 8's descending-index support — already used elsewhere in this schema, e.g. `users_shortcuts` — would handle natively).
- No index at all supports "unread message count per conversation" style queries (that state actually lives in `conversations_users.seen`, a boolean per participant, not per-message — so this specific concern is less severe than it would be with per-message read-receipts, but worth confirming against the app's actual chat UX).

## `notifications` — unread-count / notification-center hot path

```
PRIMARY KEY (notification_id)
KEY to_user_id (to_user_id)
KEY from_user_id (from_user_id, from_user_type)
```

**Assessment**: This is a clear gap. The two most common queries against a notifications table are (a) "this user's notifications, newest first, paginated" and (b) "this user's **unread** notification count" (for a badge, run on nearly every page load for every logged-in user). Neither is well served here:
- `(to_user_id)` alone supports "find this user's notifications" but then needs a filesort by `time` or `notification_id`, and cannot filter `seen` using the index.
- There is **no index containing `seen`** at all, so the unread-badge-count query (`WHERE to_user_id = ? AND seen = '0'`) can use the `to_user_id` index to narrow to this user's rows but must then scan and filter every one of them for `seen` — on a user with thousands of historical notifications, this degrades over time even though the *result* (today's unread count) is usually small.
- **Recommendation**: add `(to_user_id, seen, notification_id)` as the primary composite for this table — it would make both the badge-count query and the "unread first" listing query index-only operations. This is one of the highest-value, lowest-risk index additions identifiable from the schema alone.

## `friends`

```
PRIMARY KEY (id)
UNIQUE KEY user_one_id_user_two_id (user_one_id, user_two_id)
KEY user_one_id (user_one_id)
KEY user_two_id (user_two_id)
KEY status (status)
```

**Assessment**: Reasonably covered for simple lookups, but because a friendship can have the user in *either* `user_one_id` or `user_two_id` (no canonical ordering — see `relationships.md` §2), "get all of user X's friends" requires **two separate index lookups unioned together** (`user_one_id = X` and separately `user_two_id = X`), each of which also needs to filter by `status` to distinguish pending vs. accepted, and `status` is indexed completely separately (a global, non-composite index on `status` alone is close to useless for "this user's accepted friends" — it would need to be `(user_one_id, status)` and `(user_two_id, status)` to actually help that query, similar to how `dating_matches` *does* do this correctly with `status_user_one`/`status_user_two`-style composite keys).
- **Direct comparison**: `dating_matches` (a conceptually identical "mutual pair" table) has `KEY user_one_id_status (user_one_id,status,match_id)` and `KEY user_two_id_status (user_two_id,status,match_id)` — the *correct* pattern that `friends` is missing. This is a concrete, low-risk fix to carry into the rewrite: give `friends` the same composite-index treatment `dating_matches` already has.

## `followings`

```
PRIMARY KEY (id)
UNIQUE KEY user_id_following_id (user_id, following_id)
KEY user_id (user_id)
KEY following_id (following_id)
```

**Assessment**: This table is simpler (one-directional, no status column to combine with), so the single-column indexes on each side are actually adequate for "who does X follow" and "who follows X" — no composite gap here, unlike `friends`. If a "sort by follow date" feature is added, a `time` column already exists (nullable) but isn't in either index, so `ORDER BY time` on a large follower list would filesort; low priority unless that UX is heavily used.

## Cross-cutting observations

1. **Descending composite indexes are already a known technique in this codebase** (`users_shortcuts` uses `KEY user_id_state_time (user_id,state,time DESC,id DESC)`), which confirms the target MySQL/MariaDB version supports them — the rewrite/migration should use the same technique for `conversations_messages` and `notifications` recency-ordered composites rather than relying on filesorts.
2. **No table in the entire schema has a `FULLTEXT` index**, including `posts_search` (which exists specifically to hold flattened searchable text — `search_text`/`search_body` — but is only keyed by `post_id` PK). Any text search today is either done with `LIKE '%term%'` (no index can help this) or outside the database entirely. The Laravel rewrite should not try to "fix" this with a `FULLTEXT` index on `posts_search`; given the data volume implied by this schema's feature breadth, a dedicated search engine (Laravel Scout + Meilisearch/Typesense/Elasticsearch) is the right replacement, not a MySQL-native full-text index.
3. **`system_options` (settings) and `system_options`-like single-row-per-key tables are fine as-is** — low write frequency, should be cached at the application layer (Laravel config/cache) rather than hit per-request regardless of index quality.
4. **High-write counter columns** (`posts.comments/shares/views`, 7× `reaction_*_count` on five different tables, `forums_threads.replies/views`) are a deliberate denormalization trade-off, not an indexing problem — but at write-heavy scale (a viral post), concurrent `UPDATE posts SET reaction_like_count = reaction_like_count + 1 WHERE post_id = ?` statements serialize on that row. A high-traffic rewrite should consider moving hot counters to a cache (Redis `INCR`) with periodic flush to the database, rather than hitting the row directly on every reaction — the current schema has no mechanism to absorb that write pressure.
5. **`dating_swipes` is the one table sized for real scale from day one**: `bigint UNSIGNED` surrogate key (every other table uses plain `int UNSIGNED`) plus three well-chosen composite indexes `(user_id,target_id)` unique, `(user_id,time)`, `(target_id,pending,swipe_id)`. This is good evidence the original authors *do* know how to index for scale when they anticipate high volume — the gaps noted above in `posts`, `conversations_messages`, `notifications`, and `friends` look like oversight/inconsistency rather than a universal lack of indexing skill, which is useful context: the rewrite should hold every hot table to the standard `dating_swipes` already demonstrates, not invent a new standard from scratch.

---

*All index lists in this document are copied verbatim (names and column lists) from the `ADD KEY`/`ADD UNIQUE KEY`/`ADD PRIMARY KEY` statements in `install.php`; nothing here is estimated or guessed.*
