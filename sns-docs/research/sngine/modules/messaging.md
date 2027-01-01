# Private Messaging (Sngine v5.1) — Reverse-Engineering Notes

Scope: `messages.php` (page controller, 95 lines, read in full), the
`ChatTrait` (`includes/traits/chat.php`, 2927 lines — this is the real home of
conversation/message logic, **not** `includes/functions-messaging.php`, which
is misleadingly named and actually only contains email/SMS transport helpers
— `_email()`, `sms_send()`, Twilio/BulkSMS/Infobip/MSG91 senders) and the
`CallsTrait` (`includes/traits/calls.php`, 404 lines). All DB access is raw
`mysqli` via `$db->query(sprintf(...))` with a `secure()` escaping helper — no
query builder/ORM.

## 1. Data model (verified from `install.php` CREATE TABLE statements)

- **`conversations`** (`install.php:402`) — `conversation_id`,
  `last_message_id` (denormalized pointer, used to sort inboxes and as a
  cursor), `pinned_message_id`, `color` (per-user? no — per-conversation
  accent color, `color` column), `name` (custom group title override),
  `node_id` + `node_type` (nullable). `node_type` is the polymorphic
  discriminator: `NULL` = normal 1:1/group DM, `'group'`/`'event'` = a
  **chatbox** bound to a group/event (not a DM), `'page'` = a customer↔Page
  conversation.
- **`conversations_users`** (`install.php:519`) — `(conversation_id,
  user_id, seen, typing, deleted)`, one row per participant. **Group
  messaging is a first-class feature**: `get_mutual_conversation_id()`
  (`chat.php:917`) matches on the *exact set* of participant rows via `GROUP
  BY ... HAVING COUNT(*) = N`, and `add_conversation_user()` /
  `remove_conversation_user()` (`chat.php:2218-2277`) let a member add/remove
  participants in an existing multi-party (non-node) conversation, capped at
  10 recipients (`chat.php:2225`). A conversation with `recipients_num > 1`
  is rendered as a named group ("A, B & N more", `chat.php:591`) and can be
  renamed via `rename_conversation()` (128-char limit). `seen`/`typing`/
  `deleted` are **per-user, per-conversation** flags — there is no separate
  read-receipt table; "seen" is a boolean on the membership row, not a
  per-message watermark (see §3).
- **`conversations_messages`** (`install.php:441`) — one row per message:
  `message`, legacy single-attachment columns (`image`, `gif`, `video`,
  `voice_note` — still written for backward compat but superseded by the
  media table below), `product_post_id` (shared marketplace listing),
  `story_id` (reply-to-story), `reply_to` (self-referencing quote/reply),
  `call_id` (links a logged call into the thread, FK into
  `conversations_calls`), `spam_hidden` (shadow-ban flag, see §6), seven
  `reaction_<type>_count` denormalized counters, and the **paid-message**
  columns `is_paid`, `message_price`, `paid_text`, `paid_image`, `for_adult`.
- **`conversations_messages_media`** (`install.php:477`) — `(message_id,
  media_type enum('photo','video','audio','file'), source, name, size)`.
  Multiple rows per message (up to `system['chat_max_media']`, default 10,
  enforced in `post_conversation_message()`, `chat.php:1064`). This is the
  current, non-legacy attachment mechanism; `file` entries also carry
  original `name`/`size` for download UI.
- **`conversations_messages_reactions`** (`install.php:505`) — `(message_id,
  user_id, reaction, reaction_time)`, one row per (message, user); reaction
  vocabulary is the same 7-value Facebook-style set used on posts
  (`like/love/haha/yay/wow/sad/angry`).
- **`conversations_messages_paid`** (`install.php:492`) — `(message_id,
  user_id, time)`, an **unlock ledger**: one row per (paid message, buyer)
  recording that a specific user has paid to reveal a specific paid message.
  `is_user_paid_for_message()` checks this table; it is distinct from
  `conversations_messages.is_paid` (which just flags the message as paid)
  and from the wallet transaction itself.
- **`conversations_calls`** (`install.php:418`) — call *signaling* records,
  not media relay: `is_video_call`, `from_user_id`/`to_user_id`,
  `from_user_token`/`to_user_token` (provider access tokens, see §5),
  `room`, `answered`/`declined` flags, `answered_time`/`ended_time`/
  `ended_by`, `created_time`/`updated_time` (the last is used as a liveness
  heartbeat — see "busy" detection below).
- **`pages_conversations`** (`install.php:2043`) — the Page-inbox side of a
  `node_type = 'page'` conversation: `(page_id, conversation_id, user_id,
  seen, typing)`. The customer's own membership still lives in the normal
  `conversations_users` table; this table is purely the admin-facing inbox
  state, so a Page with multiple admins shares one `seen` flag per
  conversation (page-level read state, not per-admin).

## 2. Conversation types & resolution

`get_conversation()` (`chat.php:421`) is the single read path for every
conversation flavor and switches on `node_type`:

- **1:1 DM** (`node_id` null, exactly 1 other recipient) — name/picture taken
  from the other user; `user_is_online` computed from `user_last_seen` vs.
  `system['offline_time']` plus the recipient's `user_chat_enabled` /
  `user_privacy_chat` settings (`user_online()`, `chat.php:23`).
- **Group DM** (`node_id` null, 2+ recipients) — synthesized display name,
  picture is a two-avatar composite (`picture_left`/`picture_right`).
- **Chatbox** (`node_type` = `group`/`event`) — a conversation auto-created
  via `create_chatbox()` (`chat.php:2367`) and lazily joined by
  `get_chatbox()` when a member opens it; `is_chatbox_conversation()` flags
  these so the UI treats them as "join on open" rather than "explicit invite
  only". Paid messages are explicitly **disabled** inside chatboxes
  (`post_conversation_paid_message()`, `chat.php:1632`, "not supported in
  group or event chats yet").
- **Page conversation** (`node_type` = `page`) — asymmetric: viewed as
  `get_conversation($id, false)` from the customer's side (the Page *is* the
  recipient) or `get_conversation($id, true)` from an admin's side (the
  customer is the recipient, resolved through `check_page_adminship()`).
  Message authorship is deliberately obscured from customers: `parse_message()`
  (`chat.php:2519-2537`) blanks out `user_id`/`user_name` and substitutes the
  Page's own identity when `as_page` is false, so customers can never tell
  *which* admin replied; admins see the real `sender_fullname`.

`check_mutual_conversation()` (`chat.php:639`) is the shared entry point used
by `messages.php` to resolve a `cid`/`uid`/`page_id` query param down to an
actual conversation + its first page of messages, and marks it seen as a side
effect.

## 3. "Read receipts" / unread tracking — no per-message watermark

There is **no** `last_read_message_id` per user. Instead:

- `conversations_users.seen` (bool) is the *entire* conversation's read
  state for that participant. Sending a message sets the sender's `seen='1'`
  and flips every other recipient's `seen='0'` (`post_conversation_message()`,
  `chat.php:1268-1272`); opening the thread (`check_mutual_conversation()`)
  flips the viewer's own `seen` back to `'1'`.
  `get_conversation()` then derives a **"seen" name list** for display (who
  among the recipients currently has `seen=1`, i.e. has this thread marked
  read) — this is the closest analog to a "Seen by X" receipt, gated by
  `system['chat_seen_enabled']`.
- Unread **badge counts** are separate denormalized counters on `users`:
  `user_live_messages_counter` (incremented per new message for offline/
  not-yet-notified recipients) and `user_live_notifications_counter`, both
  reset via `RealTimeTrait::reset_realtime_counters()`
  (`includes/traits/realtime.php:23`) — e.g. opening `/notifications` calls
  `reset_realtime_counters('notifications')`, which also bulk-sets
  `notifications.seen = '1'` for that user (the *only* place the
  `notifications.seen` column — distinct from `conversations_users.seen` — is
  touched).
- Typing indicators are also a boolean column (`conversations_users.typing` /
  `pages_conversations.typing`), flipped by the socket layer (see
  `notifications-realtime.md` §3) and cleared immediately after a message is
  posted.

**Laravel-architecture implication:** a true multi-recipient "read at"
timestamp (needed for per-message delivery/read receipts a la WhatsApp) does
not exist here even for groups — Sngine only tracks "has this user seen *the
conversation as it currently stands*", which degrades for group chats (you
cannot tell which message a given member last read, only whether they are
currently caught up).

## 4. Message send pipeline — `post_conversation_message()` (`chat.php:948`)

Single, large transaction-free (no explicit `BEGIN`/`COMMIT`; relies on
MySQL autocommit) method handling every send scenario. Order of operations:

1. Spam gate: `spam_user_can('message', ...)` + `spam_check_or_throw()` on
   text content; `spam_is_shadow()` determines if this is a shadow-banned
   user, in which case the message is persisted but marked
   `spam_hidden`/`spam_set_hidden()` and recipients' unread state is **not**
   updated — the sender sees it sent, nobody else does.
2. Story-reply short-circuit: if `story_id` is set, recipients/conversation
   are forced to a DM with the story owner, bypassing normal
   conversation_id/recipients resolution.
3. Upload validation: every media URL/ref is checked with
   `is_valid_upload_source()`; per-admin toggles gate photos/videos/files
   (`chat_photos_enabled`, `chat_videos_enabled` + `can_upload_videos`,
   `chat_files_enabled` + `can_upload_files`); `chat_max_media` caps total
   attachments.
4. Target resolution — three branches: (a) page conversation (customer→Page
   or Page-admin→customer, handles page-inbox auto-create + "notify admins"
   flag), (b) brand-new DM/group via `recipients[]` (dedups against an
   existing mutual conversation first via `get_mutual_conversation_id()`),
   (c) reply into an existing `conversation_id` (re-validates group/event
   chatbox membership via `check_group_membership()`/`check_event_membership()`).
5. **Monetization**: if any recipient has `user_monetization_enabled` +
   `user_monetization_chat_price > 0` (and the pair isn't a confirmed dating
   match, which chats for free — `dating_matched()`), the *first* message to
   start a conversation charges the sender's wallet via
   `wallet_chat_payment()` before the conversation is created. The computed
   `chat_price` is cached on every subsequent `get_conversation()` call so
   re-entering an existing paid thread doesn't re-charge.
6. Privacy gate: `check_recipients_chat_privacy()` enforces each recipient's
   `user_privacy_chat` (`me`/`friends`/`everyone`) and the sender's own
   setting, with a dating-match bypass.
7. Insert message row + media rows, update `conversations.last_message_id`,
   bump `users.user_live_messages_counter`/`user_live_messages_lastid` for
   every *non-deleted* recipient, call `post_notification()` per recipient
   with `action='chat_message'` (and `'page_message'` for page-admin fanout),
   clear the sender's typing flag, fire `do_action_safe('message_sent', ...)`
   for plugins.

### Paid (pay-per-unlock) messages

`post_conversation_paid_message()` (`chat.php:1526`) is a **separate**,
narrower entry point — not a flag on the normal send call. Differences from
a normal message: requires `can_monetize_content` + `user_monetization_enabled`
on the sender; requires **at least one** media attachment (photo(s), one
video, one audio, or one file) plus a `message_price > 0` (capped by
`monetization_max_paid_post_price`); disallowed in group/event chatboxes;
inserts with `is_paid='1'`. Unlocking is lazy: `parse_message()`
(`chat.php:2631-2680`) computes `needs_payment` per-viewer at render time —
the author/any moderator always sees it unlocked; everyone else needs a row
in `conversations_messages_paid` (purchase presumably driven by a separate
wallet-debit AJAX action not covered by the files read for this doc,
`action='paid_message'`/`'chat_message_paid'` notification types confirm a
purchase event exists). An optional adult-content gate (`for_adult`) also
blurs/locks media behind age verification independent of payment.
**Assumption** (not directly traced in this pass): the actual "buy this
message" AJAX handler lives under `includes/ajax/` and was not opened.

## 5. Audio/video calls (`CallsTrait`, `includes/traits/calls.php`)

`conversations_calls` is pure **signaling state** — no media ever flows
through the PHP app. `create_call($type, $to_user_id)` (`calls.php:56`):

1. Validates call type against admin toggles (`audio_call_enabled`/
   `video_call_enabled`) and per-user permissions
   (`can_start_audio_call`/`can_start_video_call`).
2. Checks target exists, isn't blocked, chat-privacy allows it, is online
   (`user_last_seen` within `offline_time`), and isn't already busy — "busy"
   is detected generically as *any* `conversations_calls` row involving that
   user with `declined='0'` and `updated_time` within the last 40 seconds
   (`calls.php:106,111` — the 40-second window is a hardcoded liveness TTL
   that the client must keep refreshing via `update_call()`/heartbeats).
3. Monetization: optional per-minute-equivalent flat `user_monetization_call_price`
   wallet pre-check (actual debit happens on `answer_call()` via
   `wallet_call_payment()`, i.e. the **callee** triggers the charge by
   answering, not the caller by dialing).
4. **Provider-agnostic token minting** — `system['audio_video_provider']`
   selects one of three SDKs (all present in `composer.json`):
   `twilio/sdk` (Twilio Video JWT grant), `agence104/livekit-server-sdk`
   (LiveKit access token), or `taylanunutmaz/agora-token-builder` (Agora RTC
   token via `agora_token_builder()`). A random opaque `room` name is shared
   by both parties; separate caller/callee tokens are minted and stored
   verbatim in `from_user_token`/`to_user_token` for the client SDK to join
   the room. **No self-hosted media server** — Agora/Twilio/LiveKit are all
   third-party SaaS; Sngine is strictly the signaling/authorization layer.
5. The actual call *invite* (ringing) is **not** pushed through this method
   — it only persists the row. Ringing/cancel/decline/answer propagation is
   the socket layer's job (`sockets/php/socket.php` `event_client_call_*`
   handlers — see `notifications-realtime.md`); `check_new_calls()`
   (`calls.php:375`) additionally provides a **polling fallback**: "any
   call to me created in the last 40s, still unanswered/undeclined" — used
   presumably when sockets are unavailable.
6. On decline/hangup, `log_call()` (`calls.php:270`) retroactively inserts a
   zero-content `conversations_messages` row with `call_id` set, so the call
   shows up as a message bubble ("Missed call"/"Video call · 2:14") in the
   normal message list — calls and messages share one timeline per
   conversation by design.

## 6. Spam / moderation interaction

`spam_is_shadow()` shadow-bans let a flagged sender keep messaging without
knowing recipients never receive it (`spam_hidden` column,
`spam_set_hidden()`); `spam_user_status()` can also hard-restrict a
"suspected" account to **only reply to existing conversations**, never start
new ones, and a "new account" probation mode
(`spam_probation_chat_friends`) can restrict first-time senders to friends
only. These gates sit in front of every send path, including paid messages.

## 7. Laravel equivalent

- **Schema**: `conversations` (polymorphic `conversable_type`/`conversable_id`
  nullable morph columns replacing `node_type`/`node_id`, `pinned_message_id`,
  `last_message_id` as a denormalized FK maintained by an Eloquent observer
  or a DB trigger-equivalent), `conversation_participants` pivot (`seen_at
  TIMESTAMP NULL` instead of a bare boolean — gives you the per-member "seen"
  state for free while staying compatible with the UI's "seen name list"),
  `messages` (polymorphic `attachable` relation or a dedicated
  `message_media` hasMany for multi-attachment instead of legacy single
  columns), `message_reactions`, `message_unlocks` (replacing
  `conversations_messages_paid`), `calls` (signaling-only, same shape).
- **Group support**: model it as first-class from day one (the pivot already
  supports N participants) rather than retrofitting — avoids Sngine's
  "seen is conversation-wide, not per-message" limitation by optionally
  adding a `last_read_message_id` on the pivot for real per-message read
  state in groups.
- **Send pipeline**: a single `SendMessageAction` (Laravel Action-pattern
  class or an Artisan-friendly invokable) that mirrors the steps above but
  replaces inline spam/privacy checks with dedicated policy classes
  (`MessagePolicy::create`) and event dispatch (`MessageSent` event) instead
  of the direct `post_notification()` call — let listeners handle in-app
  notification rows, push fan-out, and broadcasting independently (see
  `notifications-realtime.md` for the Laravel Notification abstraction).
- **Paid messages**: model as a `Purchasable` trait + `message_unlocks`
  ledger, driven through Laravel Cashier/your wallet service, decoupled from
  the base send pipeline (a decorator/second action, as Sngine already does
  by using a separate method) rather than a conditional branch inside the
  main send path.
- **Calls**: keep provider-agnostic token minting behind a
  `CallProvider` interface (`TwilioCallProvider`, `LiveKitCallProvider`,
  `AgoraCallProvider`) selected by config, exactly mirroring the
  `system['audio_video_provider']` switch — don't couple call records to any
  one SDK's token format. Replace the 40-second "busy" polling heuristic
  with a `calls.status` enum (`ringing|active|ended|missed|declined`) and a
  short-lived cache lock (e.g. Redis key with TTL) rather than inferring
  liveness from `updated_time`.
- **Realtime delivery**: do not reimplement typing/seen/call-signaling as
  raw `$db->query` + manual socket emits — use broadcasting (Echo/Reverb)
  with model events (`MessageSent`, `TypingStarted`, `CallRinging`) on
  private/presence channels scoped per conversation; see
  `notifications-realtime.md` for the full realtime architecture
  recommendation.
