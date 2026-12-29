# Groups (Sngine v5.1) — Reverse-Engineering Notes

Scope: single-group view/directory (`group.php`, `groups.php`), the `GroupsTrait`
(`includes/traits/groups.php`), and the shared `connect()`/`connect_run()` state
machine in `includes/class-user.php` (lines ~2136-2797) that handles every
group-, page- and event-level relationship verb.

## 1. Data model (verified from `install.php` CREATE TABLE statements)

- **`groups`** (`install.php:1171`) — the group entity itself. Key columns:
  `group_privacy` enum('secret','closed','public') default 'public',
  `group_admin` (super-admin/owner user id), `group_category`, `group_name`
  (unique URL slug), `group_title`, `group_country`/`group_language`,
  `group_publish_enabled`, `group_publish_approval_enabled` (post moderation
  toggle), `group_questions_enabled` (screening-question toggle),
  `group_members` (denormalized counter, kept in sync by `connect_run()`),
  `group_monetization_*` (paid-subscription settings), `chatbox_enabled` +
  `chatbox_conversation_id` (an attached group chat, reusing the conversations
  engine — see Pages doc), `group_boosted`/`group_boosted_by` (paid promotion).
  There is no separate "group type" column — privacy level is the only
  structural axis.
- **`groups_admins`** — pure join table `(user_id, group_id)`. Anyone in this
  table is a group admin/moderator; there is no role gradient (no
  "moderator vs admin" distinction) beyond this table membership plus the one
  special case of `group_admin` ("super admin", the creator — cannot be
  removed, see below).
- **`groups_members`** — join table `(user_id, group_id, approved enum('0','1'))`.
  This single table encodes **both** confirmed membership and a pending join
  request: a row with `approved = '0'` *is* the join request; there is no
  separate requests table. `get_group_requests()` (`groups.php:698`) simply
  selects `groups_members` rows with `approved = '0'`.
- **`groups_categories`** — taxonomy (supports sub-categories; see
  `get_categories("groups_categories", ...)`).
- **`groups_invites`** — `(group_id, user_id, from_user_id)`. A direct,
  single-recipient invite independent of the open join-request flow; accepting
  is implicit (joining the group clears it via the `groups_members` uniqueness
  check), no separate "invite acceptance" row state.
- **`groups_members_answers`** (`install.php:1290`) — `(group_id, user_id,
  answers TEXT, time)`. **Confirmed**: this is exactly a join-request
  screening/gate feature. `answers` stores a JSON-encoded array of
  `{question, type, answer}` (see `validate_group_answers()`,
  `groups.php:924`). One row per (group, user) — `ON DUPLICATE KEY UPDATE` is
  used when re-submitting, and the row is deleted once the request is
  accepted/declined/withdrawn (`delete_group_answers()`).
- **`groups_questions`** (`install.php:1303`) — `(question_id, group_id,
  question_text, question_type enum('text','radio','checkbox','select'),
  question_options JSON, question_required, question_order)`. Up to 10
  questions per group, up to 20 options each (enforced in
  `save_group_question()`, `groups.php:836-893`). These only take effect when
  `group_privacy != 'public'` AND `group_questions_enabled = '1'`.

## 2. Privacy levels and what they gate

Three privacy levels, identical vocabulary to Events (`secret|closed|public`):

| Privacy | Visibility to non-members | Join behavior |
|---|---|---|
| `public` | Listed/visible to everyone; posts visible | `group-join` auto-approves (`class-user.php:2551`) |
| `closed` | Listed, but content hidden from non-members (`group.php:102-108` forces `view=members` for non-members) | Join creates a **pending** `groups_members` row (`approved='0'`); optionally gated by screening questions |
| `secret` | Not even visible/discoverable — `group.php:92-101` returns 404 to non-members/non-invitees (except via a direct invite, which forces `view=members`) | Same pending-join flow as `closed` |

Important nuance: the **group admin always auto-approves on joining their own
group** (`class-user.php:2554`), and existing group admins can also toggle
privacy to `public` at any time, which *auto-approves every pending request in
bulk* and deletes all outstanding screening answers
(`groups.php:395-406`, edit_group "settings" case).

## 3. Membership lifecycle (state machine, from `connect_run()`)

All transitions go through `$user->connect($do, $id, $uid, $args)` — a single
generic dispatcher shared by Groups/Pages/Events (`class-user.php:2136`).
Group-relevant `$do` values:

- `group-join` — insert `groups_members` row. `approved` is computed
  server-side (public → `1`; group admin joining own group → `1`; otherwise
  `0`). If not approved and `group_questions_enabled`, `args['answers']` is
  required and validated via `validate_group_answers()` (throws
  `ValidationException` if a required question is unanswered); answers are
  persisted to `groups_members_answers`.
- `group-leave` — deletes the `groups_members` row. If it was a pending
  request, also deletes the pending-request notification sent to the admin
  and the screening answers; if approved, decrements `group_members`.
- `group-invite` — viewer must already be an **approved** member; inserts
  `groups_invites`, notifies target (`group_invitation`).
- `group-accept` / `group-decline` — admin-only actions on a pending
  (`approved='0'`) `groups_members` row; accept flips `approved='1'`,
  increments counter, deletes screening answers, notifies the requester.
- `group-admin-addation` / `group-admin-remove` — promote/demote a member to
  admin via `groups_admins`. Requires the actor to already be an admin (or be
  the super-admin `group_admin`). **The super admin (`group_admin` column)
  can never be removed as admin** — explicit guard
  (`class-user.php:2761-2763`).
- `group-member-remove` — admin kicks a member: removes both `groups_admins`
  and `groups_members` rows, decrements counter. Same super-admin protection.
- `group-boost` / `group-unboost` — paid promotion, gated by
  `can_boost_groups` package permission; separate from privacy/membership.

Role model is therefore effectively **3 tiers**, encoded across 2 tables + 1
column, not an explicit roles table:
1. **Super admin** — the `groups.group_admin` user id. Exactly one. Cannot be
   demoted or removed by anyone (not even other admins).
2. **Admin** — any row in `groups_admins`. Can edit settings, manage
   members/requests, manage questions, promote/demote other admins (except
   the super admin), moderate posts.
3. **Member** — row in `groups_members` with `approved='1'`.
   (A `approved='0'` row is a non-member "applicant", not a role.)

There is no moderator role distinct from admin inside a group — site-wide
admins/moderators (`user_group < 3`) are separately granted edit/delete
rights on **any** group regardless of membership (`groups.php:303-308`,
`462-467`).

## 4. Other group-gated features surfaced in `group.php`

- **Pinned post** per group (`group_pinned_post`).
- **Post approval queue**: if `group_publish_approval_enabled`, posts land
  with `group_approved='0'`; only admins see all pending, members see only
  their own (`groups.php:140-143`, `1000-1006`).
- **Group chatbox**: an attached realtime conversation gated to approved
  members only (`i_joined == "approved"`), reusing the same conversation
  engine used for pages/private messaging and events.
- **Group-scoped events**: `events.event_group_id` links events to a group;
  event privacy is forced to mirror the group's privacy (`public` groups →
  public events, else `secret` — see Events doc). Deleting a group cascades
  to delete its events.
- **Monetization**: subscription plans scoped to the group, with a
  `needs_subscription` gate on photos/videos/events/listings for non-admin,
  non-subscribed members of `user_group == 3` (regular users) when the site
  owner's monetization permission is on.
- **Reviews**, **listings/marketplace posts**, **albums**, **search within
  group** — all delegate to the generic `get_posts()`/`get_reviews()`/etc.
  helpers scoped by `group_id`, i.e., Groups are a *content container* layered
  on top of the generic posts/media system, not a parallel content model.

## 5. Security observations

- All SQL is parameterized through a `secure()` escaping helper — no raw
  string interpolation of user input seen in the group flows reviewed.
- Authorization checks are **duplicated per entry point**: `group.php`
  (view-layer gate) and `class-user.php`/`groups.php` trait (mutation-layer
  gate) both re-check privacy/adminship independently, which is defense in
  depth but also a maintenance burden — any new mutation must remember both
  checks.
- The super-admin-cannot-be-removed invariant is enforced only at the
  application layer (explicit `if ($uid == $group['group_admin'])` guards in
  three different `connect_run()` branches) — there is no DB constraint
  backing it; a direct DB write could violate it.
- `group_privacy` transitions are not audited (no log of who changed privacy
  or when) beyond the generic site activity, which matters since switching to
  `public` silently approves every pending request.

## 6. Laravel-equivalent design recommendation

Recommend modeling Groups as a **first-class `Group` model**, not a
polymorphic "Community" abstraction shared 1:1 with Pages — the two verticals
diverge too much in semantics (approval-gated membership + screening
questions + roles vs. Pages' open, role-light "like" model) to share a single
membership table cleanly. However, pull the *common mechanics* into shared,
composable pieces used by Groups, Pages and Events alike:

- `HasAdmins` trait/interface backed by a single polymorphic
  `community_admins` table (`admins_id`, `admin_user_id`, `community_type`,
  `community_id`) — replaces the three near-identical `groups_admins` /
  `pages_admins` / (events have no admins table, single `event_admin` column)
  patterns, and is a good place to introduce a real `role` enum
  (`owner|admin|moderator`) instead of binary presence.
- A `Membership` model (polymorphic: `memberable_type`, `memberable_id`,
  `user_id`, `status` enum(`pending|approved|invited|declined`)) to unify
  `groups_members` + `groups_invites` into one state machine instead of two
  tables with overlapping meaning — this directly fixes the current design
  smell where "pending member" and "has an open invite" are tracked in
  different tables that can't trivially reference each other.
- Group-specific screening: keep `GroupJoinQuestion` and
  `GroupJoinQuestionAnswer` as Group-only models (JSON `answer` column,
  `required` boolean) rather than generalizing — screening questions are not
  a Pages/Events concept in Sngine and forcing a shared schema there would add
  needless flexibility.
- Use a real Laravel enum/cast for `privacy` (`Public|Closed|Secret`) and
  push the privacy → visibility and privacy → auto-approval rules into a
  `GroupPolicy`/`GroupMembershipService` instead of scattering them across
  controller-equivalents and the model as in Sngine's `group.php` +
  `connect_run()` split.
- Replace the denormalized `group_members` counter with a DB-level counter
  cache (Laravel's `withCount()` or an observer-maintained column) guarded by
  the same increment/decrement discipline Sngine already follows, to avoid
  drift.
- Model the super-admin invariant as a genuine constraint: either disallow
  deleting/demoting the `owner_id` row at the query-builder layer
  (model boot-time guard) *and* a DB trigger/check, rather than relying on
  scattered `if` guards.
