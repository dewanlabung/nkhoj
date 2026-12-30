# Notifications & Realtime Infrastructure (Sngine v5.1) — Reverse-Engineering Notes

Scope: `notifications.php` (page controller, read in full), the
`NotificationsTrait` (`includes/traits/notifications.php`, ~2300+ lines),
`includes/functions-push.php` (1021 lines, Firebase/FCM path), the OneSignal
helpers inside `includes/functions.php` (~line 2900+), `RealTimeTrait`
(`includes/traits/realtime.php`, 46 lines), `includes/functions-sockets.php`
(246 lines, PHP-side socket helpers), and both realtime server
implementations under `sockets/php/socket.php` (phpsocket.io/Workerman,
~1020 lines) and `sockets/node/socket.js` (Node socket.io, similar size).

## 1. Three independent, parallel delivery channels

Every notification-worthy event funnels through one call:
`$user->post_notification($args)` (`notifications.php:969`), which
internally calls `post_notification_send()`. That single call fans out to
**up to four** independent channels, each individually toggleable by the
admin and gated per-recipient by their own settings:

1. **In-app notification row** — always inserted into `notifications`
   (unless the event is `chat_message`, which is deliberately excluded from
   this table — chat has its own inbox UI) plus an increment of
   `users.user_live_notifications_counter` and
   `user_live_notifications_lastid` (`notifications.php:1042-1046`).
2. **Push notification** — OneSignal *or* Firebase Cloud Messaging,
   mutually exclusive **per logical app**, decided by `push_provider($app)`
   (see §4).
3. **Email** — via `_email()` (`includes/functions-messaging.php:26`),
   gated by `system['email_notifications']` plus a per-action admin toggle
   and a per-recipient preference column (e.g. `email_friend_requests`).
4. **Realtime socket push** — a *separate* code path, not driven through
   `post_notification()` at all: Socket.IO events emitted directly by
   `sockets/php/socket.php` / `sockets/node/socket.js` in response to a
   client action (send message, react, typing, call). This is what makes
   chat feel instant while the "Notifications" bell is effectively
   **polling-based** (see §5).

## 2. In-app notification catalogue (verified by enumerating the `switch`
in `get_notifications()`)

`get_notifications()` (`notifications.php:24`) is both the fetch query *and*
the per-action rendering table (icon, URL, message string) for the bell
dropdown; `post_notification_send()` has a **second, independent** copy of
the same switch (`notifications.php:~1060-1710`) used to build the push/
email payload — these two switches are kept in sync by hand and are a
noteworthy duplication risk for anyone patching notification copy.

Verified ~80 distinct `action` values, grouped by source trait (grepped
across `class-user.php` traits and this file). A representative, non-exhaustive
sample by category:

- **Social graph**: `friend_add`, `friend_accept`, `follow`,
  `subscribe_user`/`subscribe_profile`, `subscribe_page`, `subscribe_group`,
  `poke`, `profile_visit`, `dating_match`, `dating_priority_message`.
- **Content engagement**: `react_like/love/haha/yay/wow/sad/angry` (shared
  across posts/photos/comments/replies/stories/forum threads via a
  `node_type` discriminator), `comment`, `reply`, `share`, `vote` (poll),
  `mention` (post/comment/reply/story), `wall`, `collaborative_post`,
  `merit_received`.
- **Messaging/monetization**: `chat_message` (suppressed from the bell,
  drives the chat badge only), `chat_message_paid`, `paid_message`,
  `paid_post`, `tip_sent`, `money_sent`, `gift`.
- **Groups/Pages/Events**: `group_join`, `group_add`, `group_accept`,
  `group_invitation`, `group_admin_addation`, `group_post_pending`/
  `group_post_approval`, mirrored `event_*` and `page_*` variants
  (`page_invitation`, `page_admin_addation`, `page_message`, `page_event`),
  plus `*_review`/`*_review_reply` for groups/pages/events/posts.
  `forum_reply`.
- **Commerce**: `market_order`, `market_order_status_updated`,
  `market_order_tracking_updated`, `market_order_delivered` (+ `_system`
  variants for automated digital delivery), `market_outofstock`,
  `job_application`, `course_application`, `funding_donation`.
- **Wallet/withdrawal lifecycle**: `*_withdrawal` / `*_withdrawal_approved`
  / `*_withdrawal_declined` across `bank_transfer`, `wallet_withdrawal`,
  `affiliates_withdrawal`, `points_withdrawal`, `market_withdrawal`,
  `funding_withdrawal`, `monetization_withdrawal`.
- **Moderation/admin/system**: `report`, `verification_request(_approved|
  _declined)` (+ `_page_` variants), `pending_post(_approved)`,
  `pending_user(_approved)`, `profile_photo_pending/approved/declined`,
  `dating_photo_pending`, `mass_notification`, `new_login`,
  `support_ticket_created/updated/replied`, `async_request`,
  `video_converted`.
- **Payments/subscriptions**: `ccbill_complete/failed`,
  `coinpayments_complete`, `package_renewed`, `package_renewal_failed`,
  `package_renewal_stopped`, `pending_payment_approved`.
- **Ads**: `ads_campaign_added/edited/approved/declined`.
- A `default:` branch calls `apply_filters('notification_render', ...)` /
  `apply_filters('notification_push', ...)` so **plugins can register new
  notification types** without touching core — this is the documented
  extension point (used by e.g. a hypothetical paid plugin).

Each `notifications` row carries a generic `(from_user_id, from_user_type
enum('user','page'), action, node_type, node_url, notify_id, message)`
tuple; `node_url` typically holds an entity ID (and sometimes an appended
`-[guid=]...` suffix purely to defeat a uniqueness constraint elsewhere —
stripped back out at render time). This is a fully generic/polymorphic
"activity" row shape, not per-type tables.

## 3. Push notification pipeline — dual-provider architecture

**Verified: two independently wired, mutually-exclusive-per-app push
providers coexist in the same codebase.** Which one fires for a given
logical "app" (`web`, `webview` = native wrapper app, `timeline` = a
separate native app build, `messenger` = chat-only native app) is decided
by `push_provider($app)` (`functions-push.php:20`): Firebase is used **only**
if `system['firebase_enabled']` is on *and* that specific app's provider
setting (`push_provider_web`/`push_provider_timeline`/
`push_provider_messenger`) is explicitly set to `'firebase'`; otherwise it
falls back to OneSignal. This lets an operator run, e.g., web push on OneSignal
while the native timeline app uses Firebase.

### OneSignal path (legacy/default)

- Client registers a OneSignal "player id" via
  `includes/ajax/users/push_notifications.php` →
  `update_session_onesignal_id()` (`notifications.php:2195`), stored on
  `users_sessions.session_onesignal_user_id` — **keyed by session, not by
  device table**, so multiple logged-in sessions (web tab + mobile app) each
  get their own player id row.
  `OneSignalSDKWorker.js`/`OneSignalSDKUpdaterWorker.js` at the site root are
  the OneSignal browser service-worker shims (confirmed present, not
  referenced elsewhere in server code — purely client-side SDK plumbing).
- Server-side send is `onesignal_notification($send_to, $notification,
  $type)` (`functions.php:2914`) — a direct `POST
  https://onesignal.com/api/v1/notifications` with `include_player_ids`,
  using **one of three separate OneSignal App IDs/API keys**
  (`onesignal_app_id`/`onesignal_timeline_app_id`/
  `onesignal_messenger_app_id`) depending on target app — i.e. OneSignal is
  configured as three distinct OneSignal "apps" in the admin panel, one per
  native client.
- Fan-out happens inline inside `post_notification_send()`
  (`notifications.php:~1718-1742`): it loops every `users_sessions` row for
  the recipient that has a OneSignal id, and for web sessions sends once,
  for native sessions sends to every configured native-app OneSignal App ID
  that applies (chat messages additionally hit the `messenger` app).
  **This is a synchronous, blocking HTTP call made on the request thread
  that triggered the notification** — no queue.

### Firebase (FCM v1) path (newer)

- Devices are registered into the dedicated **`users_push_devices`** table
  (`install.php:5532`: `device_id, user_id, session_id, token, app
  enum('web','webview','timeline','messenger'), platform
  enum('web','android','ios'), last_seen, last_sent, fail_count, topics`) via
  `push_device_register()`/`push_device_remove()`
  (AJAX handlers `firebase_register`/`firebase_remove` in
  `includes/ajax/users/push_notifications.php`).
- Uses FCM's **HTTP v1 API** with a Google service-account JSON
  (`firebase_service_account()`), minting short-lived OAuth2 access tokens
  via a hand-rolled JWT bearer assertion (`firebase/php-jwt`,
  `firebase_access_token()`) cached ~55 minutes via the generic
  `system_cache_*` file cache.
- **Two send strategies**: (a) direct per-device token send via
  `push_notify()`→`push_queue()` for normal personal notifications, batched
  with `curl_multi` (50 at a time) in `firebase_send()`; (b) **topic/segment
  send** for mass notifications (`push_mass_notification()`) — every device
  is subscribed server-side to a set of FCM topics encoding app + user group
  + custom group + subscription tier + package id
  (`push_topics()`/`push_topics_sync()`), letting an admin broadcast to
  "all Pro users" etc. without enumerating devices.
- **Deferred/queued, not purely synchronous**: `push_queue()` buffers
  messages in a static array and registers a `register_shutdown_function`
  (`push_flush_register()`) so sends happen *after* the HTTP response is
  flushed to the client (`fastcgi_finish_request()`/`litespeed_finish_request()`)
  — i.e. Firebase push is fire-and-forget post-response, while OneSignal (as
  noted above) is still blocking inline. On CLI (cron context) sends are
  immediate/synchronous instead, since there's no request to finish.
- Failure handling prunes dead tokens automatically: FCM `UNREGISTERED`/
  `SENDER_ID_MISMATCH`/404 responses delete the device row immediately;
  other failures increment `fail_count` and the row is dropped after 5
  consecutive failures (also swept by a 270-day-inactivity cron job,
  `push_devices_cleanup()`, called from `cronjob.php`).

### Category-level opt-out

`push_category($action)` (`functions-push.php:68`) buckets every action into
~9 coarse categories (`push_chat_messages`, `push_post_likes`,
`push_post_comments`, `push_post_shares`, `push_wall_posts`,
`push_mentions`, `push_friend_requests`, `push_follows`, `push_system`,
falling back to `push_groups_pages_events` or `push_other`); `push_allowed()`
checks a per-recipient boolean column named identically to the category plus
a master `push_enabled` kill switch — this is the data model behind the
user's notification-preferences settings page.

## 4. Realtime infrastructure — Socket.IO over **two interchangeable server
implementations**, admin-selectable

**Verified, not assumed:** Sngine ships *two complete, parallel*
implementations of the same realtime server and the admin picks one via
`system['socket_server']` (`'nodejs'` vs. anything else = PHP default):

- **PHP implementation** — `sockets/php/socket.php` (built on
  `workerman/phpsocket.io` ^2.2, per `composer.json`), bootstrapped by
  `sockets/php/loader.php` (reuses the exact same app bootstrap as the web
  app: `functions.php`, `class-user.php`, DB/system/smarty init — the
  socket process shares the main app's business logic directly, including
  calling the same `ChatTrait`/`CallsTrait` methods).
- **Node.js implementation** — `sockets/node/socket.js` (Node's own
  `socket.io`), bootstrapped by `sockets/node/loader.js`, with a parallel
  `sockets/node/libs/` reimplementation of the DB/system/i18n bootstrap
  (`init_db_connection`, `init_system`, `init_i18n`) — this is a **second,
  independently maintained port of the business logic**, not a thin proxy
  to PHP. The `docker/php/docker-entrypoint-node.sh` entrypoint auto-runs
  `npm install` for `sockets/node` on container boot if its `node_modules`
  are missing, implying Node is a supported/expected deployment option
  alongside PHP, though `docker/docker-compose.yml` itself defines no
  dedicated socket-server *service/container* — the socket process is
  instead started/stopped/restarted on demand by the admin panel via
  `socket_io_action()` (`includes/functions-sockets.php:49`), which
  `shell_exec`s either `php sockets/php/socket.php start -d` or `node
  sockets/node/socket.js start -d` depending on the same `socket_server`
  setting, plus configurable `nodejs_bin_path`/`php_bin_path`. **This means
  the realtime server is not container-orchestrated out of the box; it's a
  long-running daemon the PHP admin UI spawns via shell.**
- **`apis/node/`** — confirmed to contain only a 1-byte placeholder
  `index.html`; it is **not** a realtime/API implementation, just an empty
  directory kept out of web-server directory listings (same pattern as
  `webhooks/index.html`, see `webhooks.md`).

### What actually happens over the socket, verified by grepping every
`->emit(` / `->on(` call in `sockets/php/socket.php`

- **Auth/connection**: client connects with a `jwt` handshake query param;
  server does `new User($jwt)` to resolve identity (same `User` class the
  web app uses), joins the socket to a room named after the user's own
  `user_id` (so any other process can target "all of this user's open
  sockets/tabs" by emitting to that room), and broadcasts
  `event_server_user_online` to the viewer's online friends/followings on
  connect and `event_server_user_offline` on disconnect — i.e. **presence**
  (online/offline) is a genuine push event, not polled, but scoped to
  friends/follows only (`get_friends_or_followings_ids()` ∩
  `get_all_sockets_user_ids($io)`).
- **Typing indicators** — `event_client_typing` → `handle_typing_change()`
  (`includes/functions-sockets.php:126`) maintains an in-memory
  `$GLOBALS['room_typing_list']` per conversation room (long-running process
  — explicitly why `SOCKET_SERVER` is defined to disable any per-request
  caching assumptions elsewhere in shared code) and re-broadcasts
  `event_server_typing` to the rest of the room, **also persisting**
  `conversations_users.typing`/`pages_conversations.typing` so a REST-polled
  client (e.g. one without a socket connection) still eventually sees it.
- **Messaging**: `event_server_message_received`,
  `event_server_message_reacted`, `event_server_message_deleted`,
  `event_server_message_pinned`, `event_server_seen`, `event_server_color`
  (conversation accent color change), `event_server_conversation_updated`,
  `event_server_delete_conversation`, `event_server_leave_conversation`,
  `event_server_chatbox_opened`/`_closed` — each emitted either to a
  `conversation_<id>` room or targeted at specific online recipients'
  personal rooms via `get_all_sockets_by_user_id()`
  (`includes/functions-sockets.php:103`); a Page-conversation variant
  (`event_server_page_message_received`) fans out to every page admin's
  socket.
- **Calls**: `event_server_call_received`/`_canceled`/`_declined`/`_ended`/
  `_answered` — pure signaling relay layered on top of the
  `conversations_calls` state machine described in `messaging.md` §5; the
  socket layer is what actually "rings" the callee's open tab in real time,
  while `check_new_calls()` (polling) is the fallback for a client with no
  live socket.
- **Livestream/community**: `event_server_live_comment`,
  `event_server_live_reaction`, `event_server_live_moderation` (scoped to a
  `live_<post_id>`-style room, confirmed by the `$room` variable pattern),
  and **forum** realtime (`event_server_forum_reply`,
  `event_server_forum_reaction`) on `forum_thread_<id>` rooms.
- Every handler is wrapped to call `spam_socket_restricted($user)`
  (`$spam_guard`) before processing, emitting `event_server_error` with a
  `modal: true` flag the client renders as a blocking dialog when a
  shadow-restricted user tries a realtime action.

### What is *not* realtime (confirmed polling-based)

- The notification **bell counter** itself
  (`user_live_notifications_counter`/`lastid`) and the chat **unread
  counter** (`user_live_messages_counter`/`lastid`) are plain columns on
  `users`, reset by `RealTimeTrait::reset_realtime_counters()`
  (`includes/traits/realtime.php`) when the respective page is opened. There
  is no socket event that decrements these live as a side-channel — the
  client is expected to **poll** an endpoint (not opened in this pass, but
  the `user_live_*_lastid` fields exist specifically to let a polling
  request cheaply ask "is there anything after lastid I already have") and
  the socket's `event_server_message_received`/friends-presence events are
  a *complementary*, best-effort instant layer on top, not the counters'
  source of truth. In other words: **sockets make already-open chat threads
  instant; the notification bell and badge counts fall back to classic
  short-interval AJAX polling** when no realtime event matches exactly what
  changed (e.g. a `react_like` on a post has no corresponding
  `event_server_*` emit at all in the grepped list — only chat/calls/live/
  forum are wired to sockets; the generic notification feed is poll-only).

## 5. Laravel equivalent

- **Notification abstraction**: replace the single giant
  `post_notification_send()` switch with Laravel's native multi-channel
  `Notification` classes — one notification class per `action` (or a
  generic `ActivityNotification` parameterized by action+payload for the
  long tail), each declaring its own `via()` channels
  (`['database', 'broadcast', OneSignalChannel::class or FcmChannel::class,
  'mail']`). This directly replaces the hand-synced "two copies of the same
  switch" problem (`get_notifications()` render switch vs.
  `post_notification_send()` push/email switch) with one `toArray()`/
  `toMail()`/`toBroadcast()` per class — a single source of truth per
  notification type.
- **Push providers**: implement both as Notification Channels
  (`OneSignalChannel`, `FcmChannel`) selected by a config-driven strategy
  mirroring `push_provider($app)`; use Laravel's queue (`ShouldQueue`) for
  **both** instead of Sngine's inconsistent blocking-OneSignal-vs-deferred-
  Firebase split — queue every push unconditionally so a slow OneSignal/FCM
  call never adds latency to the triggering request.
  Keep the FCM topic/segment broadcast feature (`push_topics_sync`) as a
  dedicated `BroadcastMassNotification` job rather than per-notification
  logic.
- **Device/session registration**: a `push_subscriptions` table (replacing
  both `users_sessions.session_onesignal_user_id` *and*
  `users_push_devices`) keyed by `user_id` + `provider` + `token`, so there
  is one unified device-registration model instead of two incompatible ones.
- **Realtime**: Laravel Reverb (or Pusher-compatible) + Laravel Echo on the
  frontend. Map Sngine's socket event catalogue 1:1 onto broadcast events:
  `MessageSent`→private channel `conversation.{id}`, `UserTyping`→same
  channel (whisper event, no DB write needed — Echo "whispers" are a drop-in
  replacement for the `room_typing_list` in-memory map), `UserOnline`/
  `UserOffline`→Presence channel per user's friend graph (Echo's native
  Presence Channels replace the manual "intersect friend ids with connected
  socket ids" logic entirely), `CallRinging`/`CallAnswered`/etc.→private
  channel `calls.{user_id}`. Critically: **also broadcast the
  like/comment/follow/etc. events that Sngine left poll-only** — with Echo
  this costs nothing extra once the infrastructure exists, closing the gap
  between "chat feels instant" and "the bell doesn't" that exists in the
  original.
- **Server choice**: standardize on one realtime server (Reverb, horizontally
  scalable via Redis), eliminating the PHP-vs-Node dual-implementation
  maintenance burden entirely — Sngine's two parallel codebases
  (`sockets/php` and `sockets/node`) exist for deployment flexibility across
  customers' hosting constraints (shared hosting without Node vs. a proper
  VPS), a constraint that doesn't apply to a from-scratch Laravel app you
  control end-to-end.
- **Counters**: keep `user_live_*_counter` as an optimization (cache layer /
  Redis counter incremented by the same event listener that broadcasts),
  but make it *driven by* the broadcast event rather than a side effect
  baked into the notification-send method, so adding a new notification
  type automatically gets correct counters without manual wiring.
