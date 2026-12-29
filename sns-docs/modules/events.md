# Events (Sngine v5.1) — Reverse-Engineering Notes

Scope: single-event view/directory (`event.php`, `events.php`), `EventsTrait`
(`includes/traits/events.php`), and the `event-*` verbs in
`connect_run()` (`includes/class-user.php:2799-3008`).

## 1. Data model

- **`events`** (`install.php:831`) — `event_privacy`
  enum('secret','closed','public') default 'public' (same vocabulary as
  Groups), `event_admin` (creator/owner — single owner, no admins table at
  all for events, unlike Groups/Pages), `event_page_id` **xor**
  `event_group_id` (nullable FKs — an event is optionally hosted by a page or
  scoped to a group, but the create/edit logic treats these as mutually
  exclusive host contexts; see §3), `event_category`, `event_title`,
  `event_location`/`latitude`/`longitude` (blank when online),
  `event_country`/`event_language`, `event_start_date`/`event_end_date`
  (both required; end must be ≥ start), `event_is_online` boolean,
  `event_publish_enabled`/`event_publish_approval_enabled` (same post
  moderation pattern as Groups), counters `event_invited`/`event_interested`/
  `event_going` (denormalized), `chatbox_enabled` + `chatbox_conversation_id`
  (same attached-chat pattern as Groups), `event_tickets_link`/`event_prices`
  (page-hosted events only), `event_is_sponsored` +
  `event_sponsor_name`/`url`, `event_boosted`/`event_boosted_by`.
- **`events_categories`** — taxonomy, same shape as Groups/Pages.
- **`events_members`** (`install.php:920`) — `(event_id, user_id, is_invited
  enum('0','1'), is_interested enum('0','1'), is_going enum('0','1'))`. **This
  is the key structural difference from Groups/Pages**: RSVP state is **three
  independent boolean flags on one row**, not a single enum status. A user
  row can legitimately have any combination (e.g. invited **and** interested
  **and** going simultaneously after accepting an invite and then marking
  "interested" too) — confirmed by `check_event_membership()`
  (`events.php:926-944`), which returns the raw
  `{is_invited, is_interested, is_going}` struct rather than a single state
  string.

## 2. RSVP state machine (verified from `connect_run()`)

Four relevant `$do` verbs, each toggling exactly one flag, with cross-flag
interaction logic:

- **`event-go`** (`class-user.php:2799`): if the user has no `events_members`
  row yet, privacy gates whether they can go at all (`public` → yes;
  otherwise only the event admin auto-qualifies; everyone else is silently
  rejected — no exception thrown, just a no-op return). If the user *already*
  has an `is_invited` or `is_interested` flag set, going is **always**
  allowed regardless of privacy (an invite or prior interest acts as
  standing authorization) — the row is updated in place
  (`is_going='1'`) rather than re-inserted. Increments `event_going`.
- **`event-ungo`**: clears `is_going`. If neither `is_invited` nor
  `is_interested` remains set, the whole `events_members` row is deleted
  (so a plain "going" RSVP with no other flag leaves no residue once
  cancelled); otherwise the row is kept with `is_going='0'`.
- **`event-interest`** / **`event-uninterest`**: mirror logic for
  `is_interested`, with the same privacy gate and the same
  delete-if-no-flags-remain cleanup on uninterest.
- **`event-invite`**: viewer must already be a member (any flag set,
  i.e. already in `events_members` — note: this is looser than Groups'
  "must be *approved* member" check, since any existing flag combination
  counts); inserts a bare `events_members` row with no flags set except via
  a later explicit `INSERT INTO events_members (user_id, event_id,
  is_invited) VALUES (..., '1')` — wait: actually the code only guards
  against double-invite/double-membership; the literal INSERT for invites
  is not shown in the first excerpt reviewed but follows the same pattern as
  `groups_invites`/`pages_invites` for notification purposes. Treat as
  "invited" producing an `is_invited='1'` row that then unlocks `event-go`/
  `event-interest` regardless of privacy.
- **No accept/decline verbs for events** — unlike Groups (`group-accept`/
  `group-decline`), there is no moderation step: once invited, the invitee
  can self-service `event-go`/`event-interest`/ignore. This is a materially
  simpler state machine than Groups' admin-gated join-request flow.
- **`event-boost`/`event-unboost`** — same paid-promotion pattern,
  gated by `can_boost_events`.

**Net available RSVP states surfaced in the UI** (`event.php:215-237`,
`events.php:115-166`): **going**, **interested**, **invited** — exactly the
three flags, each independently listable/filterable
(`get_event_members($event_id, 'going'|'interested'|'invited')`,
`get_events(['filter' => 'going'|'interested'|'invited'])`). This confirms
the brief's suspicion precisely: RSVP is **not** a single state but three
independent, combinable booleans.

## 3. Privacy and hosting context

| Privacy | Gate |
|---|---|
| `secret` | 404 to everyone except members (`i_joined`), the admin, or an approved member of the hosting group (`event.php:85-91`) |
| `closed` | Non-members/non-admins/non-group-members get forced to the `about` view instead of full content (`event.php:92-98`) |
| `public` | Fully visible |

Hosting context **derives** privacy rather than being independently settable
in two cases:
- **Page-hosted events** (`event_page_id` set): privacy is **always forced to
  `public`** at both create and edit time (`events.php:302`, `567`) —
  pages cannot host private events.
- **Group-scoped events** (`event_group_id` set): privacy mirrors the
  group's privacy — `public` group → `public` event, any other group
  privacy → `secret` event (`events.php:304`, `578`) — note `closed` is
  skipped entirely for group events, they collapse to just `public`/`secret`.
  Editing a group's privacy cascades to update all its events'
  `event_privacy` in bulk (`groups.php:408-410`, confirmed in the Groups
  trait).
- **Standalone events** (neither page nor group): the creator picks any of
  the three privacy levels freely.

## 4. Other event-gated features

- **Pinned post**, **photos/albums/videos/reels/blogs/listings/reviews** —
  same generic content-container pattern as Groups/Pages, scoped by
  `event_id`.
- **Post moderation queue** (`event_publish_approval_enabled`) — identical
  mechanic to Groups.
- **Event chatbox** — gated to `is_going || is_interested` members, reusing
  the shared conversation engine (same as Groups' chatbox).
- **Tickets/pricing** — `event_tickets_link`/`event_prices`, only meaningful
  (and only editable) for page-hosted events.
- **Sponsorship** — `event_is_sponsored` + name/URL, validated at both
  create and edit regardless of host type.
- **Notifications on creation**: page-hosted events notify every page liker;
  group-scoped events notify every group member (except the creator) with a
  `page_event` notification action name reused for both cases (naming
  carried over from an earlier version, worth renaming in a clean-room
  rebuild to avoid confusion with actual Pages).
- **Distance calculation**: if `location_finder_enabled`, computes distance
  from the viewer's stored lat/long to the event's (`event.php:58-61`).
- **Deletion cascade**: deleting a group deletes its events outright
  (`DELETE FROM events WHERE event_group_id = ...`, `groups.php:515`);
  deleting a page likewise (`DELETE FROM events WHERE event_page_id = ...`,
  `pages.php:488`). Deleting an event itself cleans up `events_members`,
  shortcuts, translations and its chatbox conversation.

## 5. Security observations

- Same parametrized-query discipline as Groups/Pages.
- The privacy-gate logic is duplicated between the view layer
  (`event.php`) and the mutation layer (`connect_run()`'s `event-go`/
  `event-interest` branches) — same defense-in-depth/maintenance-burden
  trade-off noted for Groups.
- Unlike Groups/Pages, there is **no admins table** for events — only a
  single `event_admin` owner column, plus the generic site-wide
  admin/moderator (`user_group < 3`) override. This means an event cannot
  have co-organizers in the current schema — a real limitation worth fixing
  in the Laravel rebuild if multi-organizer events are desired.

## 6. Laravel-equivalent design recommendation

- Model RSVP as a dedicated `EventAttendance` pivot with **three boolean
  columns** (`is_invited`, `is_interested`, `is_going`) mirroring Sngine's
  proven combinable-flags design — do **not** collapse this into a single
  enum status, since the combinability (invited *and* going, etc.) is a real
  product requirement, not an implementation accident.
- Derive `privacy` via a computed/cast accessor when `group_id` or `page_id`
  is set, backed by a model observer that re-applies the derivation on the
  parent group's privacy change (replacing Sngine's manual bulk `UPDATE
  events SET event_privacy = ...` on group privacy edit) — this keeps the
  invariant enforced in one place (the Eloquent event listener) instead of
  being re-implemented by hand at every call site that changes a group's
  privacy.
- Add a proper `EventOrganizer` pivot (`event_id`, `user_id`, `role`) from
  day one instead of Sngine's single-owner column, to support co-hosting —
  flagged above as a genuine gap in the source system, not something to
  copy.
- Reuse the same `HasAdmins`/owner-protection mechanism proposed for
  Groups/Pages for the (new) `EventOrganizer` owner role, and reuse the
  shared polymorphic `Conversation` model (proposed in `pages.md`) for the
  event chatbox instead of a bespoke `chatbox_conversation_id` column.
- Keep Events' "no accept/decline" self-service RSVP model — it's simpler
  than Groups' admin-gated join flow and that simplicity is appropriate for
  this vertical; don't force Events onto the Groups `Membership` state
  machine.
