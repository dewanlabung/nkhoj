# Pages (Sngine v5.1) — Reverse-Engineering Notes

Scope: single-page view/directory (`page.php`, `pages.php`), `PagesTrait`
(`includes/traits/pages.php`), the shared `connect()`/`connect_run()` verbs
for `page-*` actions (`includes/class-user.php:2362-2538`), and the
page-messaging functions in `includes/traits/chat.php:639-939`.

## 1. What a Page represents, and how it differs from Groups/Profiles

A Page is Sngine's "brand/public-figure" entity: a business, organization,
celebrity, product, etc. — a one-to-many broadcaster, not a member community.
Structurally:

- **No privacy levels.** Unlike Groups/Events, `pages` has **no privacy
  column at all** (confirmed absent from the `CREATE TABLE pages`
  definition, `install.php:1937`). Pages are always public/discoverable;
  there is no closed/secret page.
- **"Likes" instead of "Members"/"Friends".** The relevant join table is
  `pages_likes` `(user_id, page_id)` — a flat, unconditional follow: liking a
  page (`page-like` in `connect_run()`, `class-user.php:2362`) has **no
  approval step** and no screening questions — it inserts immediately and
  increments `pages.page_likes`. This is architecturally the simplest of the
  four verticals' membership models (flat many-to-many, no state column).
- **Pages post *as the page*, not as a user.** The `posts` table supports
  `user_type = 'page'` with `user_id` pointing at `page_id` (seen in
  `create_page()`, `events.php:467`: `INSERT INTO posts (user_id, user_type,
  ...) VALUES (..., 'page', ...)`). A Profile can never do this — all profile
  posts are `user_type = 'user'`. This is the single biggest structural
  difference from both personal profiles and Groups (where posts are always
  authored by a user, merely *displayed inside* the group).
- **Admins manage, "likers" don't moderate.** There is no member-role
  concept at all for ordinary likers (no "page moderator who isn't an
  admin") — only the binary admin/non-admin split via `pages_admins`.

## 2. Data model

- **`pages`** (`install.php:1937`) — `page_admin` (super-admin/owner),
  `page_category`, `page_name` (slug), `page_title`, `page_picture`/`cover`,
  `page_verified`, `page_tips_enabled`, `page_messages_enabled` (site-wide
  gate combined with `system['pages_messages_enabled']`), `page_boosted`,
  company/phone/website/location fields, `page_social_*` (legacy flat social
  link columns — newer `social_links` table is used via
  `get_social_links('page', ...)` instead, see `page.php:105`), `page_likes`
  (denormalized counter), `page_monetization_*`, `page_action_text/color/url`
  (a page-level CTA button), `page_pbid` (an optional generated
  "Page Business ID" — `generate_pbid()` concatenates country+category+id
  into a fixed-width code, used by some country-specific business-registry
  feature).
- **`pages_admins`** — flat join table, identical shape to `groups_admins`.
  One row = one admin. The `page_admin` column on `pages` marks the single
  "super admin" who cannot be demoted/removed (same invariant pattern as
  Groups, enforced in `connect_run()` `page-admin-remove`/`page-member-remove`
  branches, `class-user.php:2501-2529`).
- **`pages_categories`** — taxonomy, same shape as Groups'/Events'.
- **`pages_invites`** — `(page_id, user_id, from_user_id)`. Used to invite a
  friend/follower to like the page; no acceptance tracking beyond the user
  eventually liking (same pattern as `groups_invites`).
- **`pages_likes`** — the membership table (see above). No `approved`
  column — presence = liked, full stop.
- **`pages_conversations`** (confirmed via `install.php:2043` and
  `chat.php`) — **not a separate messaging system**. It is a thin mapping
  table `(page_id, conversation_id, user_id, seen, typing)` that lets a page
  participate as one side of a conversation in the *same*
  `conversations`/`conversations_messages`/`conversations_users` tables used
  for ordinary 1:1 and group DMs. Verified in `get_page_conversation_id()`
  (`chat.php:742`), `get_page_conversations()` (`chat.php:793`) and
  `check_mutual_conversation($page_id=...)` (`chat.php:639`): a page
  "conversation" is just a normal `conversations` row whose `node_id`/`node_type`
  marks it as page-owned, with `pages_conversations` tracking per-admin-page
  seen/typing state and `is_my_message($as_page=true)` distinguishing "sent
  by the page" vs "sent by the user" on the same thread. **So: Pages do get a
  distinct inbox UI (only page admins see it, scoped to that page,
  `check_page_adminship()` gated), but it rides entirely on the personal
  messaging engine rather than a parallel schema.** This is a reusable
  pattern worth keeping.

## 3. Membership / relationship verbs (via `connect_run()`)

- `page-like` / `page-unlike` — instant, no approval; updates `page_likes`
  counter and the shortcuts (quick-access sidebar) list.
- `page-invite` — requires viewer to already like the page; inserts
  `pages_invites`; no-ops if target already liked or already invited by this
  same inviter.
- `page-admin-addation` — requires target to already be a liker
  (`pages_likes` row must exist) **and** actor must be the super admin or an
  existing admin. No approval/acceptance step for the promoted user — this
  differs from Groups (which also has no acceptance step for admin
  promotion, so symmetric) but note Pages have no "member join request"
  state at all to begin with.
- `page-admin-remove` / `page-member-remove` — admin-only; `page-member-remove`
  removes **both** the `pages_admins` and `pages_likes` rows and decrements
  `page_likes` — i.e. an admin can forcibly un-like+de-admin another admin
  (full ejection), whereas `page-admin-remove` only demotes. Super admin
  (`page_admin` column) is protected from either in both branches.
  Note: `page-member-remove`'s implementation (`class-user.php:2511-2538`)
  deletes from `pages_admins` even when the target may not have been an
  admin — a defensive `DELETE` with no row effectively a no-op, not a bug.
- `page-boost` / `page-unboost` — paid promotion gated by
  `can_boost_pages` package permission, identical pattern to Groups/Events.

## 4. Page-specific verticals surfaced in `page.php`

- **Pinned post**, **photos/albums/videos/reels**, **blogs** (articles
  filter), **listings** (marketplace/product filter), **reviews** — all the
  same generic content-container pattern as Groups, scoped by `page_id`.
- **Events hosted by a page** (`event_page_id`): page events are **always
  `public`** privacy regardless of any input (`events.php:302`:
  `$args['privacy'] = (isset($args['page_id'])) ? "public" : $args['privacy'];`),
  and support ticket links/prices (`event_tickets_link`, `event_prices`) —
  a feature Groups' events don't expose. When a page creates an event, every
  liker is notified (`page_event` notification broadcast to
  `get_page_members_ids()`).
- **Monetization/subscriptions**: identical shape to Groups (plans, discount
  settings, `needs_subscription` gate on photos/videos/blogs/listings for
  non-subscribed `user_group==3` visitors).
- **Verification requests**: pages (and, generically, other node types) can
  request a verified badge via `verification_requests` table, tracked with a
  `status` of request/pending/declined — admin-only sub-view
  (`page.php:364-389`).
- **Tips**: `can_receive_tips` gated by site-wide `tips_enabled` +
  per-admin `tips_permission`.
- **PBID**: optional business-registry-style identifier generated once at
  creation if `pages_pbid_enabled`.

## 5. Security observations

- Same parametrized-query discipline as Groups; no raw interpolation seen.
- The page-messaging access check (`check_page_conversation_access()`,
  `chat.php:776`) re-derives the page id from the conversation and checks
  admin-ship — i.e., a page admin cannot read a page's inbox just by knowing
  a `conversation_id`; good practice, reused by Groups' analogous need would
  be worth copying.
- As with Groups, the super-admin-immutability invariant is enforced only by
  scattered `if` guards in `connect_run()`, not by a DB constraint.
- Because Pages have no privacy gate, every page's existence, name and
  category are always publicly enumerable — this is "by design" for a
  broadcast entity, but should be called out explicitly as a design decision
  (not a bug) when porting, since some SMB/organization use cases may want an
  "unlisted" page.

## 6. Laravel-equivalent design recommendation

Keep `Page` as its own model (do **not** force-fit it onto the same
membership/role machinery as `Group`), but share the following with Groups
and Events via the same mechanisms proposed in `groups.md`:

- `HasAdmins` (polymorphic admins + a protected "owner" concept) — identical
  need here.
- A single **polymorphic `conversations` system** (Laravel: a `Conversation`
  model with a nullable `conversable_type`/`conversable_id`, plus a
  `ConversationParticipant` pivot carrying `seen_at`/`typing_at` per
  participant-as-page-or-user) that generalizes Sngine's
  `pages_conversations` pattern so Group chatboxes, Page inboxes and private
  DMs are all rows in the same table family instead of `pages_conversations`
  being a page-only special case. This is the single most reusable insight
  from this vertical.
- Model "liking a page" as a plain `PageFollower` pivot (`user_id`,
  `page_id`, `created_at`) with no status column — resist the temptation to
  generalize this into the Groups `Membership` state machine; the two
  concepts (open follow vs. gated membership) should stay distinct models
  even if they share a common `Followable`/polymorphic interface for display
  purposes (e.g. "X things you follow" aggregating pages+groups+events in one
  profile widget).
- Treat `page_pbid`/verification/tips as optional add-on concerns
  (separate `PageVerification`, `PageBusinessId` value objects or
  side-tables) rather than baking them into the core `pages` table, to keep
  the core model lean — Sngine's `pages` table has grown very wide
  (~45 columns) by accretion.
