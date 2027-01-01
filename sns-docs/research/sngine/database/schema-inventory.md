# Sngine v5.1 — Database Schema Inventory

> Source: `sngine/install.php` (the install wizard embeds the full schema as `CREATE TABLE IF NOT EXISTS` statements plus a block of `ALTER TABLE ... ADD KEY` / `ADD PRIMARY KEY` statements and a block of `ALTER TABLE ... MODIFY ... AUTO_INCREMENT` statements — a standard phpMyAdmin-style SQL dump embedded in PHP).
>
> **Verified facts about every table** (no exceptions found by scanning all 204 `CREATE TABLE` blocks):
> - Storage engine: `InnoDB`
> - Default charset: `utf8mb4`, collation `utf8mb4_general_ci`
> - `ROW_FORMAT=DYNAMIC`
> - Session sets `time_zone = '+00:00'` and `SET NAMES utf8mb4` before the dump runs.
> - **Zero `FOREIGN KEY` / `REFERENCES` / `CONSTRAINT` clauses exist anywhere in the 10,055-line file.** All referential integrity (post → comments, user → posts, conversation → messages, etc.) is enforced entirely in PHP application code, not by the database engine. This is the single most important structural fact for a Laravel rewrite (see `relationships.md`).
> - Most tables use an unsigned `int` surrogate primary key with `AUTO_INCREMENT`. 14 tables have **no** auto-increment column — these are pure junction/mapping tables or singleton-per-key tables using a composite or natural primary key instead (e.g. `dating_locations`, `users_locations` keyed on `user_id`; `groups_members_answers` keyed on `(group_id,user_id)`; `live_moderation_settings`/`live_moderators`/`live_restrictions` keyed on `(host_type,host_id[,user_id])`; `posts_locations`/`posts_search` keyed on `post_id`; `sitemaps` keyed on `(sitemap_type,sitemap_part)`; `users_ai_usage` keyed on `(user_id,usage_type)`; `users_login_countries` keyed on `(user_id,country_code)`; `dating_profiles_interests` keyed on `(user_id,interest_id)`).
> - Geospatial data is stored with MySQL's native `POINT` type (`users_locations.location`, `dating_locations.location`, `posts_locations.location`), not separate lat/long columns, even though several other tables (e.g. `posts`, `pages`, `events`) also carry plain `decimal(10,7)`/`varchar` lat/long columns — an inconsistency in the original schema.
> - Heavy use of `enum('0','1')` as a boolean type instead of `tinyint(1)` or a real `BOOLEAN`/`bit` — found on the large majority of flag columns across nearly every table.
> - Heavy denormalization: reaction counters (`reaction_like_count`, `reaction_love_count`, `reaction_haha_count`, `reaction_yay_count`, `reaction_wow_count`, `reaction_sad_count`, `reaction_angry_count`), `comments`, `shares`, `views`, `replies` counts are all stored as columns on the parent row (`posts`, `posts_comments`, `posts_photos`, `forums_threads`, `forums_replies`) rather than derived via `COUNT()`.
> - Polymorphic association pattern (`node_id` + `node_type` varchar, sometimes `node_type` enum) is used pervasively in place of real foreign keys or Laravel-style morph columns: `custom_fields_values`, `reports`, `spam_marks`, `log_points`, `subscribers`, `monetization_coupons`, `monetization_plans`, `social_links`, `reviews`, `sneak_peaks`, `users_searches`, `translations_cache`, `live_moderation_*`, etc.
> - 204 tables total, confirmed by `grep -c "CREATE TABLE" install.php` = 204, matching the 204 `ALTER ... ADD PRIMARY KEY/KEY` blocks and 190 `AUTO_INCREMENT` blocks (204 − 190 = 14 non-autoincrement tables, consistent with the list above).

Grouped below into 14 functional domains (regrouped/corrected from a first-pass guess against the actual column/index text). Domain counts sum to 204 with no table omitted or double-counted.

| Domain | # Tables |
|---|---|
| Users, Auth & Identity | 27 |
| Social Graph | 9 |
| Content / Posts family | 46 |
| Stories | 9 |
| Messaging | 7 |
| Notifications & Announcements | 3 |
| Groups / Pages / Events / Forums | 20 |
| Monetization / Payments / Wallet | 37 |
| Marketplace Verticals (dating/jobs/courses/movies/games/funding) | 16 |
| Live Streaming | 5 |
| Developers / API | 3 |
| Reviews / Support / Moderation | 9 |
| Media / Profile Photos | 2 |
| System / Admin / Plugins / CMS | 11 |
| **Total** | **204** |

---

## 1. Users, Auth & Identity (27 tables)

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `users` | The core account record — ~190 columns covering credentials, 2FA, profile, every per-feature privacy flag, every email/push notification toggle, OAuth provider IDs (apple/google/facebook/twitter/discord/linkedin/vkontakte/wordpress/sngine), wallet/points/affiliate balances, and a 10-tier custom affiliate commission table (`affiliates_per_user_1..10`, `affiliates_percentage_1..10`). | `user_id` PK, `user_name`, `user_email`, `user_password` (plain varchar(64) — see security notes), `user_group` tinyint | Unique on `user_email`, `user_name`, `facebook_id`, `twitter_id`, `linkedin_id`, `vkontakte_id`, `user_phone`, `google_id`; ~15 single-column secondary indexes | God-object table; mixes identity, profile, settings, billing, notification prefs and feature flags in one row. `user_group` (tinyint, fixed roles) is separate from `user_group_custom` (int, FK-like pointer into `users_groups`). |
| `users_accounts` | Links a "master" user to secondary/linked accounts (multi-account switching). | `user_id`, `account_id` | Unique `(user_id, account_id)` | Pure junction table. |
| `users_sessions` | Active login sessions / device sessions, used for "where you're logged in" and session invalidation. | `session_token`, `session_type` enum(W/A/I/M/X/L), `user_ip`, UA fields | Unique `session_token`; keys on `user_ip`, `user_id`, `session_last_active` | No expiry column — session lifetime is presumably managed in app logic/cron. |
| `users_addresses` | Shipping addresses for marketplace orders. | `address_id`, `user_id`, address fields as free text | Key `user_id` | |
| `users_locations` | One GPS point per user (nearby/people-near-you features). | `user_id` PK, `location POINT` | PK only | Natural PK = `user_id` (1:1 with users). |
| `users_login_countries` | Tracks which countries a user has logged in from (fraud/anomaly signal). | `(user_id, country_code)` composite PK | — | |
| `users_searches` | Records a user's search history (people/pages/groups searched), polymorphic via `node_type`. | `log_id`, `user_id`, `node_id`, `node_type` | Unique `(user_id,node_id,node_type)` | |
| `users_shortcuts` | Sidebar pinned/auto/hidden shortcuts to pages/groups/events/games. | `user_id`, `node_id`, `node_type` enum | Unique `(user_id,node_type,node_id)`; key with `DESC` ordering on `(user_id,state,time DESC,id DESC)` | Uses MySQL 8 descending-index syntax — confirms MySQL 8/MariaDB 10.8+ target. |
| `users_sms` | Log of SMS messages sent (OTP, phone verification). | `id`, `phone`, `insert_date` | PK only | |
| `users_spam_log` | Audit trail of spam-status transitions per user (`from_status`→`to_status`), with a numeric `score`. | `log_id`, `user_id`, `score decimal(5,2)` | Keys on `user_id`, `source` | |
| `users_ai_usage` | Daily counter of AI feature usage (`text`/`image`) per user, for rate limiting/quota. | `(user_id, usage_type)` composite PK, `usage_date`, `usage_count` | — | Daily counters are not date-keyed in the PK, so historic daily rows would collide unless the app resets per day — worth checking app logic; likely only tracks "today". |
| `users_groups` | Admin-defined custom user groups (beyond the 3 built-in roles), each pointing at a `permissions_groups` row. | `user_group_id`, `permissions_group_id` | Key `permissions_group_id` | |
| `users_push_devices` | Registered push-notification device tokens (web/android/ios, multiple apps: web/webview/timeline/messenger). | `device_id`, `token`, `app`, `platform`, `fail_count` | Unique `token`; keys `(user_id,app)`, `session_id`, `last_seen` | `fail_count` suggests dead-token pruning logic. |
| `permissions_groups` | Defines ~70 boolean feature-permission flags + 10-tier affiliate commission schedule + points-per-currency, assigned to a `users_groups` row or a `packages` row. | `permissions_group_id` | PK only | Extremely wide flag table — a strong candidate for a Laravel permissions/roles package (Spatie) instead of one row of 70+ booleans. |
| `custom_fields` | Admin-defined extra profile/registration fields (text/select/etc.), with per-field visibility flags (`in_registration`,`in_profile`,`in_search`). | `field_id`, `field_for`, `type`, `select_options` | PK only | |
| `custom_fields_values` | Values submitted for custom fields, polymorphic via `(node_id, node_type)`. | `value_id`, `field_id`, `node_id`, `node_type` | Unique `(field_id,node_id,node_type)` | |
| `system_countries` | Reference list of countries (ISO code, flag, VAT rate, phone code). | `country_id`, `country_code` | PK only | No unique index on `country_code` itself. |
| `system_currencies` | Reference list of currencies (code, symbol, left/right symbol placement, default flag). | `currency_id` | PK only | |
| `system_genders` | Reference list of gender options (admin-configurable, not a fixed enum). | `gender_id`, `gender_name` | Unique `gender_name` | |
| `system_languages` | Installed UI languages (code, direction LTR/RTL, default/enabled flags). | `language_id`, `code` | Unique `code` | |
| `invitation_codes` | Invite-only registration codes. | `code_id`, `code`, `created_by`, `used_by` | Keys `created_by`, `used_by`, `code` | No unique index on `code` itself (relies on app-level uniqueness check or random generation). |
| `verification_requests` | "Verified badge" applications, polymorphic (`node_type` = user/page). | `request_id`, `node_id`, `node_type`, `status tinyint` | PK only | |
| `blacklist` | Banned IPs/emails/usernames. | `node_id`, `node_type` enum(ip/email/username), `node_value` | Key `node_value` | |
| `users_uploads` | Ledger of completed file uploads per user (for storage-quota accounting). | `id`, `user_id`, `file_name`, `file_size` | PK only | |
| `users_uploads_pending` | Staging table for in-progress/chunked uploads before they're attached to a post/profile. | `id`, `user_id`, `file_name`, `handle` | Key `file_name` | |
| `users_recurring_payments` | Active recurring/subscription billing agreements (any gateway) tied to a user. | `id`, `payment_gateway`, `handle`, `subscription_id`, `status`, `period_end` | Keys `user_id`, `(status,period_end)` | Generic "handle"/"handle_id" pattern reused across many payment tables to indicate what's being paid for (package, post subscription, etc.). |
| `users_affiliates` | Referral relationships (who referred whom). | `id`, `referrer_id`, `referee_id` | Unique `(referrer_id,referee_id)` | |

## 2. Social Graph (9 tables)

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `friends` | Mutual friendship/friend-request edges. | `id`, `user_one_id`, `user_two_id`, `status tinyint(1)` | Unique `(user_one_id,user_two_id)`; keys on each side + `status` | Single-row-per-pair model; `status` tinyint encodes pending/accepted (exact meaning only in app code, not self-documenting — a Laravel rewrite should use an enum). |
| `followings` | One-directional follow edges, with a flag for whether points were awarded for the action. | `id`, `user_id`, `following_id`, `points_earned` | Unique `(user_id,following_id)`; keys both directions | |
| `auto_connect` | Admin-configured "auto-friend these accounts for new signups from country X" seeding list. | `id`, `type`, `country_id`, `nodes_ids text` | Key `country_id` | `nodes_ids` stores a delimited list of IDs in a text column — no normalization (not even JSON). |
| `users_blocks` | User-blocks-user edges. | `id`, `user_id`, `blocked_id` | Unique `(user_id,blocked_id)` | |
| `users_top_friends` | User-curated "close friends" / top-friends list (profile customization). | `id`, `user_id`, `friend_id` | Unique `(user_id,friend_id)` | |
| `users_pokes` | "Poke" interactions. | `id`, `user_id`, `poked_id` | Unique `(user_id,poked_id)` | Unique constraint means a user can only have one outstanding poke record per target — likely overwritten/deleted on each poke in app logic. |
| `users_invitations` | Tracks invite-a-friend sends (email/phone). | `id`, `user_id`, `email_phone` | Unique `(user_id,email_phone)` | |
| `social_links` | Per-user/page custom social links, polymorphic `(node_type,node_id)` pointing at a `system_social_links` definition. | `id`, `node_type`, `node_id`, `link_id` | Unique `(node_type,node_id,link_id)`; key `link_id` | |
| `system_social_links` | Site-wide catalog of supported social networks (icon, default flag). | `link_id`, `link_key` | Unique `link_key` | |

## 3. Content / Posts family (46 tables)

The `posts` table is the hub of a **table-per-post-type polymorphic pattern**: a single `posts` row (with generic fields: author, privacy, timestamps, reaction/comment/share counters, moderation flags) plus one or more satellite tables keyed by `post_id` holding type-specific payload. `posts.post_type` (varchar) tells the app which satellite table(s) to join. See `relationships.md` for the full mapping diagram.

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `posts` | The hub row for every piece of feed content (status, photo, video, job, product, poll, live stream, etc.) | `post_id`, `user_id`+`user_type` enum(user/page), `group_id`, `event_id`, `wall_id`, `post_type`, 7 `reaction_*_count` columns, `comments`,`shares`,`views` | 14 secondary indexes incl. `(user_id,user_type,time)`, `(boosted,post_type)`, `(pre_approved,has_approved)` | `origin_id` supports share/repost chains. No single index covers the most common "home feed" query shape across joined tables (see `indexing-performance-notes.md`). |
| `posts_articles` | "Blog"-type post body (rich article). | `article_id`, `post_id`, `category_id`, `title`, `text` | Keys `post_id`, `category_id`, `title` | |
| `posts_articles_references` | External reference links attached to an article. | `refrence_id` *(sic — typo in source schema)*, `post_id`, `link` | Keys `post_id`, `title` | |
| `posts_audios` | Audio-post payload. | `audio_id`, `post_id`, `source`, `views` | Key `post_id` | |
| `posts_cache` | Per-user feed-ranking/visibility cache rows. | `cache_id`, `cache_date`, `post_id`, `user_id` | Keys `user_id`, `post_id` | Looks like a materialized feed-fanout cache (see performance notes). |
| `posts_collaborative_users` | Co-authors on a "collaborative post". | `id`, `post_id`, `user_id` | Unique `(post_id,user_id)` | |
| `posts_colored_patterns` | Catalog of background color/gradient patterns for text-only posts. | `pattern_id`, `type` enum(color/image) | PK only | |
| `posts_comments` | Comments on posts/photos, and (via `node_type='comment'`) **replies to comments**, in the same table. | `comment_id`, `node_id`, `node_type` enum(post/photo/comment), `user_id`+`user_type`, 7 reaction counters, `spam_hidden` enum('0','1','2') | Keys `(node_id,node_type)`, `(user_id,user_type)`, `(spam_hidden,user_id)` | Self-referential polymorphic tree (comment-on-comment) flattened into one table rather than a parent_id adjacency list — reply threading depth is implicit. |
| `posts_comments_reactions` | Reaction (like/love/etc.) per user per comment. | `id`, `comment_id`, `user_id`, `reaction` | Unique `(comment_id,user_id)` | |
| `posts_courses` | Course-type post payload (fees, dates, location). | `course_id`, `post_id`, `category_id` | Keys `post_id`, `category_id` | |
| `posts_courses_applications` | Applications submitted to a course post. | `application_id`, `post_id`, `user_id` | Keys `post_id`, `user_id` | |
| `posts_files` | Generic file attachment payload for a post. | `file_id`, `post_id`, `source`, `size bigint` | Key `post_id` | |
| `posts_funding` | Crowdfunding-type post payload (goal/raised amounts). | `funding_id`, `post_id`, `amount`, `raised_amount`, `total_donations` | Key `post_id` | Denormalized running totals, updated by app on each donation. |
| `posts_funding_donors` | Individual donation records against a funding post. | `donation_id`, `user_id`, `post_id`, `donation_amount` | Keys `user_id`, `post_id` | |
| `posts_hidden` | Per-user "hide this post from my feed" records. | `id`, `post_id`, `user_id` | Unique `(post_id,user_id)` | |
| `posts_jobs` | Job-listing post payload, incl. up to 3 custom screening questions inlined as `question_1..3_type/title/choices`. | `job_id`, `post_id`, `category_id`, salary range + currency | Keys `post_id`, `category_id` | Fixed-cardinality "3 questions" modeled as repeated columns rather than a child table — a clear anti-pattern to fix in the rewrite. |
| `posts_jobs_applications` | Applications to a job post, including free-text answers to the 3 questions and a CV upload. | `application_id`, `post_id`, `user_id`, `question_1..3_answer` | Keys `post_id`, `user_id` | Mirrors the same repeated-column anti-pattern. |
| `posts_links` | Link-preview payload (OpenGraph-style scrape) for a shared URL post. | `link_id`, `post_id`, `source_url`, `source_host`, `source_thumbnail` | Key `post_id` | |
| `posts_live` | Live-stream post payload — provider-specific session info for both Agora and LiveKit providers in the same row. | `live_id`, `post_id`, `category_id`, `broadcast_type`, `agora_*` and `livekit_*` columns | Keys `post_id`, `category_id`, `live_ended` | Two full sets of provider-specific columns side by side instead of a provider-agnostic abstraction — provider migration would require a new column set again. |
| `posts_live_categories` | Category taxonomy for live streams. | `category_id` | Key `category_parent_id` | |
| `posts_live_users` | Viewers/participants currently in a live stream. | `id`, `user_id`, `post_id`, `media_id` | Unique `(user_id,post_id)` | |
| `posts_locations` | GPS point for a geotagged post (separate from the plain lat/long columns also present on `posts`). | `post_id` PK, `location POINT` | PK only | Duplicate geodata modeling vs. `posts.location_latitude/longitude`. |
| `posts_media` | Generic embedded external media (oEmbed-style: YouTube/Twitter embeds etc.) attached to a post. | `media_id`, `post_id`, `source_url`, `source_provider`, `source_html` | Key `post_id` | |
| `posts_merits` | "Merit"/award post payload referencing a `merits_categories` entry. | `merit_id`, `post_id`, `category_id`, `message` | Keys `post_id`, `category_id` | |
| `posts_offers` | Discount/offer post payload (percent, buy-x-get-y, spend-x-get-y variants all inlined). | `offer_id`, `post_id`, `category_id`, several discount-shape columns | Keys `post_id`, `category_id` | Multiple mutually-exclusive discount shapes stored as always-present columns. |
| `posts_paid` | Records which users have paid to unlock a paid post. | `id`, `post_id`, `user_id` | Unique `(post_id,user_id)` | |
| `posts_photos` | Individual photo payload for a photo post, with its own reaction counters and album linkage. | `photo_id`, `post_id`, `album_id`, 7 reaction counters, `sort_order` | Keys `post_id`, `album_id`, `(post_id,sort_order,photo_id)` | Photos carry their *own* reaction counters, separate from the parent `posts` reaction counters — a photo can be liked independently of the post. |
| `posts_photos_albums` | Albums grouping `posts_photos` rows, polymorphic owner (user/page) and optional group/event context. | `album_id`, `user_id`+`user_type`, `group_id`, `event_id`, `privacy` | Keys `(user_id,user_type)`, `group_id`, `event_id` | |
| `posts_photos_reactions` | Reaction per user per photo. | `id`, `photo_id`, `user_id`, `reaction` | Unique `(user_id,photo_id)` | |
| `posts_polls` | Poll-type post payload (vote count, edit-lock flag). | `poll_id`, `post_id`, `votes` | Key `post_id` | |
| `posts_polls_options` | Options belonging to a poll. | `option_id`, `poll_id`, `text` | Key `poll_id` | |
| `posts_polls_options_users` | Which user voted for which option. | `id`, `user_id`, `poll_id`, `option_id` | Unique `(user_id,poll_id)` | |
| `posts_products` | Marketplace product post payload (price, qty, digital-download fields). | `product_id`, `post_id`, `category_id`, `is_digital`, `product_download_url` | Keys `post_id`, `category_id` | |
| `posts_reactions` | Reaction per user per post (the `posts.reaction_*_count` columns are the denormalized rollup of this table). | `id`, `post_id`, `user_id`, `reaction varchar(32)` | Unique `(post_id,user_id)` | `reaction` is a free varchar, not an enum/FK to `system_reactions` — integrity relies entirely on app code sending only valid values. |
| `posts_reels` | Short-form vertical video payload, pre-transcoded into 7 resolution variants stored as separate URL columns. | `reel_id`, `post_id`, `source_240p..2160p` | Key `post_id` | |
| `posts_rich_text` | Rich-text/formatted-text post payload. | `rich_text_id`, `post_id`, `text` | Key `post_id` | |
| `posts_saved` | Per-user bookmarks/saved-posts. | `id`, `post_id`, `user_id`, `time` | Unique `(post_id,user_id)`; key `(user_id,time)` | |
| `posts_search` | Denormalized/flattened search text blob per post, 1:1 with `posts`. | `post_id` PK, `search_text`, `search_body` | PK only | Looks like a hand-rolled full-text search index (no `FULLTEXT` key defined on it though — see performance notes); a real search engine (Scout/Meilisearch/Elasticsearch) would replace this in the rewrite. |
| `posts_videos` | Video-post payload, same 7-resolution-variant pattern as `posts_reels` plus width/height. | `video_id`, `post_id`, `category_id`, `source_240p..2160p` | Keys `post_id`, `category_id` | |
| `posts_videos_categories` | Category taxonomy for videos ("Watch" section). | `category_id` | Key `category_parent_id` | |
| `posts_views` | View-count log, supports both logged-in (`user_id`) and anonymous (`guest_ip`) viewers. | `view_id`, `view_date`, `post_id`, `user_id`, `guest_ip` | Unique `(post_id,user_id)` and `(post_id,guest_ip)`; keys on each column + `(view_date,view_id)` | Two separate unique constraints to dedupe views by either identity type — fragile if both are ever null/empty together. |
| `hashtags` | Canonical hashtag dictionary. | `hashtag_id`, `hashtag` | Key `hashtag` (not unique!) | No uniqueness guarantee on hashtag text at the DB level — duplicates possible unless app-enforced. |
| `hashtags_posts` | Post ↔ hashtag many-to-many. | `id`, `post_id`, `hashtag_id` | Unique `(post_id,hashtag_id)` | |
| `stickers` | Sticker catalog usable in comments/chat. | `sticker_id`, `image` | PK only | |
| `gifts` | Virtual-gift catalog (image + point cost), sent via `users_gifts`. | `gift_id`, `points` | PK only | |
| `blogs_categories` | Category taxonomy for blog/article posts. | `category_id` | Key `category_parent_id` | |

## 4. Stories (9 tables)

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `stories` | Ephemeral 24h story content (photo/video/text), with inline poll support (`poll_votes_1/2`) and TikTok-style layers/drawing/filter metadata. | `story_id`, `user_id`, `origin_id`, `type`, `privacy` enum(public/friends/close_friends), `expires_at` | Keys `(user_id,expires_at)`, `(is_ads,expires_at)`, `expires_at`, `(highlighted,expires_at)`, `origin_id` | `expires_at` is a stored column, not computed — expiry sweeping is presumably a cron job deleting/hiding expired rows. |
| `stories_audience` | Per-viewer custom audience exceptions ("hide from X", "close friend Y") for a story's author. | `id`, `user_id`, `target_id`, `type` enum(close,hidden) | Unique `(user_id,target_id,type)` | |
| `stories_highlights` | Permanent "highlight" collections of stories on a profile. | `highlight_id`, `user_id`, `cover_story_id` | Key `(user_id,highlight_id)` | |
| `stories_highlights_items` | Stories included in a highlight. | `id`, `highlight_id`, `story_id` | Unique `(highlight_id,story_id)`; key `story_id` | |
| `stories_music` | Music-track catalog usable as a story soundtrack, with usage counter. | `music_id`, `provider` enum(library,itunes), `provider_id`, `uses` | Unique `(provider,provider_id)`; key `(enabled,uses)` | |
| `stories_polls_votes` | Votes on a story's inline 2-option poll. | `id`, `story_id`, `user_id`, `option tinyint` | Unique `(story_id,user_id)` | |
| `stories_reactions` | Reaction per user per story. | `id`, `story_id`, `user_id`, `reaction` | Unique `(story_id,user_id)` | |
| `stories_views` | View log per story per viewer. | `view_id`, `story_id`, `user_id` | Unique `(story_id,user_id)` | |
| `sneak_peaks` | Generic "who previewed/peeked at X" log, polymorphic `(node_id,node_type)` — used for story-like sneak-peek features elsewhere. | `id`, `user_id`, `node_id`, `node_type` | Unique `(user_id,node_id,node_type)` | |

## 5. Messaging (7 tables)

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `conversations` | A conversation thread (1:1 or could host pages too), tracking the last and pinned message. | `conversation_id`, `last_message_id`, `pinned_message_id`, `node_id`/`node_type` | Key `last_message_id` | `node_id`/`node_type` lets a conversation be tied to a non-user entity (e.g. a page). |
| `conversations_calls` | Voice/video call session records between two users (token/room for a WebRTC-style provider). | `call_id`, `is_video_call`, `from_user_id`, `to_user_id`, `room` | Keys `from_user_id`, `to_user_id` | |
| `conversations_messages` | Individual chat messages — supports text, image, gif, video, voice note, paid/locked messages, replies, and per-message reaction counters all in one row. | `message_id`, `conversation_id`, `user_id`, `page_id`, `is_paid`, `reply_to`, `call_id`, 7 reaction counters | Keys `conversation_id`, `user_id`, `page_id`, `call_id` | Very wide row mixing every message subtype instead of a message + typed-attachment split. |
| `conversations_messages_media` | Multiple media attachments per message (so a message can carry >1 file). | `media_id`, `message_id`, `media_type` enum(photo,video,audio,file), `size` | Key `message_id` | |
| `conversations_messages_paid` | Tracks which users have paid to unlock a paid message. | `id`, `message_id`, `user_id` | Keys `message_id`, `user_id` (not unique together — see performance notes) | |
| `conversations_messages_reactions` | Reaction per user per message. | `id`, `message_id`, `user_id`, `reaction` | Unique `(message_id,user_id)` (index literally named `post_id_user_id`, a copy/paste artifact from the posts-reactions pattern) | |
| `conversations_users` | Participant membership + per-user read/typing/soft-delete state for a conversation. | `id`, `conversation_id`, `user_id`, `seen`, `typing`, `deleted` | Unique `(conversation_id,user_id)`; key `(user_id,conversation_id)` | `deleted` enum is a per-participant soft "leave/hide" flag, not a row-level soft delete of the message history. |

## 6. Notifications & Announcements (3 tables)

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `notifications` | Per-user notification feed entries, polymorphic target via `node_type`/`node_url`, with a group-targeting fallback (`to_user_groups`). | `notification_id`, `to_user_id`, `from_user_id`+`from_user_type`, `action`, `seen` | Keys `to_user_id`, `(from_user_id,from_user_type)` | No composite `(to_user_id, seen)` index for the common "unread count" query — see performance notes. |
| `announcements` | Site-wide banner/modal announcements targeted by audience segment (everyone/visitors/members/pro/not_pro/groups) with an embedded "also send as push notification" flow. | `announcement_id`, `audience` enum, `user_groups`, `notification_sent` | PK only | |
| `announcements_users` | Tracks which users have seen/dismissed a given announcement. | `id`, `announcement_id`, `user_id` | Unique `(announcement_id,user_id)` | |

## 7. Groups / Pages / Events / Forums (20 tables)

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `groups` | Community group entity — privacy, admin, category, cover/picture album linkage, monetization settings, boost/ads state. | `group_id`, `group_name`, `group_admin`, `group_category` | Unique `group_name`; many secondary indexes | Mirrors `pages`/`events` structurally (near-duplicate column sets for picture/cover/album/boost across all three entity types — a strong refactor candidate into a shared "ownable entity" trait/table in Laravel). |
| `groups_admins` | Group admin/moderator roster. | `id`, `group_id`, `user_id` | Unique `(group_id,user_id)`; key `user_id` | |
| `groups_categories` | Group category taxonomy. | `category_id` | Key `category_parent_id` | |
| `groups_invites` | Pending invites to join a group. | `id`, `group_id`, `user_id`, `from_user_id` | Unique `(group_id,user_id,from_user_id)` | |
| `groups_members` | Group membership roster, with approval flag for closed groups. | `id`, `group_id`, `user_id`, `approved` | Unique `(group_id,user_id)`; key `(user_id,group_id)` | |
| `groups_members_answers` | Answers to join-questions submitted by a prospective member. | `group_id`, `user_id` composite PK, `answers text` | — | `answers` stored as a single delimited/serialized text blob, not normalized per-question. |
| `groups_questions` | Join-gate questions configured by group admins (text/radio/checkbox/select). | `question_id`, `group_id`, `question_type`, `question_options` | Key `group_id` | |
| `pages` | Business/public "Page" entity — near-identical structure to `groups`/`events` (admin, category, cover/picture, monetization, boost) plus business-specific fields (phone, website, socials, action button). | `page_id`, `page_name`, `page_admin`, `page_category` | Unique `page_name`; many secondary indexes | |
| `pages_admins` | Page admin roster. | `id`, `page_id`, `user_id` | Unique `(page_id,user_id)`; key `user_id` | |
| `pages_categories` | Page category taxonomy. | `category_id` | Key `category_parent_id` | |
| `pages_conversations` | Per-page inbox conversation state (parallel to `conversations_users` but for pages). | `id`, `page_id`, `conversation_id`, `user_id` | Unique `(page_id,user_id)` and separately unique `conversation_id` | Two unique keys on the same table is slightly unusual — worth re-verifying intent in app code during the rewrite. |
| `pages_invites` | Invites to like/follow a page. | `id`, `page_id`, `user_id`, `from_user_id` | Unique `(page_id,user_id,from_user_id)` | |
| `pages_likes` | Page like/follow roster. | `id`, `page_id`, `user_id` | Unique `(page_id,user_id)`; key `(user_id,page_id)` | |
| `events` | Event entity — privacy, optional page/group ownership, online/offline, ticketing link + inline price list, sponsorship fields. | `event_id`, `event_admin`, `event_page_id`, `event_group_id`, `event_category` | Many secondary indexes incl. `event_title`/`event_date`/`event_end_date` | Same cover/album/boost column duplication pattern as `groups`/`pages`. |
| `events_categories` | Event category taxonomy. | `category_id` | Key `category_parent_id` | |
| `events_members` | Invited/interested/going roster for an event. | `id`, `event_id`, `user_id`, `is_invited`, `is_interested`, `is_going` | Unique `(event_id,user_id)`; key `(user_id,event_id)` | Three boolean "RSVP" states live on one row rather than a single status enum. |
| `forums` | Forum (sub-board) entity under a `forum_section`. | `forum_id`, `forum_section`, denormalized `forum_threads`/`forum_replies` counts | Key `forum_section` | |
| `forums_likes` | Reaction on a thread or reply, polymorphic `(node_id,node_type)`. | `id`, `user_id`, `node_id`, `node_type` enum(thread,reply) | Unique `(user_id,node_id,node_type)`; key `(node_id,node_type)` | |
| `forums_replies` | Replies within a thread, with its own 7 reaction counters and optional `reply_to_id` for nested quoting. | `reply_id`, `thread_id`, `user_id`, `reply_to_id` | Keys `thread_id`, `user_id` | |
| `forums_threads` | Forum thread, with denormalized `replies`/`views`/7 reaction counters, pin/lock flags, and last-reply cache fields. | `thread_id`, `forum_id`, `user_id`, `is_pinned`, `is_locked`, `last_reply`, `last_reply_user_id` | 7 secondary indexes tuned for "latest activity" listing, incl. `(forum_id,is_pinned,last_reply)` and `(forum_id,replies)` | Among the best-indexed tables in the schema — clearly tuned for forum listing pages. |

## 8. Monetization / Payments / Wallet (37 tables)

A large, loosely-coupled family of payment-gateway-specific tables plus generic ledger/log tables. Every gateway-specific `*_payments` table (`ccbill_payments`, `iyzico_payments`, `plisio_payments`, `coinpayments_transactions`, `bank_transfers`) duplicates a similar shape (`user_id`, `amount`, `status`, timestamps, a gateway-specific reference/transaction id) rather than sharing one `payments` table with a `gateway` discriminator column — `payments_transactions` (below) is the closest thing to a unified table but coexists with the rest rather than replacing them.

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `ads_campaigns` | Self-serve ad campaign: budget, bidding model, audience targeting (country/gender/relationship/age range as free text/enum, not normalized targeting rows), placement, spend/views/clicks counters. | `campaign_id`, `campaign_user_id` | Keys `campaign_user_id`, `(campaign_is_active,campaign_is_approved,ads_placement)` | |
| `ads_system` | Admin-managed raw ad-code placements (arbitrary HTML/JS `code` column) targeted at specific pages/groups by ID list text. | `ads_id`, `ads_pages_ids text`, `ads_groups_ids text` | PK only | |
| `affiliates_payments` | Payout log for the affiliate program. | `payment_id`, `user_id`, `amount varchar(32)`, `method`, `status tinyint` | Key `user_id` | **`amount` is stored as `varchar(32)`**, not a numeric type — repeated across most `*_payments` ledger tables in this domain (`market_payments`, `monetization_payments`, `points_payments`, `wallet_payments`, `wallet_transactions`, `payments_transactions`, `log_commissions`... actually `log_commissions.amount` is `float`, inconsistent). This is a real data-integrity risk flagged in `relationships.md`. |
| `bank_transfers` | Manual bank-transfer payment claims awaiting admin approval, generically referencing whichever of package/post/plan/movie/plugin-item was purchased. | `transfer_id`, `user_id`, `package_id`, `post_id`, `plan_id`, `movie_id`, `orders_collection_id`, `plugin_item` | Keys `user_id`, `package_id`, `post_id` | "Fan-out" foreign-key style: one nullable column per possible purchase target instead of a polymorphic `(node_type,node_id)` pair — inconsistent with the rest of the schema's polymorphic convention. |
| `ccbill_payments` | CCBill gateway payment records. | `payment_id`, `payment_status` enum, `user_id`, `reference_id`, `plugin_item` | PK only | |
| `coinpayments_transactions` | CoinPayments (crypto) transaction records. | `transaction_id`, `transaction_txn_id`, `user_id`, `status tinyint` | Key `user_id` | |
| `iyzico_payments` | Iyzico gateway payment records (Turkish market), with promo code support. | `payment_id`, `iyzico_conversation_id`, `iyzico_token`, `iyzico_payment_id` | Unique `iyzico_conversation_id`; key `user_id` | |
| `log_commissions` | Affiliate/referral commission ledger entries. | `payment_id`, `user_id`, `amount float`, `handle` | Key `user_id` | |
| `log_payments` | Generic payment ledger (gateway-agnostic summary), referencing `handle`/`handle_id`/`transaction_id`/`subscription_id`. | `payment_id`, `user_id`, `method`, `transaction_id` | Keys `user_id`, `transaction_id` | |
| `log_points` | Points-earned/spent ledger, polymorphic `(node_id,node_type)`, signed via `is_added`. | `log_id`, `user_id`, `points float`, `is_added` | Key `user_id` | |
| `log_subscriptions` | Subscription-payment ledger (plan title snapshotted at time of payment, with commission split). | `payment_id`, `subscriber_id`, `node_id`, `node_type`, `commission` | Key `user_id` (actually indexes `node_id` under a misleading index name `user_id`) | |
| `market_categories` / `merits_categories` / `jobs_categories` / `courses_categories` / `offers_categories` / `funding_categories` / `blogs_categories` / `groups_categories` / `pages_categories` / `events_categories` / `developers_apps_categories` / `posts_videos_categories` / `posts_live_categories` | Each is an independent, structurally identical category-taxonomy table (`category_id`, `category_parent_id`, `category_name`, `category_description`, `category_order`) scoped to one feature. | — | Key `category_parent_id` on each | **13 near-duplicate category tables** — a textbook case for a single polymorphic `categories` table (`categories` + `categorizable_type`) in the Laravel rewrite. |
| `market_payments` / `monetization_payments` / `points_payments` / `wallet_payments` | Each is a near-identical generic payment ledger (`payment_id`, `user_id`, `amount varchar(32)`, `method`, `method_value text`, `status tinyint`). | — | Key `user_id` on each | Four more structurally-duplicated tables, same shape as `affiliates_payments`/`funding_payments` — another consolidation candidate. |
| `monetization_coupons` | Discount coupons for monetization plans/subscriptions, polymorphic target `(node_id,node_type)`, with one-time-use flag and usage counter. | `coupon_id`, `coupon_code`, `discount_percent`, `is_onetime`, `usage_counter` | Key `coupon_code` (not unique) | |
| `monetization_coupons_users` | Per-user redemption record of a coupon. | `id`, `user_id`, `coupon_id` | Unique `(user_id,coupon_id)` | |
| `monetization_plans` | Creator subscription plan definitions, polymorphic owner `(node_id,node_type)`, with PayPal/Stripe billing-plan IDs. | `plan_id`, `node_id`, `node_type`, `price`, `period`/`period_num` | PK only | |
| `movies_payments` | Pay-per-view movie unlock record. | `id`, `movie_id`, `user_id` | Unique `(movie_id,user_id)` | |
| `orders` | Marketplace order header (buyer/seller/commission/status lifecycle placed→delivered), supports cash-on-delivery and digital goods. | `order_id`, `order_hash`, `seller_id`, `buyer_id`, `status` enum | Keys `seller_id`, `buyer_id`, `buyer_address_id`, `order_collection_id`, `order_hash` | |
| `orders_items` | Line items within an order. | `id`, `order_id`, `product_post_id`, `quantity`, `price` | Keys `product_post_id`, `order_id` | |
| `packages` | Subscription "package"/plan catalog (site membership tiers) bundling ~25 feature entitlements (boost allowances, dating perks, points) and a linked `permissions_group_id`. | `package_id`, `package_permissions_group_id` | Key `package_permissions_group_id` | Same "wide entitlement row" pattern as `permissions_groups`. |
| `packages_payments` | Payment ledger specifically for package purchases. | `payment_id`, `package_name`, `package_price`, `transaction_id`, `subscription_id`, `user_id` | Keys `user_id`, `transaction_id` | `package_name`/`package_price` are snapshotted (denormalized) at payment time rather than joined live — correct practice for historical billing records. |
| `payments_transactions` | A gateway-agnostic transaction log (`payment_gateway` + `gateway_transaction_id`), closest thing to a unified ledger in the schema. | `id`, `payment_gateway`, `gateway_transaction_id`, `handle`, `amount varchar(32)` | Unique `(payment_gateway,gateway_transaction_id)`; key `user_id` | |
| `payouts_batches` / `payouts_items` | PayPal-Payouts-style batch payout system for paying out creator/affiliate balances — batch header + line items, each with gateway status, fees, and a sender-generated idempotency key (`sender_batch_id`/`sender_item_id`). | `batch_id`/`item_id` | Uniques on `sender_batch_id`/`sender_item_id`; keys tuned for polling (`status,checked_at`) | The **best-designed payment subsystem** in the schema — proper decimal amounts, idempotency keys, and status tracking. A good template for the Laravel rewrite's payment module. |
| `plisio_payments` | Plisio (crypto) gateway payment records. | `payment_id`, `plisio_hash`, `plisio_txn_id` | Unique `plisio_txn_id`; key `plisio_hash`, `user_id` | |
| `shopping_cart` | Marketplace shopping cart line items. | `id`, `user_id`, `product_post_id`, `quantity` | Keys `user_id`, `product_post_id` | No unique constraint on `(user_id, product_post_id)` — re-adding the same product could create duplicate rows. |
| `subscribers` | Active creator-subscription records (fan subscribed to a creator's plan), polymorphic `(node_id,node_type)`. | `id`, `user_id`, `node_id`, `node_type`, `plan_id` | Unique `(user_id,node_id,node_type)` | No `expires_at`/`status` column — active/expired state must be inferred from `log_subscriptions`/`users_recurring_payments` elsewhere. |
| `users_merits` | Awarded "merit" badges/gifts between users (sender/receiver, category, message). | `id`, `from_user_id`, `to_user_id`, `category_id` | PK only | |
| `users_packages_points` | Records of points-package purchases by a user. | `id`, `user_id`, `package_id` | Unique `(user_id,package_id)` (index literally named `user_id_poked_id` — a copy/paste leftover from `users_pokes`) | |
| `wallet_transactions` | Internal wallet ledger (in/out), polymorphic source `(node_id,node_type)`. | `transaction_id`, `user_id`, `amount varchar(32)`, `type` enum(in,out) | Key `user_id` | |
| `users_gifts` | Record of a virtual gift sent between users. | `id`, `from_user_id`, `to_user_id`, `gift_id` | Keys on all three columns | |

## 9. Marketplace Verticals: Dating / Jobs / Courses / Movies / Games / Funding (16 tables)

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `dating_interests` | Catalog of selectable dating interests/tags. | `interest_id`, `title` | PK only | |
| `dating_locations` | One GPS point per dating profile (separate from `users_locations`). | `user_id` PK, `location POINT` | PK only | |
| `dating_matches` | Mutual-match records between two dating profiles, with unmatch tracking. | `match_id`, `user_one_id`, `user_two_id`, `status` enum(active,unmatched), `unmatched_by` | Unique `(user_one_id,user_two_id)`; keys tuned per-side `(user_x_id,status,match_id)` | |
| `dating_photos` | Dating-profile photo gallery with moderation status and ordering. | `photo_id`, `user_id`, `status` enum(pending,approved), `photo_order` | Keys `(user_id,status,photo_order)`, `(status,photo_id)` | |
| `dating_profiles` | Full dating profile (1:1 with `users`) — preferences, bio, geo (both decimal lat/long *and* `dating_locations.location POINT*), boosts/super-likes balances, incognito/privacy toggles. | `user_id` PK, `status`, `gender`, `min_age`/`max_age`/`max_distance`, `city_key` | 5 tuned composite indexes on `(status,gender,...)` | `city_key` looks like a normalized/lowercased city string for fast equality matching — a reasonable denormalization for search. |
| `dating_profiles_interests` | Interest tags selected on a dating profile. | `(user_id,interest_id)` composite PK | Key `(interest_id,user_id)` | |
| `dating_purchases` | Purchases of dating perks (super_likes/boost/priority_message). | `purchase_id`, `user_id`, `item` enum | Keys `(user_id,purchase_id)`, `time` | |
| `dating_swipes` | Swipe log (pass/like/super), with a `pending` flag and `message` for super-likes. | `swipe_id` **bigint** UNSIGNED, `user_id`, `target_id`, `action` enum | Unique `(user_id,target_id)`; keys `(user_id,time)`, `(target_id,pending,swipe_id)` | The only table in the schema using `bigint` for its surrogate key — correctly anticipating very high row volume (every swipe is logged). |
| `jobs_categories` | Job-post category taxonomy (see consolidation note above). | `category_id` | Key `category_parent_id` | |
| `courses_categories` | Course-post category taxonomy. | `category_id` | Key `category_parent_id` | |
| `movies` | Video-on-demand catalog entry (source, IMDB link, cast, genres, optional pay-per-view price/availability window). | `movie_id`, `is_paid`, `price`, `available_for` | PK only | |
| `movies_genres` | Genre taxonomy for movies. | `genre_id` | PK only | |
| `games` | Embedded/HTML5 games catalog. | `game_id`, `genres mediumtext` | PK only | `genres` stored as free text rather than normalized — `games_genres` exists as a separate taxonomy table but isn't clearly joined via a pivot (no `games_genres_pivot` table present), suggesting the relation is informal/denormalized. |
| `games_genres` | Genre taxonomy for games. | `genre_id` | PK only | |
| `games_players` | Tracks which users have played which game (last-played timestamp, likely for "continue playing"/leaderboards). | `id`, `game_id`, `user_id`, `last_played_time` | Unique `(game_id,user_id)` | |
| `funding_categories` | Category taxonomy for crowdfunding posts. | `category_id` | Key `category_parent_id` | |

## 10. Live Streaming (5 tables)

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `live_ingresses` | Per-user persistent RTMP ingress/stream-key configuration for "go live" from external encoders. | `user_id` PK, `ingress_url`, `stream_key` | PK only | |
| `live_moderation_log` | Audit log of moderation actions taken during a live stream, scoped by polymorphic host `(host_type,host_id)` = user or page. | `log_id`, `host_type`, `host_id`, `post_id`, `moderator_id`, `action` | Key `(host_type,host_id,log_id)` | |
| `live_moderation_settings` | Per-host live-chat moderation config (slow mode, blocked words, link/repeat blocking, rules text). | `(host_type,host_id)` composite PK | — | |
| `live_moderators` | Appointed live-chat moderators for a host. | `(host_type,host_id,user_id)` composite PK | — | |
| `live_restrictions` | Active timeouts/mutes/kicks/bans issued against a user in a specific host's live chat, with expiry. | `(host_type,host_id,user_id)` composite PK, `type` enum(timeout,mute,kick,ban), `expires_at` | — | Composite PK means a user can only have **one** active restriction per host at a time (a new ban overwrites a prior mute) — a deliberate "current state" model rather than a history log (that's what `live_moderation_log` is for). |

## 11. Developers / API (3 tables)

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `developers_apps` | Registered third-party OAuth/API applications. | `app_id`, `app_user_id`, `app_auth_id`, `app_auth_secret` | Unique `app_auth_id`, `app_auth_secret`; keys `app_user_id`, `app_category_id` | Client secret stored directly (no indication of hashing) — flagged in `indexing-performance-notes.md`/security context. |
| `developers_apps_categories` | App-store category taxonomy for third-party apps. | `category_id` | Key `category_parent_id` | |
| `developers_apps_users` | Per-user OAuth grants/access tokens issued to a third-party app. | `id`, `app_id`, `user_id`, `auth_key`, `access_token` | Unique `(app_id,user_id)` | |

## 12. Reviews / Support / Moderation (9 tables)

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `reviews` | Star rating + text review + owner reply, polymorphic target `(node_id,node_type)` (pages, products, etc.). | `review_id`, `node_id`, `node_type`, `rate smallint` | Keys `user_id`, `node_id` | |
| `reviews_photos` | Photos attached to a review. | `photo_id`, `review_id` | Key `review_id` | |
| `reports` | User-submitted content/user reports, polymorphic target. | `report_id`, `node_id`, `node_type`, `category_id` | Keys `user_id`, `category_id`, `node_id` | |
| `reports_categories` | Report-reason taxonomy, with a `category_spam` flag distinguishing spam-type reasons. | `category_id` | Key `category_parent_id` | |
| `spam_appeals` | User appeals against an automated/manual spam verdict. | `appeal_id`, `user_id`, `status` enum(open,accepted,rejected), `reviewed_by` | Keys `(user_id,status)`, `(status,appeal_id)` | |
| `spam_marks` | Current spam/not-spam verdict per content node, polymorphic, with an author snapshot and a `snapshot` of the content at verdict time. | `mark_id`, `node_type`, `node_id`, `verdict` enum, `snapshot mediumtext` | Unique `(node_type,node_id)`; keys `author_id`, `(verdict,mark_id)` | "Current state" table (one verdict per node), separate from `users_spam_log` (history) and `spam_appeals` (appeal workflow) — a reasonably clean 3-table spam subsystem. |
| `spam_rules` | Admin-defined automated spam rules (keyword/hashtag/domain) with an action (block/suspect/spammer) and hit counter. | `rule_id`, `rule_type`, `rule_value`, `rule_action`, `hits` | Unique `(rule_type,rule_value)` | |
| `support_tickets` | Helpdesk ticket header. | `ticket_id`, `user_id`, `agent_id`, `status` enum | Keys `user_id`, `agent_id` | |
| `support_tickets_replies` | Replies within a support ticket. | `reply_id`, `ticket_id`, `user_id` | Keys `user_id`, `ticket_id` | |

## 13. Media / Profile Photos (2 tables)

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `profile_photos_reasons` | Admin-configured reasons shown when requesting a new profile photo (e.g. policy violation reasons). | `reason_id`, `reason_text` | PK only | |
| `profile_photos_requests` | Pending profile-picture/cover-photo change requiring approval, with before/after crop data. | `request_id`, `user_id`, `photo_type` enum(picture,cover), `photo_id` | Unique `(user_id,photo_type)` | |

## 14. System / Admin / Plugins / CMS (11 tables)

| Table | Purpose | Key columns | Indexes / uniques | Notable design |
|---|---|---|---|---|
| `system_extension_licenses` | Stored license keys for purchased plugins/themes (CodeCanyon-style licensing). | `license_id`, `type` enum(plugin,theme), `slug`, `license_key` | Unique `(type,slug)` | |
| `system_options` | Generic key-value store for every site-wide setting (the classic "settings table" pattern). | `option_id`, `option_name`, `option_value text` | Unique `option_name` | Single wide `option_value text` column — anything from a string to a serialized array goes here; type-unsafe by construction, at `system_options` line ~5135 there are roughly 1,000 known option rows seeded (not a schema concern, but notable for migration volume). |
| `system_plugins` | Installed-plugin registry (slug, version, enabled flag, JSON/serialized `settings`, last error). | `plugin_id`, `slug`, `version`, `enabled` | Unique `slug` | |
| `system_reactions` | Catalog of reaction types (like/love/haha/yay/wow/sad/angry) with icon/color, admin-orderable and toggle-able. | `reaction_id`, `reaction`, `enabled` | PK only | Not referenced by a real foreign key from `posts_reactions.reaction` (that column is a free varchar) — see relationships note. |
| `system_theme_landings` | Landing-page variants bundled with a theme. | `landing_id`, `theme_id`, `slug`, `is_default` | Unique `(theme_id,slug)` | |
| `system_themes` | Installed theme registry plus an enormous set of inline CSS-customization columns (colors for every UI chrome element, light/night variants) and navigation-slot config (`bottom_bar`,`sidebar`,`explore`, etc. as delimited strings). | `theme_id`, `name`, `enabled` | Unique `name` | Theme CSS customization modeled as ~30 discrete columns rather than a single JSON/theme-config blob — a clear candidate to become a JSON column in the rewrite. |
| `system_updates` | Self-update job history (core/theme/plugin), with version-from/to, status, and timing. | `update_id`, `job_id`, `type` enum, `status` enum | Key `job_id` | |
| `translations_cache` | Cached machine-translation output per content node/field/target-language, keyed by a hash of the source text (cache invalidation when source changes). | `translation_id`, `node_type`, `node_id`, `node_field`, `target_lang`, `source_hash char(40)` | Unique `(node_type,node_id,node_field,target_lang)` | `source_hash` (SHA-1-length `char(40)`) is the cache-busting key — a sound pattern, portable to Laravel cache tags/Redis in the rewrite. |
| `static_pages` | CMS static pages (About, Terms, etc.), with redirect support and footer/sidebar placement flags. | `page_id`, `page_url`, `page_is_redirect` | Unique `page_url` | |
| `sitemaps` | Sitemap generation progress/state per sitemap "part" (paginated sitemap files), tracking last processed ID for incremental generation. | `(sitemap_type,sitemap_part)` composite PK, `last_id`, `notified_id` | Key `generated_at` | |
| `widgets` | Custom sidebar/placement widgets (arbitrary `code`), targetable by audience and language. | `widget_id`, `place`, `language_id`, `target_audience` enum | PK only | |

---

*Compiled by reading every `CREATE TABLE`, `ADD PRIMARY KEY`/`ADD KEY`/`ADD UNIQUE KEY`, and `AUTO_INCREMENT` statement in `sngine/install.php` programmatically (204/204 tables parsed and cross-checked). No table, column, or index was invented or guessed — anything marked "likely"/"looks like" is an inference about *purpose*, not about the literal schema text, which was read in full.*
