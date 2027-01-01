# Forums (Sngine v5.1) — Reverse-Engineering Notes

Scope: `forums.php` (confirmed single-file dispatcher — no separate
thread/reply controller files exist; every sub-view is a `$_GET['view']`
case inside this one file) and `ForumsTrait`
(`includes/traits/forums.php`, 1658 lines).

## 1. Relationship to Groups/Pages/Events: none

**Confirmed from the schema and the trait**: Forums are a traditional,
site-wide, phpBB-style bulletin board **completely independent** of Groups/
Pages/Events. None of `forums`, `forums_threads`, `forums_replies`,
`forums_likes` have a `group_id`, `page_id`, or `event_id` column anywhere
in `install.php`. There is no "group forum" or "page forum" feature. This is
the most structurally distinct of the four verticals — it does not plug into
the shared `connect()`/`connect_run()` membership state machine used by
Groups/Pages/Events at all, and it has **no local admin/role concept**:
moderation (pin/lock a thread) is gated purely by the site-wide
`user_group < 3` (global admin/moderator) check, with no per-forum
moderators (`forums.php` trait, `get_forum_thread()`, lines 452-466). Only
the thread's own author (or a global admin/mod) can edit/delete it
(`manage_thread`); only global admin/mod can pin/lock (`moderate_thread`).

## 2. `forums.php` dispatch map (single file, view-based routing)

Verified sub-views, all inside the one file via `switch ($_GET['view'])`:

- `''` (root) — top-level forum/section tree + recent threads + online users
  + aggregate stats (threads/replies/users counts) + optional RSS feed.
- `recent` — flat recent-threads list across all forums.
- `forum` — a single forum/section's thread list (+ its child forums' last
  posts).
- `thread` — a single thread with paginated replies, suggested threads,
  poster list, viewer's reaction state, and a reply-page navigator (jumps to
  the page containing a specific `reply` id).
- `new-thread` / `edit-thread` — composer views.
- `new-reply` / `edit-reply` — reply composer views.
- `my-threads` / `my-replies` — per-viewer history.
- `search` / `search-results` — search UI + results (delegates to
  `search_forums($query, $type, $forum, $recursive)`).
- A separate top-level `rss` branch (checked *before* the login gate, since
  RSS must work for anonymous/external readers) streams a feed via
  `get_forums_feed()`.

So the brief's hypothesis is confirmed exactly: **one file, dispatched
entirely by `$_GET` params**, with thread and reply CRUD both living inside
it (and inside the trait) rather than in separate controller files.

## 3. Data model

- **`forums`** (`install.php:949`) — `forum_id`, **`forum_section`**
  (self-referencing parent id; `0` = top-level section), `forum_name`,
  `forum_description`, `forum_color`/`forum_icon` (presentation),
  `forum_order` (manual sort), and denormalized `forum_threads`/
  `forum_replies` counters. The tree is built recursively by
  `get_child_forums()` (top-down) and `get_forums($node_id, $reverse=true)`
  (bottom-up, for breadcrumbs) — an adjacency-list tree, not nested-set or
  materialized-path. A node whose `forum_section == 0` is a **section
  header**, not a postable forum — `post_forum_thread()` explicitly refuses
  posting into a section (`forums.php` trait line 500:
  `"You can't add a thread to a main section"`).
- **`forums_threads`** (`install.php:1004`) — `thread_id`, `forum_id`,
  `user_id`, `title`, `text`, `replies` (denormalized count), `views`
  (incremented on each `get_forum_thread($id, $update_views=true)` call),
  seven `reaction_<type>_count` columns (see §4), `time`, and (used by
  `update_forum_thread_status()`) `is_pinned`/`is_locked` flags.
- **`forums_replies`** (`install.php:982`) — `reply_id`, `thread_id`,
  `user_id`, **`reply_to_id`** (nullable self-reference — replies can quote/
  reply-to another reply within the same thread, surfaced as
  `reply['reply_to']` via `get_forum_replies_quotes()`), `text`, the same
  seven `reaction_<type>_count` columns, `time`.
- **`forums_likes`** (`install.php:967`) — **misnomer**: this is not a
  binary like, it's a full Facebook-style reaction table:
  `(id, user_id, node_id, node_type enum('thread','reply'), reaction
  varchar(32) default 'like', time)`. `react_forum_post($handle, $id,
  $reaction)` validates `$reaction` against
  `['like','love','haha','yay','wow','sad','angry']` (same reaction set used
  elsewhere in Sngine for post reactions) and enforces one reaction per
  (user, node) — switching reaction type deletes the old row and its counter
  decrement before inserting the new one (`forums.php` trait, lines
  1268-1335). This single polymorphic table (keyed by `node_type` + `node_id`)
  covers both threads and replies — it is the one place in the Forums
  vertical that *does* use a polymorphic pattern, in contrast to the rest of
  the schema's one-table-per-concept style.

## 4. Permissions model

Deliberately flat and simple compared to Groups/Pages/Events:

- **`can_use_forums`** — a single site-wide package/role permission gating
  thread/reply creation, editing and deletion (checked at the top of
  `post_forum_thread()`, `edit_forum_thread()`, `delete_forum_thread()`,
  `post_forum_reply()`, etc.) — there is no forum-specific permission
  beyond this.
- **Thread-level**: `manage_thread` = author OR global admin/mod.
  `moderate_thread` = global admin/mod only (gates `pin`/`unpin`/`lock`/
  `unlock` via `update_forum_thread_status()`).
- **Reply-level**: `manage_reply` = author OR global admin/mod
  (`parse_forum_replies()`, lines ~726-735). No separate moderate-reply
  action beyond delete.
- **Locking**: a locked thread presumably blocks new replies — enforced via
  `can_reply_forum_thread($thread)` (referenced at trait line 893; gates the
  reply composer/submission), independent from `manage_thread`.
- There is **no forum-level access control** (no "private forum visible to
  group X") in this version — every forum/thread/reply is visible to anyone
  who passes the top-level `user_access()`/`system_public` gate in
  `forums.php`.

## 5. Notable behaviors

- **RSS feeds** are a first-class, cacheable, anonymous-accessible feature
  at three granularities: whole site, a single forum (non-section only), and
  a single thread — gated by `forums_rss_enabled`.
- **Reply pagination is reply-id-based, not purely page-number-based**: when
  a URL carries `?reply=<id>`, the server computes which page that reply
  falls on via `get_forum_reply_page()`/`get_forum_reply_position()` so a
  deep link to a specific reply still lands on the correct page.
- **Live-update support**: `get_forum_thread_updates($thread, $last_reply_id,
  ...)` and `get_forum_thread_last_reply_id()` suggest a polling/long-poll
  mechanism for "new replies since you started reading" banners.
- **Suggested threads** and **thread posters list** (`get_forum_suggested_threads`,
  `get_forum_thread_posters`) are thread-detail-page sidebars, same
  "engagement surface" pattern used elsewhere in Sngine (e.g. Groups'
  "subscribers" sidebar).
- **Search** (`search_forums($query, $type, $forum, $recursive)`) supports
  scoping to one forum and optionally recursing into its child forums —
  the `$type` parameter (seen passed through from `forums.php:283`)
  presumably selects thread-only vs reply-only vs both, though the exact
  enum wasn't exhaustively traced in this pass (flagged as an assumption,
  not verified against the trait body in full).
- **Online users widget** (`get_forum_online_users()`) — forums-specific
  "who's browsing" list, separate from the site-wide online/last-seen
  system, gated by `forums_online_enabled`.

## 6. Security observations

- Same parametrized-query discipline as the other three verticals.
- HTML sanitization is explicit and conditional: thread/reply text goes
  through `HTMLPurifier` **unless** `system['html_richtext_enabled']` is on,
  in which case raw text is stored as-is (`post_forum_thread()`,
  `forums.php` trait lines 514-520) — this is a meaningful trust boundary:
  enabling "rich text" site-wide appears to bypass purification entirely
  rather than purifying with a richer allowed-tag set, which is worth
  flagging as a potential stored-XSS risk surface if `html_richtext_enabled`
  is ever turned on with untrusted authors.
- Reaction/like endpoints check `blocked($post['user_id'])` before allowing
  a reaction (`get_forum_reaction_post()`, line ~1385) — a blocked-user
  content-interaction guard consistently applied, good practice worth
  keeping.
- Delete cascades for a forum (and its child forums) manually delete
  `forums_likes`/`forums_replies`/`forums_threads` in the right order inside
  `delete_forum()`/`delete_child_forums()` — there's no `ON DELETE CASCADE`
  at the DB level for any of these relationships; all referential integrity
  is enforced in PHP. A direct DB-level delete of a `forums` row would leave
  orphaned threads/replies/reactions.

## 7. Laravel-equivalent design recommendation

Forums should be built as a **standalone, self-contained module** — resist
any temptation to unify it with the Groups/Pages/Events "community" layer,
since Sngine's own design deliberately keeps it separate (no local roles, no
membership, no privacy levels, pure site-wide moderation). Recommended
shape:

- `Forum` (self-referencing `parent_id`, nullable, replacing
  `forum_section`) using a proper nested-set or `kalnoy/nestedset`-style
  package instead of hand-rolled recursive tree walks, since Sngine's
  `get_child_forums()`/`get_forums($reverse)` recursion is O(depth) queries
  per call and would benefit from a single indexed read.
- `ForumThread` + `ForumReply` (keep `reply_to_id` self-reference for
  quoting) with real DB-level cascading deletes (`onDelete('cascade')`)
  instead of Sngine's manual multi-statement delete choreography — this
  removes a whole class of "forgot to clean up an orphan" bugs.
- Reuse the **same polymorphic `Reaction` model** across Forums, Posts (and
  any future reactable content) rather than Sngine's pattern of duplicating
  seven `reaction_<type>_count` columns on every reactable table — Sngine's
  own `forums_likes` table is already evidence this pattern generalizes
  cleanly (`node_type` + `node_id` + `reaction`); carry that generalization
  one step further and drop the redundant per-row counter columns in favor
  of `withCount()`/cached aggregates, or an observer-maintained single
  `reactions_count` JSON/columns-per-type if read performance demands it.
- Keep moderation flat and site-wide (`can_use_forums`, global admin/mod
  pin/lock) as Sngine does — introducing per-forum moderators would be a
  genuine new feature, not a port, so scope it as a future enhancement
  rather than assuming parity.
- Make the purification path non-optional (always purify, with a
  richer-but-still-sandboxed allowed-tag profile for "rich text" mode)
  rather than carrying forward Sngine's full-bypass-when-richtext-enabled
  behavior.
