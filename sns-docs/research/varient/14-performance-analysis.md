# Varient — Performance Analysis

## Caching: genuinely two-tier, and mostly well-targeted

`app/Common.php` defines two cache helpers, both backed by CI4's real file cache service (`app/Config/Cache.php:24`, `$handler = 'file'`, `storePath = WRITEPATH . 'cache/'`), not an in-PHP-process-only memoization trick:

- **`getOrSetStaticCache()`** (`Common.php:1530`) — 7-day TTL, gated behind an admin toggle (`general_settings.static_cache_system`). Used for low-churn config reads: themes, languages, per-language translation tables, per-language settings (`app/Config/Globals.php:165-189`).
- **`getOrSetStableCache()` / plain `getOrSetCache()`** — used throughout `PostModel.php` for every post-listing query (`getLatestPosts`, `getPostsSelected`, `getPopularPosts`, `getPostCount`, `getPostsPaginated`, `getPostsByCategoryPaginated`, `getUserPostsPaginated`, etc. — all confirmed cache-wrapped by direct read of `PostModel.php:37-166`), each with its own cache key parameterized by language/page/offset/category/user.

**Invalidation is query-driven, not model-driven**: a single global `DBQuery` event hook (`app/Config/Events.php:58-82`) parses every executed SQL string and, for any INSERT/UPDATE/DELETE whose text contains one of 14 hardcoded table-name substrings, calls `resetCacheStatic()`. This is clever (one hook, zero per-model cache-busting code to maintain) but fragile — see the confirmed `roles_permissions`/`routes` stale-entry bug in `03-application-lifecycle.md`/`13-security-analysis.md`: a schema change that isn't mirrored into this list silently stops invalidating that table's cache.

## Query design: more deliberate than the rest of the codebase suggests

`PostModel::buildQuery()` (`PostModel.php:17-34`) builds one JOIN across `posts`+`categories`+`users` plus a **scalar correlated subquery** for the post's cover image (packing five pre-generated size variants into one concatenated string via `CONCAT('img_bg::', ...)`, parsed back apart in the view layer) — a deliberate choice to avoid a row-multiplying LEFT JOIN, not a naive N+1 (confirmed: the subquery is `LIMIT 1` and scalar, called once per query, not once per row in a PHP loop).

`getLatestCategoryPosts()` (`PostModel.php:37-59`) uses a MySQL user-variable running-counter subquery to fetch "top 15 posts per category" in a single query — a pre-window-function-era technique for the same thing `ROW_NUMBER() OVER (PARTITION BY category_id ORDER BY created_at DESC)` would do on modern MySQL/MariaDB — plus an optional `USE INDEX` hint toggled by a `FORCE_DB_INDEXES` constant. This is real, intentional query engineering, not something that happened by accident.

**Indexes matched to query shape** (`install_varient.sql:2128-2141`): `idx_posts_optimized` is a composite index on exactly `(lang_id, is_scheduled, visibility, status, category_id, user_id)` — the same column set `buildQuery()`'s `WHERE` clause filters on (`PostModel.php:32`) — and `idx_latest_category_posts` matches the windowed-subquery's own filter+sort shape precisely. `comments` has an equivalent `idx_comments_optimized` on `(post_id, parent_id, status)` matching the "load a post's approved, possibly-threaded comments" access pattern. This is the single clearest positive example in the whole Varient codebase, and matches this workspace's own `CLAUDE.md` database-discipline rule ("indexes matched to actual query shape") — worth calling out explicitly as a pattern to imitate, independent of everything else Varient gets wrong.

## Pre-computed media variants, not resize-on-read

`images` (`install_varient.sql:398-409`) stores five separately-generated file paths per upload (`image_big/default/slider/mid/small`) rather than one original + on-the-fly resizing at request time — avoids repeated image-processing work on every page view, at the cost of more storage and more files to manage per upload.

## Known integrity-driven performance risk

The reaction-vote race condition documented in `13-security-analysis.md` (`ReactionModel::increaseReactionVote()`/`decreaseReactionVote()`, non-atomic read-then-write) is also a correctness-under-load issue, not purely a security one — under any real concurrent traffic on a popular post, counts will drift from the true vote count, independent of whether anyone is trying to cheat.

## Pagination — one soft spot

`BaseAdminController` reads a page-size value straight from the querystring with no upper bound: `$this->perPage = 15; if (!empty(clrNum(inputGet('show')))) { $this->perPage = clrNum(inputGet('show')); }`. `clrNum()` presumably coerces to a number (not independently re-verified in this pass beyond its name and prior use elsewhere in `Common.php`), but nothing caps the *maximum* value — a user-supplied `?show=1000000` on an admin listing page could force a very large single query/result set. Low severity (admin-only surface, not public-facing), but a concrete, citable example of unbounded user-controlled pagination.

## Takeaway for nkhoj

The caching strategy and the index-to-query-shape discipline are worth deliberately imitating; nothing else here is new relative to what this workspace's `performance-optimization` and `sns-feed-engine` skills already establish from Sngine/BeMusic.
