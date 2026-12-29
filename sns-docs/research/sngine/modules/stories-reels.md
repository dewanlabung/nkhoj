# Sngine v5.1 — Stories Lifecycle and Reels (Short-Video Post Subtype)

Scope: `sngine/sngine` only. Verified against source via a dedicated read-only research pass over the Stories trait files, cross-checked with a second pass over `includes/traits/reels.php`; prose description with `file:line` pointers, no large verbatim code blocks. All paths relative to `C:\Users\dewan\OneDrive\Desktop\sngine\sngine\` unless shown absolute.

**Headline finding:** Stories genuinely expire 24 hours after creation — confirmed by a stored `expires_at = created_time + 86400s` column computed at write time, enforced everywhere as a read-time visibility filter, and physically purged by a locked, batched **cron job**, not a point-in-time `WHERE created_time > NOW() - INTERVAL 24 HOUR` filter. Reels are a true post subtype (`posts.post_type = 'reel'`) with their own video-source table (`posts_reels`), not a stories feature and not a specialization of the generic `video` post type.

Primary files:
- `includes/traits/stories.php` (1,050 lines) — story CRUD, expiry, views, reactions, replies hook, polls, repost/archive.
- `includes/traits/stories_audience.php` (112 lines) — close-friends / hidden-from audience lists.
- `includes/traits/stories_highlights.php` (194 lines) — highlights (pinning past stories past their expiry).
- `includes/traits/stories_music.php` (303 lines) — library + iTunes-backed music catalog for stories.
- `includes/traits/chat.php:977-989,1320` — story replies, implemented as direct chat messages.
- `cronjob.php:130-134` — periodic trigger for expiry cleanup.
- `includes/ajax/admin/tools.php:280-287` — manual admin expiry purge.
- `includes/ajax/admin/settings.php:1919,1940` — admin feature-flag wiring.
- `install.php:3358-3483` — authoritative DDL for all 8 stories tables plus `sneak_peaks` (`3212-3218`) and `stickers` (`3321-3324`).
- `includes/traits/reels.php` (288 lines) + `reels.php` (page controller, 81 lines) — reels feed, view tracking, locking.

---

## 1. Stories data model and content types

`stories` table (DDL `install.php:3358-3382`): `story_id, user_id, origin_id, type ENUM('photo','video','text'), source, thumbnail, background, filter, drawing, layers (JSON), duration, music_id, music_start, privacy ENUM('public','friends','close_friends'), is_ads, highlighted, views_count, reactions_count, replies_count, poll_votes_1, poll_votes_2, time, expires_at`.

- **Three content types**, validated in `post_story()` (`stories.php:31-34`): `photo`, `video`, `text`. Text stories require admin flag `stories_text_enabled` (`35-37`); video requires per-user `can_upload_videos` (`46-48`).
- Text stories use one of 8 fixed `background` gradient presets (`53`), can carry a `drawing` overlay image, and have a forced minimum `duration` (1s, or 15s if music is attached, `62`); video stories keep their own clip length (`duration=0` sentinel).
- Photo/video stories can carry one of 8 fixed `filter` presets (`54`).
- **`layers`** is a JSON array, capped at 30 items (`filter_story_layers()`, `107-210`), covering: `text` (sanitized color/background/font/alignment), `emoji`, `sticker` (looked up in the `stickers` table), `mention` (@user, max 5, validated against `users` + blocklist), `link` (one per story, URL-validated + censored-domain checked), `poll` (one per story, exactly 2 options, gated by `stories_polls_enabled`), `music` (visual badge only, requires an already-resolved `music_id`).
- **`origin_id`** links a repost (`repost_story()`) back to its archived original, so `delete_story_data()` only deletes the underlying media file once no row (original or repost) still references it (`687-695`).
- **`is_ads`** lets admins post promoted stories that bypass normal audience/privacy rules (`can_view_story()`, `502-504`) and get pinned to the front of every user's story rail (`get_stories()`, `265-269,334-336`).

## 2. The 24-hour expiry mechanism — confirmed mechanism

Two layers work together; neither alone would be a complete description:

1. **Stored, write-time-computed expiry column.** `post_story()`: `$expires_at = date('Y-m-d H:i:s', strtotime($date) + 86400);` (`stories.php:63`), persisted to `stories.expires_at` on insert (`65-81`). `repost_story()` recomputes the same `+86400` at repost time (`814`) — a reposted story gets a fresh 24-hour window, it does not inherit the original's expiry.
2. **Read-time visibility filtering against that column** (not against `created_time`) everywhere a story is considered "active": `get_stories()` (`263,266,275,282`), `get_user_stories()` (`370`), `get_story()` (`478`, `strtotime(expires_at) <= strtotime(now)`), `get_story_preview()` (`536`), `get_profile_stories()` (`864`), `get_active_stories()` (`967,983-985`). The **archive** view (`get_stories_archive()`, `838`) is literally defined as `expires_at <= now`.
3. **Physical deletion via a locked, batched cron job**, not lazy-on-read. `cronjob.php:130-134` calls `clean_expired_stories()` on every tick when `stories_enabled`. `clean_expired_stories()` (`stories.php:890-913`):
   - If admin setting `stories_archive_enabled` is on, it returns immediately without deleting anything (`894-896`) — expired stories are kept forever as archive rows (browsable, repostable), hidden from "active" views purely by the `expires_at` filter in point 2.
   - Otherwise: takes a MySQL named lock (`GET_LOCK('sngine_stories_cleanup', 0)`, `897`), batch-deletes 200 rows at a time via `delete_story_data()` (`904-909`) for up to 15 seconds per run, releases the lock in a `finally` (`910-912`), and **explicitly excludes highlighted stories** (`WHERE highlighted='0' AND expires_at <= ...`, `904`).
4. **Manual/admin path**: `delete_expired_stories($include_highlighted = false)` (`922-936`), invoked from `includes/ajax/admin/tools.php:282,286`, runs the same batched delete on demand, optionally including highlighted stories.

**Conclusion: confirmed, not denied.** Sngine does not compute "is this within 24 hours of now" at query time from `created_time`; it stores an absolute `expires_at` at creation, filters on that stored value everywhere for visibility, and relies on an admin-togglable, lock-guarded, time-budgeted cron sweep to actually remove expired rows and their media files.

## 3. Audience and privacy control (`stories_audience.php`)

Table `stories_audience` (DDL `install.php` region near stories tables): `id, user_id, target_id, type ENUM('close','hidden')`. Semantics: "`user_id` (the list owner) has flagged `target_id` (another user) as close or hidden" — **not** "target_id's stories are visible to user_id." Two independent lists, each capped at 500 entries (`add_story_audience()`, `92-95`):

- **`close`** — a "close friends" list. When a story's `privacy = 'close_friends'`, only users on the author's `close` list (plus the author) can view it (`can_view_story()`, `515`; cross-checked via `get_story_audience_flags()`, `23-36`). Sngine's equivalent of Instagram Close Friends.
- **`hidden`** — an exclude list. Even for `public`/`friends` stories, anyone the author has put on their `hidden` list never sees their stories at all — checked first in `can_view_story()` (`506-508`) and in the story-rail builder `get_stories()` (`289-294`) and `get_stories_rings()` (`1028`).
- CRUD: `get_story_audience()` (`59-72`), `add_story_audience()` — validates target exists/isn't self/isn't blocked, then `INSERT IGNORE` (`82-97`), `remove_story_audience()` (`107-111`), `get_story_audience_authors($type)` — reverse lookup, "who has flagged me" (`45-50`).
- Cleaned up on account deletion in both directions (`WHERE user_id = X OR target_id = X`, `stories.php:729`).

**Privilege-escalation note (intentional, not a bug, but worth deciding explicitly in a port):** staff bypass the audience check entirely. `can_view_story()` short-circuits to `true` for `user_group < 3` before any audience/privacy check runs (`496-497`), and `get_stories()` only fetches the `hidden` list when the viewer's `user_group >= 3` (`289`) — i.e. admins/moderators can see close-friends-only and explicitly-hidden-from-them stories. The ordinary blocked-user check (`$this->blocked()`) is applied consistently for everyone, including staff.

## 4. Highlights — pinning, not permanent copying (`stories_highlights*.php`)

Tables: `stories_highlights(highlight_id, user_id, title, cover_story_id, time)` and `stories_highlights_items(id, highlight_id, story_id)` — a pure join table, **no media duplication**.

- `create_stories_highlight()`/`toggle_stories_highlight()` (`stories_highlights.php:94-138`) link an existing `story_id` (ownership checked via `check_my_story()`, `76-84`) into a highlight. Limits: 50 highlights/user, 100 stories/highlight.
- Toggling membership calls `refresh_story_highlighted($story_id)` (`188-193`), which sets `stories.highlighted = 1` if the story belongs to **any** highlight, else `0` — exactly the flag the expiry cron excludes.
- **Effect on lifecycle, precisely stated**: adding a story to a highlight does not copy anything — same row, same `story_id`, same uploaded file. It only flips `highlighted = 1`, which exempts the row from the cron sweep and from `delete_expired_stories()`'s normal (non-`include_highlighted`) pass. The `expires_at` timestamp itself still elapses and is untouched, but `get_story()` has an explicit `!$story['highlighted']` escape clause (`478`) bypassing the expiry check, and `get_user_stories($highlight=...)` fetches highlight contents by joining `stories_highlights_items` directly, ignoring `expires_at` entirely (`368`). So "highlighting" = "pin this row so cron never deletes it and let reads bypass the 24h gate," not "snapshot a permanent copy."
- Removing the last item from a highlight auto-deletes the (now-empty) highlight (`refresh_stories_highlight()`, `170-179`) and resets `highlighted` back to `0`, making the story eligible for expiry/deletion again on the next cron pass.
- Deleting the underlying story cascades: removes its `stories_highlights_items` rows and refreshes affected highlights' covers (`stories.php:702-709`).

## 5. Music attachment (`stories_music.php`)

Table `stories_music`: `music_id, provider ENUM('library','itunes'), provider_id, title, artist, cover, source, url, uses, enabled, time, updated_at`.

- Two providers: an admin-curated `library` of locally uploaded tracks (enable/disable per track), and a live `itunes` lookup. `resolve_story_music()` (`127-167`) validates at post time — `library` tracks must exist and be enabled; `itunes` tracks either reuse a cached row by `provider_id` or call the public iTunes Lookup API (`itunes_lookup()`, `271-302`) over HTTPS with an allow-list check (`apple.com`/`mzstatic.com`) on the returned URLs, then cache locally via `INSERT ... ON DUPLICATE KEY UPDATE`.
- Only the **30-second iTunes preview clip** is ever stored/played — Sngine does not host full copyrighted tracks, consistent with licensing limits; `url` is a deep link to the track on Apple's own service.
- `get_stories_music()` (`24-72`) powers the picker: "trending" (by `uses`), `library` tab, library-only search, merged with a Redis-cached (6h, with a 10-minute failure-backoff) "iTunes charts" call (`get_itunes_charts()`, `206-262`).
- `refresh_story_music()` (`176-198`) re-fetches an iTunes track's preview URL at most hourly, since Apple's CDN URLs rotate.
- **Dead column found**: `music_start` is defined in the schema (`install.php:3371`) but has **no PHP reference anywhere in `includes/`** — a reserved "start playback at N seconds" field that isn't wired into any backend logic in this version.
- `uses` increments on every post/repost attaching that track, driving the "trending" sort.

## 6. Views tracking and de-duplication

Table `stories_views (view_id, story_id, user_id, time)`. `view_story()` (`552-566`): the author viewing their own story is a no-op (`559-561`); otherwise `INSERT IGNORE INTO stories_views (...)` — de-duplication is `(story_id, user_id)` at the DB level (implied by `INSERT IGNORE` + checking `$db->affected_rows > 0` to decide whether to bump `stories.views_count`, `563`). "Seen" state for the story rail is computed by checking membership against each author's latest story id (`get_stories()`, `296-301`; `get_stories_rings()`, `1036-1043`). The viewer list (`get_story_viewers()`, `627-653`) is author/admin-only, paginated newest-first, joined with each viewer's reaction if any.

## 7. Reactions and replies

- **Reactions** (`stories_reactions`: `id, story_id, user_id, reaction, time`) — one per viewer per story, enforced in app logic (no confirmed DB unique constraint in this pass). `react_story()` (`576-596`) is gated by `stories_reactions_enabled` and a valid reaction key from `$system['reactions_enabled']` (the same config table described in `posts-content-types.md` §6); it implicitly calls `view_story()` (a reaction counts as a view), clears any prior reaction, inserts the new one, bumps `stories.reactions_count`, and notifies the author. `unreact_story()` (`605-617`) deletes the row and decrements the counter (floored at 0).
- **Replies are chat messages, not a dedicated stories table.** Confirmed in `includes/traits/chat.php:977-989`: when `send_message()` carries a `story_id`, it validates the story is still live, forces the message into a 1:1 DM to the story's author (overriding any other conversation target), and increments `stories.replies_count` (`chat.php:1320`). Gated by both `$system['chat_enabled']` and `$system['stories_replies_enabled']` (checked in `stories.php:425` and `chat.php:979`) plus the recipient's chat-privacy settings (`check_recipients_chat_privacy()`, `stories.php:426-431`).

## 8. Polls embedded in stories

Two denormalized counters, `poll_votes_1`/`poll_votes_2`, directly on `stories` — story polls are **hard-limited to exactly 2 options** (`filter_story_layers()`'s `poll` case rejects any other count, `184-194`), gated by `stories_polls_enabled`.

`vote_story()` (`740-769`): validates a poll layer actually exists in the story (via a `str_contains(json, '"type":"poll"')` substring check — a brittle validation strategy, see §10), rejects the author voting on their own poll, requires `option ∈ {1,2}`. First vote: `INSERT IGNORE` into `stories_polls_votes (id, story_id, user_id, option, time)` plus a matching counter increment and a `vote` notification. Changing a vote: an `UPDATE` plus a compensating `+1`/`-1` pair on the two counters in one query (`756`). Votes cascade-delete with the story or the user.

## 9. What `sneak_peaks` actually is — confirmed unrelated to Stories

`sneak_peaks` (`id, user_id, node_id, node_type, time`, `install.php:3212-3218`) is **not** a Stories feature. No live reference exists anywhere in current `includes/traits/*`; the only live reference is as one entry in the admin's "truncate all tables" reset list (`includes/ajax/admin/reset.php`), confirming the table still exists in schema but is dormant in current code. Its documented purpose, recovered from the legacy pre-refactor class (`Updates/Update 4.0.5 to 4.0.6/.../class-user.php:18741-18769`, functions `has_sneak_peak()`/`sneak_peak()`), is a **monetization/paywall feature**: recording that a user already received a one-time free "sneak peek" at a paid/locked node (post or profile) before being asked to pay/subscribe — analogous to "read your first article free." It has no relationship to the Stories data model and should not be referenced when designing the stories domain.

## 10. Security and validation observations

- **Robust patterns already in place, worth preserving**: strict allow-lists for every enum-like field (`type`, `privacy`, `background`, `filter`, text `font`/`align`, music `style`); upload-source validation before persisting any file reference; `strip_tags`/length caps on free-text layers; URL layers re-validated with `filter_var(FILTER_VALIDATE_URL)` **and** a censored-domain check; mention layers cross-checked against the block list so a blocked relationship can't be used to force a mention.
- **Staff audience bypass** (§3) — an intentional admin-visibility design, but one that should be an explicit, audited capability in a rewrite rather than an implicit `user_group < 3` short-circuit buried in the view-check function.
- **Poll-existence check is a JSON substring match, not a structural validation** (`stories.php:748`) — functionally adequate today because `filter_story_layers()` already guarantees well-formed layers at write time, but brittle if layers are ever edited out-of-band or the JSON shape changes.
- **No explicit transaction around insert+counter-increment pairs** for views/votes/reactions — MySQL's single-statement atomicity covers the common case, but a crash between a vote insert and its counter update leaves denormalized counts slightly inconsistent with no automatic self-healing.
- **Sensible, config-driven limits worth replicating as validation rules rather than hardcoding**: 30 layers/story, 5 mentions/story, 500 audience-list entries/list, 50 highlights/user, 100 stories/highlight, exactly 2 poll options.

## 11. Reels — a post subtype, not a Stories feature

Reels are documented in full type-dispatch terms in `posts-content-types.md` §1 (`post_type = 'reel'`); this section covers the reel-specific mechanics not generic to the posts model.

- **Storage**: `posts_reels` is its **own** table — `reel_id`, `views`, `thumbnail`, and per-resolution video source columns `source_240p` … `source_2160p` (confirmed via delete-cascade cleanup in `posts.php`). This is independent of `posts_videos` (the table backing ordinary `post_type='video'`/`'combo'` posts) — a reel is not a specialization of a generic video post, it has a parallel, separate storage path.
- **Listing** (`get_reels()`, `reels.php:26-115`): a profile/page/group/event's reels, filtered by privacy/approval/schedule, strictly ordered `reel_id DESC` with cursor pagination — plain reverse-chronological, no ranking.
- **Feed** (`get_reels_feed()`, `124-205`) — the "for_you"/"following" tabs:
  - `following`: reuses the exact same `newsfeed_sources_clause('default')` as the regular newsfeed (friends/followings/liked-pages/approved-groups-and-events posts), documented in `modules/newsfeed-engine.md`.
  - `for_you` (logged in): that same sources clause **OR** any public post (`139-140`) — i.e. the follow-graph feed unioned with all public reels, not a separate recommendation corpus.
  - Both tabs share identical exclusion filters: hidden posts, banned authors, still-processing (transcoding) posts, approval gate, spam-visibility, schedule gate, an explicit `exclude` id for a pinned reel.
  - **No engagement-based ranking exists.** The query is always `ORDER BY posts_reels.reel_id DESC` (`170`) — views/reactions/comments/completion rate play no role in selection or ordering. The only "discovery" behavior is `shuffle($reels)` applied to the already-selected batch **only** for `for_you` (`199-201`), which randomizes display order within a fetched page without affecting which reels are selected or the pagination cursor (computed before the shuffle, `175-176,203`).
  - Locked reels (payment/subscription/pro-package/age gated, `reel_locked()`, `214-217`) are filtered out post-fetch, retrying up to 3 rounds to backfill a full page.
  - A `light` mode (`133,177-181`) skips full `get_post()` hydration, returning raw rows + formatted view count — used for lightweight prefetch/preview lists.
- **View tracking is a separate, lighter-weight mechanism from the generic `posts_views` system** (`posts-content-types.md` §8): `count_reel_view()` (`226-245`) does a simple Redis `SETNX` with a 24h TTL dedup key, falling back to a capped (200-entry) `$_SESSION` array when Redis is unavailable — no `posts_views` row, no admin-configurable mode, no transactional DB fallback. A successful dedup increments `posts_reels.views` via the shared `update_media_views('reel', $reel_id)` helper (also used for `video`/`audio` media-view counters). Invoked from `includes/ajax/posts/reel.php:57`.
- **Count mirror**: `get_reels_count()` (`255-287`) applies the same per-scope filters for a `COUNT(*)`.

## 12. What could be improved

- **Reels' feed has no ranking signal at all** — "for_you" is functionally "public reels in reverse-chronological order, shuffled within the fetched page." A real discovery surface (the product category this most directly competes with, e.g. TikTok/Instagram Reels) would need at minimum a recency-decayed engagement score; the shuffle-only approach gives an illusion of variety without surfacing better content.
- **Reels' view-tracking durability is meaningfully weaker than posts'**: Redis-only dedup with a session-array fallback and no DB-transaction path means a Redis outage silently degrades accuracy (session-array dedup is per-browser-session, not per-account, and caps at 200 entries) rather than falling back to the robust transactional path `post_views.php` already has for ordinary posts. Unifying reel views onto the same `post_views.php` subsystem (passing `node_type='reel'`) would remove this inconsistency for free.
- **Poll-in-story validation by JSON substring match** (§10) is a latent correctness risk if layers are ever mutated by anything other than `filter_story_layers()`.
- **The staff-bypass-everything privacy rule is implicit** in a boolean short-circuit rather than a named, audited permission — a rewrite should make "staff can view any story regardless of audience" an explicit, logged capability check, not an incidental consequence of the `user_group` comparison used for the *post-privacy* system in general.
- **`music_start` is a half-finished feature** (schema column, zero backend wiring) — a small cleanup item: either wire it up or drop it before porting the schema forward.

## 13. Laravel equivalent — recommendation

**Recommendation: model stories as a genuinely time-boxed resource with a scheduled expiry job, not a query-time filter; model reels as a `Post` subtype sharing the posts-content-types.md polymorphic design, not a separate feature.**

- `stories` table: keep `expires_at` as a real, indexed, nullable-until-set timestamp column — this part of Sngine's design is already correct and should be kept, including computing it at creation (`created_at->addHours(24)`), not deriving "active" from `created_at` at query time. Add a composite index on `(user_id, expires_at)` for the common "my active stories" query.
- Expiry cleanup: a Laravel scheduled job (`schedule->call(...)->everyMinute()` or a queued job dispatched from the schedule) replacing the raw `GET_LOCK` cron pattern with Laravel's own `withoutOverlapping()` + a cache lock (`Cache::lock('stories:cleanup')->block(...)`) — same guarantee (no concurrent sweepers), idiomatic Laravel primitive instead of a hand-rolled MySQL named lock. Keep the "archive mode" admin toggle as a config flag that short-circuits the job entirely when enabled.
- Highlights: keep the "pin, don't copy" design — a `story_highlight_story` pivot table plus a `highlighted_at`/boolean on `stories`, and have the cleanup job's query simply exclude highlighted rows, exactly as today. This is a sound design already; no change needed beyond the ORM translation.
- Audience (`close`/`hidden`): a single `story_audiences` table with `owner_id, target_id, type` and a Laravel policy (`StoryPolicy::view`) that encodes, in one place and with an explicit test suite, the full precedence order: blocked → staff-bypass (make this an explicit `Gate::allows('view-any-story')` check, not an inline `user_group` comparison) → hidden-list → close-friends-list → base privacy. Centralizing this in a policy class directly addresses §10's "implicit staff bypass" finding.
- Reactions/replies: reuse the same polymorphic `reactions` table recommended in `posts-content-types.md` §13 for stories (`reactable_type = Story::class`); keep "a reply to a story is a DM" as-is — it's a reasonable product decision, just route it through a `StoryReplyAction` that both sends the chat message and increments the counter atomically in one DB transaction (fixing §10's no-transaction note).
- Reels: **do not create a separate `Reel` top-level entity.** Give `Post` a `reel` relation (`hasOne(PostReel::class)`) exactly like `poll`/`funding`/etc. in `posts-content-types.md`, store per-resolution source paths as a JSON column or a `post_reel_sources` child table (one row per resolution) rather than six fixed `source_240p`…`source_2160p` columns — this scales better if new resolutions are added later. Route reel views through the same `PostView` service used for ordinary posts (closing the durability gap in §12) instead of a bespoke Redis-only counter. If product wants real reel ranking, add it as a dedicated `ReelRankingService` (recency decay + engagement score) rather than hand-rolling it into the feed query, so it can be iterated on and A/B tested independently of the base feed query builder.

---

## Research provenance

Findings in this document were synthesized from two independent read-only research passes over the live source tree (no files modified):
1. Stories core, audience, highlights, music, cron/admin expiry wiring, `sneak_peaks` cross-reference — `includes/traits/{stories,stories_audience,stories_highlights,stories_music}.php`, `includes/traits/chat.php:977-989,1320`, `cronjob.php:130-134`, `includes/ajax/admin/{tools,settings}.php`, `install.php:3212-3483`, and the legacy `Updates/Update 4.0.5 to 4.0.6/.../class-user.php` for the dormant `sneak_peaks` functions.
2. Reels feed/view mechanics and the `posts_reels` vs. `posts_videos` distinction — `includes/traits/reels.php`, `reels.php`, cross-checked against `includes/traits/posts.php` delete-cascade code for the `posts_reels` column list.

Cross-checked against this repository's existing `modules/newsfeed-engine.md` for the shared `newsfeed_sources_clause()` reused by the reels "following" tab.
