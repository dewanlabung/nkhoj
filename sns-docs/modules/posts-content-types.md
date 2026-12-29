# Sngine v5.1 — Posts Content Model (Polymorphic Post Types, Comments, Reactions, Hashtags)

Scope: `sngine/sngine` only. Verified against source via three parallel research passes (see "Research provenance" at the end); algorithms described in prose with `file:line` pointers, no large verbatim code blocks. All paths are relative to `C:\Users\dewan\OneDrive\Desktop\sngine\sngine\` unless shown absolute.

**Headline finding:** Sngine implements ~20 distinct content "kinds" (photo, video, article/blog, poll, product, job, course, funding campaign, offer, live stream, reel, rich text, colored-background status, audio, file, link/media-embed, shared repost, group/event announcement, merit, profile/cover picture) on top of **one `posts` table with a `post_type` string discriminator**, plus up to ~24 sibling "detail" tables joined on `post_id`. This is a hand-rolled single-table-inheritance (STI) pattern with a declarative join-map (`post_details_queries()`) layered on top for N+1 avoidance — not a framework-level polymorphic abstraction, and not strictly partitioned (a `combo` post can satisfy multiple per-type blocks at once).

Primary files:
- `includes/traits/posts.php` (4,110 lines) — `posts` CRUD, `get_post()`/`get_posts()`/`_check_post()` (type dispatch + privacy + hydration), `prefetch_posts()`/`post_details_queries()`/`post_details()` (N+1-avoidance registry), reactions, search indexing, sharing.
- `includes/traits/publisher.php` (1,266 lines) — the single composer backend (`publisher()`) that creates most post types; type-selection priority chain.
- `includes/traits/publisher_edit.php` (597 lines) — post editing, attachment validation, optimistic-concurrency (`revision` hash), upload-ownership checks.
- `includes/traits/rich_text.php` (296 lines) — a separate mini-publisher for `rich_text` posts (own destination/permission logic, HTMLPurifier).
- `includes/traits/hashtags.php` (118 lines) — hashtag extraction/linking.
- `includes/traits/comments.php` (1,065 lines) — comments + comment reactions (polymorphic on `node_type`/`node_id`).
- `includes/traits/post_views.php` (377 lines) — view counting (Redis-buffered + transactional DB fallback).
- `includes/traits/reels.php`, `includes/traits/photos.php`, `includes/functions-system.php`, `includes/ajax/posts/reaction.php`, `includes/ajax/admin/reactions.php` — reactions config and reel/photo specifics (reels are documented fully in `stories-reels.md`).
- `includes/functions-design.php` (1,707 lines) — **confirmed NOT to contain post-rendering logic** (see §6); it is theme/UI scaffolding (modals, menus, admin-settings templating).

---

## 1. The discriminator and the full type table

`posts.post_type` is a plain `varchar` compared with `==`/`IN` — there is no DB enum constraint found in the scanned code. The value `''` (empty string) means a plain status update.

| `post_type` value | Child table(s) | Created in | Read in (`includes/traits/posts.php`) |
|---|---|---|---|
| `''` (status, optionally colored) | none, or `posts_colored_patterns` via FK `posts.colored_pattern` | `publisher.php:296-302` | `posts.php:913-918` |
| `map` (location-only status) | none — uses `posts.location`/`location_latitude`/`location_longitude` | `publisher.php:297-298` | implicit (location columns only) |
| `link` | `posts_links` | `publisher.php:245-247`, insert `439-441` | `posts.php:920-932` |
| `media` (rich embed/GIF) | `posts_media` | `publisher.php:248-250`, insert `442-445` | `posts.php:934-949` |
| `live` | `posts_live` (+ `posts_live_users` viewers) | `traits/livestream.php:316-323` | `posts.php:951-973` |
| `photos` | `posts_photos` | `publisher.php:288-294`, insert `446-494` | `posts.php:975-998` |
| `album` | `posts_photos` + `posts_photos_albums` | `publisher.php:290-291`, insert `495-505` | `posts.php:986-993` |
| `article` (blog) | `posts_articles` (+ `posts_articles_references`) | separate blogs module, not in `publisher.php` | `posts.php:1001-1040` |
| `rich_text` | `posts_rich_text` | `traits/rich_text.php:25-244` (own mini-publisher) | `posts.php:1042-1055` |
| `product` | `posts_products` (+ `posts_photos`) | `publisher.php:251-253`, insert `506-519` | `posts.php:1057-1081` |
| `funding` | `posts_funding` (+ `posts_funding_donors` for pledges) | `publisher.php:254-256`, insert `520-527` | `posts.php:1083-1098` |
| `offer` | `posts_offers` (+ `posts_photos`) | `publisher.php:257-258`, insert `528-543` | `posts.php:1100-1156` |
| `job` | `posts_jobs` | `publisher.php:259-260`, insert `544-551` | `posts.php:1158-1228` |
| `course` | `posts_courses` | `publisher.php:261-262`, insert `552-559` | `posts.php:1230-1247` |
| `poll` | `posts_polls` + `posts_polls_options` (+ `posts_polls_options_users` votes) | `publisher.php:263-264`, insert `560-569` | `posts.php:1249-1254` → `get_poll()` `1838-1874` |
| `reel` | `posts_reels` | `publisher.php:265-270`, insert `570-577` | `posts.php:1256-1268` (full reel docs in `stories-reels.md`) |
| `video` / `combo` | `posts_videos` | `publisher.php:273-279`, insert `578-587` | `posts.php:1270-1298` |
| `audio` / `combo` | `posts_audios` | `publisher.php:281-283`, insert `588-593` | `posts.php:1300-1311` |
| `file` / `combo` | `posts_files` | `publisher.php:285-287`, insert `594-605` | `posts.php:1313-1324` |
| `merit` | `posts_merits` | `traits/merits.php:165-169` | `posts.php:1326-1334` |
| `shared` (repost) | none — `posts.origin_id` → the original post | `posts.php` `share()` `2508-2639` | `posts.php:904-911` (recurses into `get_post()` on `origin_id`) |
| `group` / `event` announcement | none — joined via `posts.group_id`/`event_id` | groups/events traits (outside scope) | `posts.php:1336-1364` |
| `profile_picture`/`profile_cover`/`page_picture`/`page_cover`/`group_picture`/`group_cover`/`event_cover` | `posts_photos` | users/pages/groups/events traits | folded into the `photos` block, `posts.php:975` |

`combo` is a real, named `post_type` value for a single post carrying any mix of photos + video + audio + file simultaneously; this is why the video/audio/file read-blocks are each gated on `post_type == 'X' || post_type == 'combo'` rather than a clean `switch`.

### Tables that are **not** post types (attachments/metadata on top of a type above)
- **`posts_locations`** — a geo-index for nearby search, populated only for `article`/`product`/`job`/`offer`/`funding`/`course` by `index_post_location()` (`posts.php:1445-1455`), read by `get_nearby_listing_ids()` (`posts.php:1464-1491`). The free-floating `map` status stores coordinates directly on `posts` instead.
- **`posts_collaborative_users`** — many-to-many "extra authors" on any post with `is_collaborative='1'`, independent of `post_type` (`publisher.php:668-725`, cleaned up on delete `posts.php:2933`).
- **`posts_paid`** — not written/read anywhere in the scanned trait files except delete-cascade cleanup (`posts.php:2700,2741`); it is the wallet/monetization trait's record of "user X unlocked this paid post," separate from the `is_paid`/`post_price`/`is_paid_locked` columns that live directly on `posts` (set in `publisher.php:213-217`).
- **`posts_links` / `posts_media` / `posts_audios` / `posts_files`** — these *are* real `post_type` values (`link`, `media`, `audio`, `file`) in the table above, not generic attachments.

## 2. Architectural pattern in detail

This is **single-table inheritance via a string discriminator, plus a config-driven join registry**, not a clean OOP dispatch:

- `posts` carries every shared column: author/owner identity, privacy, timestamps, monetization flags, moderation flags, collaborative flags, denormalized reaction/comment/share counters, and `post_type`.
- `get_post()`/`get_posts()` do **not** branch with a `switch` — they run a long sequence of independent `if ($post['post_type'] == 'X')` blocks (`posts.php:904-1364`), several of which overlap on purpose (`video`/`combo`, `audio`/`combo`, `file`/`combo`) so one `combo` post can satisfy three blocks in a single pass.
- A central registry, **`post_details_queries()`** (`posts.php:1943-1966`), declares `[matching post_types[], select-list, from/join, join-column, order]` tuples per "detail key." Two consumers read it:
  1. **`prefetch_posts()`** (`posts.php:469-652`) — batches a page of post ids by `post_type` (`583-586`) and fires exactly one `WHERE post_id IN (…)` query per detail key for the whole page (`587-602`), caching results in `$this->_posts_prefetch`. This is the N+1-avoidance layer for feed rendering.
  2. **`post_details($key, $post_id)`** (`posts.php:1976-1982`) — looks up the prefetch cache first, falling back to a direct per-post query (`?? $db->query(...)`) when the post wasn't prefetched (e.g. a single `/posts/{id}` page view). Called from inside every per-type block in `get_post()`.
- **One confirmed gap in this pattern**: `poll` is read via a dedicated `get_poll()` (`posts.php:1838-1874`) that always issues 2–3 fresh queries per post — it does **not** go through `post_details_queries()`/the prefetch cache, so a feed page containing many poll posts pays an N+1 cost the other 19 types avoid.
- `_check_post()` (`posts.php:2047-2440`) is the single gatekeeper for privacy, block/ban, spam, pending-approval, paywall, collaborative-access and adult-content checks, run **before** any type-specific hydration; `get_post()` only attaches type-specific detail rows if `can_get_details` is true.

## 3. End-to-end creation flow — worked example: `poll`

1. **Attachment normalization** (`publisher_edit.php:74-101`): the composer's `poll_options[]` JSON is decoded, options deduplicated, length/count validated (≥2 non-empty, ≤255 chars each) before the main publish call.
2. **Generic gates** in `publisher()` (`publisher.php:23-659`): spam gate (`27-29`), photo-layout validation (`32-35`), posting permission (`38-40`), verification-required gate (`43-45`), rate limit via `check_posts_limit()` (`48` → `1223-1236`), text length bounds (`51-63`).
3. **Destination resolution** (`81-156`): resolves `handle` (user wall / page / group / event), sets ownership columns, and authorizes against that destination (wall-privacy, page admin, group/event membership + publish permission).
4. **Approval defaults** (`158-164` via `check_posts_needs_approval()` `979-995`): spam status + a rolling "first N posts need approval" counter decide `pre_approved`/`has_approved`.
5. **Generic field assignment** (`166-221`): text stripped to an HTML tag whitelist, location, schedule time, anonymity, monetization flags, collaborative flag.
6. **Type dispatch**: `elseif ($args['poll_options']) { $post['post_type'] = 'poll'; }` (`263-264`) sits in a fixed priority chain (link/media → product → funding → offer → job → course → poll → reel → photos/video/audio/file family → map/''). `validate_publisher_content()` (`publisher_edit.php:206-226`) enforces that these "exclusive" attachment kinds cannot be combined in one request.
7. A second spam/probation check (`338-346`) can still downgrade approval state even after step 4.
8. Single `INSERT INTO posts (...)` with ~39 bound columns, every value passed through a `secure()` escaping helper (`349-430`); `post_id` captured from `insert_id` (`432`).
9. Cross-cutting post-insert steps: `spam_flag_new()`, `index_post_location()` (no-op for `poll` — not in its allow-list), `remove_pending_uploads()` (`433-436`).
10. **Type-specific insert**: `INSERT INTO posts_polls (post_id)` then one `INSERT INTO posts_polls_options (poll_id, text)` per option (`560-569`).
11. Shared tail for every type: full-text search index refresh (`refresh_post_search()` → `posts.php:708-715`), custom-fields values, `@mention` notifications, collaborative-user inserts, group/event pending-approval notifications, hashtag/trending-hashtag extraction via `prepare_post_text($post, true)` (`643`, see §6), points-balance award, admin pending-review notification, a `post_created` plugin hook (`607-655`).

**Read path**: `get_post()` → `_check_post()` passes generic gates → `posts.php:1249-1254` calls `get_poll($post_id)` (`1838-1874`), which re-reads `posts_polls`, LEFT JOINs `posts_polls_options`/`posts_polls_options_users` for per-option vote counts, the viewer's own vote flag, percentages, and up to 3 voter previews per option.

**Voting**: `add_vote()`/`delete_vote()`/`change_vote()` (`posts.php:3952-4089`) write `posts_polls_options_users` and maintain a denormalized `posts_polls.votes` counter; `posts_polls.edit_locked` flips to `1` on the first vote (`3979`), which `edit_post()` later checks to forbid editing the question/options after voting has started.

Every other type follows the same nine-step skeleton (generic gates → destination → type dispatch → base `posts` insert → type-specific insert → shared tail); only step 10 differs per type.

## 4. Hashtags (`includes/traits/hashtags.php`)

- Triggered only when the composer calls `prepare_post_text($post, trending_hashtags: true)` (`publisher.php:643`, and again on edit if text changed, `publisher_edit.php:284-289`) → `decode_hashtags($text, true, $post_id)` (`hashtags.php:72-103`).
- Regex matches `#`/fullwidth `＃` + Unicode letters/digits/underscore, after first normalizing rich-editor mention-widget markup back to plain `#tag` text (`76-80`).
- For each match: look up `hashtags` by exact string, insert if missing (`84-90`), then insert a `hashtags_posts (post_id, hashtag_id, created_at)` row if the pair doesn't already exist (`92-97`) — a manual check-then-insert, **not** `INSERT IGNORE`/`ON DUPLICATE KEY` (see §8, finding 2).
- Matched text is rendered back with `<a href=".../search/hashtag/...">` links (`99`).
- `get_posts()` supports `args['hashtag']` search by joining `hashtags_posts`/`hashtags` (`posts.php:48-50`).
- Trending hashtags (`get_trending_hashtags()`, `hashtags.php:17-40`) aggregate over a rolling window, Redis-cached site-wide via `widget_cache()`.
- `delete_hashtags($post_id)` (`112-117`) only deletes the `hashtags_posts` link rows; orphaned `hashtags` rows are never garbage-collected (acceptable — tags are reused — but the table only grows).

## 5. Comments and comment reactions (`includes/traits/comments.php`)

- **Model**: `posts_comments` is polymorphic on `(node_type, node_id)` where `node_type` ∈ `'post' | 'photo' | 'comment'`. A reply is a comment row with `node_type='comment'`, `node_id` = parent comment id — **exactly one level of nesting**; `get_comment()`'s recursion guard (`704-707`) prevents a reply-to-a-reply from being treated as a top-level target.
- **Create**: `comment()` (`328-514`) — permission check, spam-probation link check, spam-hold, an **hourly rate limit** (`max_comments_hour`, DB `COUNT` query, `348-355`), length bounds, then an explicit-column `INSERT` (no mass-assignment risk). Denormalized counters bumped: `posts.comments`/`posts_photos.comments` for top-level, or the parent `posts_comments.replies` for a reply (`466-483`).
- **Read**: `get_comments()` (`28-191`) / `get_replies()` (`203-314`) support cursor pagination and three sort modes — `recent` (newest first), `all` (oldest first), `top` (ordered by each `reaction_*_count` then `replies`, capped at 50 pages since this order isn't index-backed, `34-36,44`).
- **Delete**: `delete_comment()` (`745-823`) — permission matrix (admin/mod, comment author, post author, group/event admin, live moderator); cascades to delete replies + their images; decrements the correct counter unless already spam-hidden.
- **Edit**: `edit_comment()` (`877-946`) gated by an admin-configurable edit window (`comments_edit_limit_enabled`/`_limit`, `832-865`), bypassed for staff.
- **Comment reactions**: table `posts_comments_reactions` (user_id, comment_id, reaction, reaction_time). Reaction types are a **hardcoded 7-value array** `['like','love','haha','yay','wow','sad','angry']`, duplicated verbatim in `comments.php:960,1029`, `posts.php:3821,3872`, `photos.php:868,918`. `react_comment()`/`unreact_comment()` (`956-1065`) always DELETE then INSERT (upsert-by-delete, enforced in PHP — no confirmed DB unique constraint in the scanned tree) and adjust the matching `reaction_<type>_count` column. Per-comment reaction detail is only joined back when `reactions_total_count > 0` (`142,273,726`), a simple but effective short-circuit.

## 6. Post-level reactions and the `system_reactions` config table

- Table `posts_reactions` (user_id, post_id, reaction, reaction_time) + denormalized `posts.reaction_<type>_count` columns. `react_post()`/`unreact_post()` (`posts.php:3817-3901`) mirror the comment-reaction delete-then-insert pattern against the same hardcoded 7-value whitelist.
- The identical shape repeats for every reactable node: `posts_photos_reactions` (photos — see §7), `posts_comments_reactions` (comments), `conversations_messages_reactions` (chat), `forums_likes` (forum posts) — unified for read purposes by `who_reacts()`/`who_reacts_counts()` (`posts.php:1548-1746`), which switch on which id argument was passed to pick the right table.
- **`system_reactions`** (admin table: `reaction_id, reaction, title, color, image, reaction_order, enabled`) is loaded once per request into `$system['reactions']`/`$system['reactions_enabled']` (`includes/functions-system.php:721-736`). It is a **pure presentation/config layer** — title, icon, color, display order, enable toggle, edited via `includes/ajax/admin/reactions.php:31-61` (enforces "≥1 reaction must stay enabled," `51-54`). **It does not define reaction types** — the 7 keys are fixed in code; disabling one in the admin UI only hides it client-side.
- **Confirmed gap**: none of the backend `in_array($reaction, [...])` checks consult `$system['reactions_enabled']`. A disabled reaction can still be POSTed directly to `react_post`/`react_comment`/`react_photo` (`includes/ajax/posts/reaction.php:109-147,184-204`) since the hardcoded array alone validates it.
- **Confirmed gap**: no rate limiting or spam checks exist on any react/unreact endpoint (contrast with `comment()`'s hourly cap) — a client can toggle react/unreact arbitrarily fast, generating unbounded notification and points-balance writes.

## 7. Photo reactions vs. post reactions

`posts_photos_reactions` is structurally identical to `posts_reactions` but used only when a post has **more than one** photo. `get_photo()` (`photos.php:464-545`) computes `is_single` by counting sibling `posts_photos` rows for the post (`501-502`):
- Single-photo post → the photo's displayed reaction state is **copied from the already-computed post-level reaction data** (`509-517`); the UI calls `react_post`/`unreact_post` for it.
- Multi-photo post (album) → each photo has independent reaction identity in `posts_photos_reactions` (`518-544`); the UI calls `react_photo`/`unreact_photo` (`includes/ajax/posts/reaction.php:129-147`, writes in `photos.php:864-947`).
- **Confirmed data-integrity gap**: `react_photo()`/`unreact_photo()` never re-check `is_single` server-side — this branching is purely a front-end wiring convention. A direct call to `react_photo` against a single-photo post's photo would create a `posts_photos_reactions` row independent of (and silently diverging from) the `posts_reactions` row the UI actually displays.

## 8. Saved posts, hidden posts, post views

- **Saved posts** (`posts_saved`): `get_posts(['get' => 'saved'])` joins this table and orders by *save time*, not post time (documented in `modules/newsfeed-engine.md` §2a, consistent with the `get_posts()` mode table in `posts.php:23-406`).
- **Hidden posts** (`posts_hidden`): every `get_posts()` call tail excludes the viewer's own hidden-post ids (`modules/newsfeed-engine.md` §2a; `posts.php` common-tail region `304-364`).
- **Post views** (`posts_views`, `includes/traits/post_views.php`, 377 lines) — the most mature subsystem in this whole module:
  - Admin-configurable: `posts_views_enabled`, `posts_views_type` (`all`|`unique`), `posts_views_period` (`lifetime`|`days`), a schema-version guard that refuses to run against an unmigrated table (`post_view_options()`, `11-24`).
  - **Redis fast path** (`49-77`): for `type=all`, increments are buffered in a Redis hash and flushed to `posts.views` at most once/minute via a shutdown-function flush (`57-70,98-124`) — avoids a DB write per view. For `type=unique`, a Redis "seen" key with TTL = the dedup window is checked/set (`72-76,86-90`); guest identity is `md5(ip)`-based (shared-IP under-count / IP-rotation over-count tradeoff, explicitly accepted).
  - **Transactional DB fallback** (`count_post_view_stored()`, `147-210`): wraps the read-modify-write in a transaction with `SELECT ... FOR UPDATE` row locks, retrying up to 3× on MySQL deadlock/lock-timeout (error 1205/1213).
  - **Maintenance**: `save_post_view_settings()`/`reset_post_views()` use a MySQL named lock (`GET_LOCK`) to serialize a safe background reset of the whole table (`212-299`); `clean_expired_post_views()` batches deletes 5,000 rows at a time inside a 20-second budget with its own named lock (`317-376`).
  - This is noticeably more hardened than the reaction counters in §6/§7, which use plain fire-and-forget `UPDATE ... SET x = x+1` with no transaction or lock — a real inconsistency in engineering rigor across the same module.

## 9. Colored-background status posts and rich text — correction to the initial hypothesis

`includes/functions-design.php` (1,707 lines) was expected to hold colored-pattern/rich-text rendering. **It does not** — grepping it for "colored"/"pattern" only turns up an unrelated word-pluralization regex (`837-838`); the file is theme/UI scaffolding (`modal()`, `page_header()`, menu registries, admin-settings template parsing).

The real logic:
- **Colored patterns**: catalog reads via `get_posts_colored_patterns()`/`get_posts_colored_pattern($id)` (`publisher.php:941-969`, simple `SELECT * FROM posts_colored_patterns`). A colored status does **not** get its own `post_type` — it stays `post_type=''` with a non-null `posts.colored_pattern` FK (set `publisher.php:239`, inserted `364/404`, read back `posts.php:914-917`). It's one of the mutually-exclusive "attachment kinds" enforced in `publisher_edit.php:209`; edit-time re-validates the FK and gates on `can_add_colored_posts` (`publisher_edit.php:333-339`). Admin CRUD lives in `includes/ajax/admin/colored_posts.php` (not read in full). Visual rendering (the actual gradient/background CSS) is a theme-template concern, not backend PHP.
- **Rich text** (`includes/traits/rich_text.php`) is architecturally **separate from the main composer** — its own `publish_rich_text_post()` (`25-244`) duplicates `publisher.php`'s 4-way destination switch (timeline/page/group/event) and its own permission/approval/spam checks, landing in `posts_rich_text (post_id, text)`. Sanitization is config-dependent: raw pass-through if `html_richtext_enabled`, otherwise **HTMLPurifier** (`56-62`) — a materially stronger sanitizer than the plain-composer's tag-whitelist regex (`publisher.php:1099-1119`). `update_rich_text_post()` (`254-295`) re-checks ownership/edit-window/permissions and re-runs the same purify step.

## 10. "Blogs" vs. "posts" — the distinction

Sngine exposes `article`/blog content two ways that share the same underlying `posts`/`posts_articles` storage but have **separate front-end surfaces and a separate trait**: a dedicated `includes/traits/blogs.php` (986 lines, not read in depth by this pass) backs `blogs.php` (the page controller) with its own listing/category/RSS/search views (`blogs.php:1-257`), while `post.php` is the generic single-post view usable for any `post_type` including `article`. In other words, **"blog" is a presentation/navigation concept layered on the `article` post type**, not a structurally different storage model — `get_post()` hydrates an article post identically whether it's reached via `/posts/{id}` or `/blogs/{id}`. The blogs surface additionally provides reading-time estimation (`blogs.php:140-142`), per-category RSS feeds, and a "My Blogs" management view gated on a `can_write_blogs` permission distinct from general posting permission (`blogs.php:180-212`).

## 11. Security and validation findings (consolidated)

1. **Confirmed logic bug** in `share()` (`posts.php:2508-2639`): for `share_to == 'group'`/`'event'`, `$post_id` is reassigned to the *new* shared post's id (`2591,2621`) before the trailing `UPDATE posts SET shares = shares + 1 WHERE post_id = $post_id` (`2636`) — so group/event shares increment the brand-new post's own (zero) share counter instead of the original author's post. Timeline/page shares are unaffected (they correctly keep `$post_id` pointed at the origin).
2. **TOCTOU race in hashtag linking** (`hashtags.php:84-97`): check-then-insert with no `INSERT IGNORE`/`ON DUPLICATE KEY UPDATE`, under concurrent first-use of a brand-new tag.
3. **Manual SQL string-building throughout**, via `sprintf()` + a shared `secure()` escaping helper (`functions.php:2249-2282`, does `htmlentities()` → `real_escape_string()` → type coercion) rather than parameterized queries with bound placeholders. Safe only as long as every interpolated value passes through `secure()` — no structural guard against a missed call across ~4,000+ lines of trait code.
4. **`secure()` conflates SQL-escaping with HTML-escaping** (`htmlentities()` at write time, `html_entity_decode()` pervasively at read time, e.g. `posts.php:1032/1050`). Architecturally coupled; should not be carried into a rewrite.
5. **Paid/locked-content gate is a hand-maintained allow-list, not a capability.** `_check_post()` (`posts.php:2319-2339`): `is_paid_locked` only grants `can_get_details` for `post_type == 'file'` (or `combo` with ≥1 `posts_files` row) — adding a new lockable type means remembering to edit this specific check.
6. **Upload-ownership re-validation is asymmetric between create and edit.** `publisher_edit.php:393-401` validates a claimed upload belongs to the current user via `users_uploads_pending` before attaching it on *edit*; the original create path (`publisher.php`) was not found to perform an equivalent re-check before inserting photo/video/audio/file sources into child tables, relying on upstream request validation instead.
7. **Reaction-type whitelist duplication + no admin-enable enforcement + no rate limiting** — see §6.
8. **No confirmed DB-level unique constraint** on any `(user_id, node_id)` reaction table in the scanned tree (no `.sql` DDL was in this pass's file set) — the delete-then-insert pattern in PHP is a soft guarantee, not a hard one; a race between two concurrent requests that both read "not yet reacted" could double-insert and double-count.
9. **Optimistic concurrency on edit is a good pattern worth keeping**: `edit_publisher_post()` requires a client-submitted `revision` SHA-256 hash matching server state inside a `SELECT ... FOR UPDATE` transaction (`publisher_edit.php:184,239-245`) — protects against lost-update races on concurrent edits.

## 12. What could be improved

- **The polymorphic-posts pattern will get harder to maintain, not easier, as more types are added.** Each new type touches: the priority chain in `publisher()`, a new insert block, a new `if` block in `get_post()`, a new registry row in `post_details_queries()`, and (if it should be feed-prefetchable) correct wiring into `prefetch_posts()`. The `poll` gap (§2) shows how easy it is for a type to silently fall outside the shared optimization path.
- **Reaction/comment-reaction duplication across 4+ call sites** (hardcoded 7-value array) is a maintenance and security liability (§6, §11.7) — a single reactions lookup consulted everywhere, including server-side validation, would remove both problems at once.
- **Inconsistent durability/consistency engineering within one module**: `post_views.php` has transactions, row locks with deadlock retry, and named-lock-guarded maintenance; reaction and comment counters next to it use bare `UPDATE x = x+1` with no transaction. At scale this produces drift in exactly the numbers (like counts) users stare at most.
- **The `posts_cache` "seen posts" dedup table** (documented in `newsfeed-engine.md` §4b) is an unbounded per-user table scanned via `NOT IN (SELECT ...)` on every feed load — a genuine scale risk inherited by this content model's read path.
- **Rich text as a fully parallel mini-publisher** (§9) means every future cross-cutting change to the main composer (new permission check, new spam rule, new notification type) has to be remembered and re-implemented in `rich_text.php` too; the two code paths have already diverged in sanitizer strength.

## 13. Laravel equivalent — recommendation

**Recommendation: keep per-type tables, but replace the ad-hoc `if`-chain + string discriminator with real Eloquent polymorphic relations and a type registry, and do not reproduce the `secure()`/HTML-escape-at-write pattern.**

- `posts` → a `posts` table with `type` as a proper enum/string column, **no payload JSON column for structured types**. Rationale: the type-specific fields here have real relational shape (poll options need their own rows for vote-counting joins; funding needs donor rows; jobs/courses/products have enough distinct, queryable, indexable columns that cramming them into JSON would break SQL-level filtering/sorting and defeat foreign-key integrity) — a single wide JSON `payload` column is the wrong trade for this domain, unlike content models where the per-type fields are mostly display-only.
- Each post type gets its own Eloquent model/table (`PostPoll`, `PostFunding`, `PostJob`, …) related to `Post` via `morphOne`/`hasOne`, replacing the hand-rolled `post_details_queries()` registry with Eloquent's own eager-loading (`Post::with('poll', 'funding', ...)` conditioned on `type`) — this gets N+1 avoidance "for free" and automatically covers every type (fixing the `poll`-not-prefetched gap structurally rather than by vigilance).
- Comments and all reaction tables (`posts_reactions`, `posts_comments_reactions`, `posts_photos_reactions`, and the chat/forum equivalents) should collapse into **two** polymorphic tables: `comments` (polymorphic `commentable_type`/`commentable_id`, self-referential `parent_id` for one level of replies — or unlimited depth if the product wants it) and `reactions` (polymorphic `reactable_type`/`reactable_id`, `type` FK to a real `reaction_types` table with an `enabled` flag that the *validation layer itself* checks — closing §6's gap by construction). A DB-level `unique(user_id, reactable_type, reactable_id)` constraint replaces the delete-then-insert soft guarantee.
- Reaction/comment-view counters should be maintained via queued/eventually-consistent increments (a job dispatched off the request, or a periodic aggregate job) rather than synchronous `UPDATE x=x+1` in the request path, mirroring the Redis-buffer pattern Sngine already uses successfully for `posts_views_type='all'` — apply that pattern uniformly instead of only to views.
- Hashtags: a `hashtags` table + `hashtaggables` pivot (polymorphic, so stories/comments can reuse it later), populated via a model observer on save, using `firstOrCreate` + a DB unique index (fixes §11.2's race) instead of check-then-insert.
- Text storage: store raw user text, HTML-escape at the Blade/view layer (or run everything through a single sanitizer library such as HTMLPurifier consistently, the way `rich_text.php` already does) — never store `htmlentities()`-encoded text in the database (fixes §11.4).
- Rich text should not be a parallel publisher: model it as `Post::type('rich_text')` with its content in a `body` column (HTMLPurified at write time, same policy for every type that accepts HTML) going through the *same* creation pipeline (one FormRequest/Action class per concern — spam, rate limit, destination/permission, approval — composed via middleware or a pipeline, not duplicated per type).
- Paid/locked content: model "lockable" as a trait/interface (`Lockable` contract with a `canUnlock(User $viewer): bool` method) implemented per post-type model, replacing the hardcoded `post_type == 'file'` allow-list in `_check_post()` (fixes §11.5).

---

## Research provenance

Findings in this document were synthesized from three independent read-only research passes over the live source tree (no files modified):
1. Post type dispatch, creation flow, hashtags, colored patterns/rich text — `includes/traits/{posts,publisher,publisher_edit,hashtags,rich_text}.php`, `includes/functions-design.php`.
2. Comments, post/comment/photo reactions, `system_reactions`, post views, reels feed mechanics — `includes/traits/{comments,posts,post_views,reels,photos}.php`, `includes/ajax/posts/reaction.php`, `includes/ajax/admin/reactions.php`, `includes/functions-system.php`.
3. Stories/highlights (cross-referenced for the reels/`sneak_peaks` distinction — full writeup in `stories-reels.md`).

Cross-checked against this repository's existing `modules/newsfeed-engine.md` for `posts_saved`/`posts_hidden`/`posts_cache` behavior rather than re-deriving it.
