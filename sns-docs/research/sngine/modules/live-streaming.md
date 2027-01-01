# Sngine Live Streaming — Provider Integration, Tokens & Moderation

Reverse-engineered from Sngine v5.1 (`sngine/` folder). Line numbers refer to the vendor
source as currently checked out; verify against your copy. Logic is described in
original words, no large verbatim code blocks, per license constraints.

## 1. Providers actually wired (both active, admin-selectable)

Two live-video SDKs are integrated and functional, selected per-install via a single
config switch `$system['live_provider']` (`"livekit"` vs. anything else → Agora is the
default/fallback):

- **Agora** — `taylanunutmaz/agora-token-builder` (composer.json). Used for the
  camera-based "go live" flow when `live_provider != 'livekit'`, and unconditionally for
  the unrelated 1:1 call feature (`includes/traits/calls.php`).
- **LiveKit** — `agence104/livekit-server-sdk` (composer.json). Used when
  `live_provider == 'livekit'`; this is also the **only** provider that supports
  RTMP ingestion from external streaming software (OBS, etc.) — gated separately by
  `$system['live_rtmp_enabled']`.

No other live SDK (no mux, no custom WebRTC SFU) was found referenced in `live.php` or
`includes/`. Both providers' logic lives in one file: `includes/traits/livestream.php`
(1665 lines, a trait mixed into the main `User`/app class), plus the moderation AJAX
endpoint `includes/ajax/live/moderate.php`.

## 2. Token / auth flow for joining a stream

Both providers follow the same shape: **the server always mints a fresh,
role-scoped, time-limited token per request**; no client ever receives the raw API
secret.

### Agora (`agora_token_builder()`, `livestream.php:1626-1642`)
- Inputs: `is_host`, `channel_name` (defaults to a random `get_hash_token()` value if
  omitted), `uid` (random `mt_rand()` if omitted), `is_call` (selects a separate
  app id/certificate pair used only by the 1:1 call feature, keeping call and live
  credentials isolated).
- Role: `RtcTokenBuilder::RolePublisher` for the host, `RoleAttendee` for viewers —
  viewers cannot publish media even if they obtain the token.
- Expiry: fixed 36000 seconds (10 hours) regardless of host/viewer — notably **not**
  shortened for viewer tokens (contrast with LiveKit below).
- Returns `{uid, token, channel_name}`; if `agora_app_id`/`agora_app_certificate` are
  unset, returns `[]` (caller must handle the empty case — live creation would fail
  the subsequent channel-name check in that case).

### LiveKit (`livekit_live_token_builder()`, `livestream.php:1652-1664`)
- Inputs: `is_host`, `room` (random `get_hash_token()` if omitted).
- Identity: deterministic `host_<user_id>` for hosts, `viewer_<user_id>_<random8>` for
  viewers (lets the server later target a specific participant for moderation — see §4).
- Grant: `setRoomJoin()`, `setCanPublish($is_host)` (viewers cannot publish),
  `setCanSubscribe()` (everyone can watch), `setCanPublishData(false)` (no data-channel
  abuse), `setHidden(!$is_host)` (viewers aren't listed as room participants to others).
- Expiry: **TTL is role-dependent** — 36000s (10h) for the host, only 600s (10 minutes)
  for viewers — a materially tighter viewer-token lifetime than Agora's.

### Where tokens are actually issued
- **Host, starting a stream**: `live.php:131-141` (the "Go Live" page) calls
  `livekit_live_token_builder(true)` or `agora_token_builder(true, null, user_id)` to
  hand the host a publish-capable token before any post exists.
- **Host, RTMP/OBS broadcast type**: `live_rtmp_prepare()` (`livestream.php:766-839`)
  additionally creates/reuses a persistent **LiveKit Ingress** (`live_ingresses` table)
  bound to the user, returning an RTMP `url` + `stream_key` for OBS plus a LiveKit
  preview token (`is_host=false`!) so the web UI can preview the incoming RTMP feed
  without granting the browser publish rights — the actual publishing identity is the
  ingress itself, not the browser session.
- **Viewer, joining an existing live post**: `includes/traits/posts.php:963/968`, when a
  live post's detail is loaded, mints a fresh `is_host=false` token scoped to that
  post's exact `livekit_room` / `agora_channel_name` (read from `posts_live`) — i.e. a
  viewer can never reuse a token to join a different stream; each page load gets a
  brand-new, channel-pinned, time-boxed, non-publishing token.
- **Recording** (optional, `$system['save_live_enabled']`): a separate *recorder*
  identity/token is minted server-side (`_agora_start_recording()`,
  `_livekit_start_recording()`) and only the server-side recording service ever sees it;
  it is not exposed to any client.

Net assessment: the token design is **sound** — short-lived where it matters (LiveKit
viewer TTL), role-scoped (publish vs. subscribe), channel/room-pinned per request, and
the API secret (`agora_app_certificate` / `livekit_live_api_secret`) never leaves the
server. The one asymmetry worth flagging is Agora's flat 10-hour expiry for viewer
tokens too (LiveKit tightens this to 10 minutes for viewers but not Agora) — low risk
since the Agora viewer role still cannot publish, but a leaked/shared viewer token stays
valid far longer than necessary on the Agora path.

## 3. RTMP ingress model — `live_ingresses`

- One row per user (`user_id` is effectively unique in practice — `live_rtmp_prepare()`
  always looks up `WHERE user_id = ?` and either reuses or recreates), storing the
  LiveKit `ingress_id`, the RTMP `ingress_url` + `stream_key` the user pastes into OBS,
  the current `ingress_room` name it's bound to, and a `time` timestamp.
- Lifecycle: created lazily on first use; `reset=true` deletes and recreates it
  (rotating the stream key); otherwise `live_rtmp_prepare()` checks the remote LiveKit
  ingress state first — if it's actively `BUFFERING`/`PUBLISHING` it refuses to move the
  ingress to a new room (prevents hijacking an in-progress stream's destination), and if
  LiveKit reports the ingress no longer exists server-side, the local row is cleaned up
  and a new one is created.
- Only usable when `create_live_post()` is called with `broadcast_type == 'rtmp'`, which
  additionally hard-requires `live_provider == 'livekit'` and
  `$system['live_rtmp_enabled']` (`livestream.php:166-181`) — Agora has no RTMP path in
  this codebase.
- The stream key is a LiveKit-generated secret (opaque, server-side); it is returned to
  the authenticated owner only, over the already-authenticated session, never logged in
  the reviewed code paths.

## 4. Moderation model — `live_moderators`, `live_restrictions`, `live_moderation_log`, `live_moderation_settings`

All moderation state is scoped by **`(host_type, host_id)`** — i.e. the *owner identity*
(a user or a page), not the individual live post — so a moderator or a ban/restriction
set on a user's channel persists across that user's/page's future live streams, while
per-stream actions (`mute`, `kick`) are additionally pinned to the specific `post_id`.

- **`live_moderators`** (`host_type, host_id, user_id, time`): a simple allow-list of
  users empowered to moderate a given host's lives. Managed via `add_moderator` /
  `remove_moderator` actions in `live_moderate()`; only the host, the page admin, or an
  admin/global-moderator (`user_group < 3`) can manage this list
  (`can_manage_live_moderators()`, `livestream.php:1093-1100`).
- **`live_restrictions`** (`host_type, host_id, user_id, type, post_id, expires_at,
  moderator_id, time`): one row per restricted user per host, `type` ∈
  `timeout|mute|kick|ban` (DB `enum`), upserted via `INSERT ... ON DUPLICATE KEY UPDATE`
  — a user can only have one active restriction per host at a time, the newest action
  overwrites the previous. `timeout` has a bounded set of allowed durations
  (`1,5,10,30,60` minutes, enforced server-side at `livestream.php:1246`) and sets
  `expires_at`; `ban` has no expiry (`NULL`, permanent until explicitly lifted via
  `unrestrict`); `mute`/`kick` are scoped to the *current* live and are checked
  against `check_live_post($post_id)` so they don't leak into a future, unrelated
  stream by the same host. Expired restrictions are lazily deleted on next read
  (`get_live_restriction()`, `:1138-1161`).
- **`live_moderation_log`** (`log_id, host_type, host_id, post_id, moderator_id,
  user_id, action, details, time`): an append-only audit trail written by every
  moderation action (`_live_moderation_log()`, `:1610-1614`), including settings
  changes (`post_id`/`user_id` recorded as `0` for a settings-only log entry). Read back
  30-at-a-time, paginated by `last_log_id` (`get_live_moderation_log()`).
- **`live_moderation_settings`** (`host_type, host_id, slow_mode, blocked_words,
  links_blocked, repeats_blocked, rules`): per-host chat-governance configuration —
  slow-mode interval (bounded enum of seconds), a deduplicated/length-capped blocked-word
  list (max 200 words, 5000 chars total), link-blocking (regex-based, covers
  `http(s)://`/`www.` and bare common-TLD domains), repeat-message blocking (exact
  text match against the user's own immediately-previous comment within 5 minutes), and
  free-text chat `rules` (max 1000 chars) shown to viewers. Enforced in
  `check_live_comment_rules()` (`:1517-1556`), which **exempts anyone who can moderate
  the live** from all of the above checks.

Permission gating for who can moderate a given live (`can_moderate_live()`,
`:1109-1128`): global admin/moderator (`user_group < 3`), the stream's own author
(user or page admin), the admin of the group/event the live belongs to (if applicable),
or anyone explicitly listed in `live_moderators` for that host — all gated behind the
feature flag `$system['live_moderation_enabled']`.

Moderation actions, end to end (`live_moderate()`, `:1223-1293`, invoked from the AJAX
handler `includes/ajax/live/moderate.php`):
- A moderator can never target themselves, the stream's own author, another
  admin/moderator-level user (`user_group < 3`), or (for timeout/mute/kick/ban) another
  designated live-moderator for that host — these checks run server-side before any
  write (`:1231-1241`), not just hidden in the UI.
- `kick`/`ban` additionally call `_live_eject()` (`:1303-...`), which removes the
  target's `posts_live_users` row and, if they were actively connected
  (`media_id` present), calls the provider's own moderation API to forcibly remove the
  participant from the room/channel server-side (`LiveKit RoomServiceClient::removeParticipant`
  or the Agora equivalent) — i.e. ejection isn't just a DB flag the client is trusted to
  honor, the provider itself drops the connection.
- All actions are authorized by re-deriving `can_moderate_live($post)` from scratch via
  `get_live_moderation()` on every call (not trusted from client-sent flags), and the
  moderate.php AJAX layer additionally validates the shape of every GET/POST param
  (`post_id`/`user_id`/`host_id` numeric, `do` against an explicit allow-list of
  sub-actions) before dispatching.

## 5. `create_live_post()` / general live-post security notes

- Requires `can_go_live` permission, enforces title (≤100 chars) and description
  (≤500 chars) length limits, validates the target category against the real
  `posts_live_categories` tree, and validates the `node` (self / page / group / event)
  with the same ownership/membership checks used by regular post creation (page
  adminship, group membership + publish permission, event membership + publish
  permission).
- Monetization (`for_subscriptions`, `is_paid`, `tips_enabled`) is re-validated
  server-side against the actual owner's (`user`/`page`/`group`) monetization
  permission and plan configuration — cannot be set purely from client POST data.
- RTMP broadcast type is only accepted if the caller already owns a connected
  `live_ingresses` row with a non-empty `ingress_room` — i.e. you must "connect your
  streaming software" (go through `live_rtmp_prepare()`) before a post can be created
  for it.

## 6. Recording (optional, `save_live_enabled`)

- Agora: `_agora_start_recording()`/`_agora_stop_recording()` use Agora's Cloud
  Recording REST API over HTTPS with Basic auth built from configured customer
  id/secret (`_agora_recording_request()`), storing resulting recording file info on the
  post via `_agora_recording_file()`.
- LiveKit: `_livekit_start_recording()`/`_livekit_stop_recording()` use the LiveKit
  **Egress** API (`_livekit_egress_client()`) to start/stop room composite recording.
- Recording start happens after the live post is already returned to the client
  (`return_json_async()` then continues in the same request) — i.e. it's a
  fire-and-forget background continuation within the same PHP process, not a queued job;
  a crash here would leave recording unstarted but the live itself unaffected (separate
  from, and not blocking, `ffmpeg_convert()`'s own "stuck post" recovery described in
  `media-engine.md`).

## 7. Security considerations — summary

- **Token handling: no material issues found.** Secrets stay server-side; tokens are
  role-scoped (publisher vs. subscriber), channel/room-pinned, and (for LiveKit)
  viewer-TTL is appropriately short. Agora viewer tokens share the host's 10-hour TTL —
  a minor hardening opportunity (shorten viewer TTL to match LiveKit's 600s) rather than
  a vulnerability, since the Agora attendee role cannot publish regardless of token
  lifetime.
- **Moderation authorization is consistently re-derived server-side** on every
  privileged action (`can_moderate_live`, `can_manage_live_moderators`,
  `_check_live_host`), not trusted from client state — no bypass found in the reviewed
  code.
- **Ejection is enforced at the provider, not just the DB** — `kick`/`ban` call the
  live SDK to actually drop the connection, closing the obvious "client ignores the
  kick" gap.
- **RTMP ingress correctly prevents mid-stream hijack**: `live_rtmp_prepare()` refuses
  to repoint an ingress that LiveKit reports as currently buffering/publishing.
- **No shell/file-system risk surface in this module** — unlike the ffmpeg transcoding
  path (see `media-engine.md` §7), live streaming here is pure API/SDK calls (Agora
  REST, LiveKit gRPC/JWT), no `shell_exec`/`exec` found in `livestream.php` or
  `moderate.php`.
- **Not independently verified in this pass**: rate-limiting of moderation AJAX calls
  themselves (e.g. could a non-moderator hammer `moderate.php?do=submit` to probe for
  authorization bugs — the endpoint does re-check permissions every time, so this is a
  DoS/log-noise concern at most, not an authZ bypass); and whether paid/subscription-only
  live streams' media (if recorded) inherit the same unauthenticated-URL serving model
  flagged in `media-engine.md` §8 — worth a follow-up check against
  `posts.is_paid`/`for_subscriptions` + recorded file serving.

## 8. Laravel equivalent — recommended design

- **Provider abstraction**: define a small `LiveStreamProvider` contract
  (`createToken(array $opts): TokenDTO`, `startRecording`, `stopRecording`,
  `removeParticipant`, `createIngress`) with `AgoraLiveStreamProvider` and
  `LiveKitLiveStreamProvider` implementations bound via a config-driven service
  container binding (`config('live.provider')`), replacing the `if ($provider ==
  'livekit')` branches scattered through `livestream.php` with dependency injection —
  same two SDKs (`agora-token-builder` has PHP ports; `agence104/livekit-server-sdk` has
  a Node/PHP/Go equivalent), cleanly swappable, independently testable.
- **Token issuance**: a single `LiveStreamTokenService::issueViewerToken(Post $post,
  User $user)` / `issueHostToken(...)` pair, always minting fresh, role-scoped,
  short-TTL (align both providers to the LiveKit viewer TTL — e.g. 10 minutes — rather
  than keeping Agora's current 10-hour viewer token), channel-pinned tokens — mirrors
  the existing (sound) design, just normalizes the TTL asymmetry noted in §7.
- **Moderation**: model `live_moderators`, `live_restrictions`,
  `live_moderation_log`, `live_moderation_settings` as normal Eloquent models keyed by
  a polymorphic `host` relation (`morphTo` user/page), with a `LiveModerationPolicy`
  (Laravel Policy class) centralizing the exact author/admin/group-admin/moderator-list
  checks `can_moderate_live()` currently hand-rolls — gives you policy-based
  authorization (`$this->authorize('moderate', $livePost)`) instead of a bespoke
  permission function, with the same business rules.
- **Ejection**: keep the "DB write + provider API call" pattern — wrap it in a queued
  Job with a short retry/backoff so a transient LiveKit/Agora API failure doesn't leave
  a banned user connected, rather than the current synchronous best-effort try/catch.
- **RTMP ingress**: model `live_ingresses` as an Eloquent model with a
  `LiveKitIngressService` that encapsulates the "check remote state before
  reuse/reset" logic (`live_rtmp_prepare()`), unit-testable against a mocked LiveKit
  client.
- **Recording**: move from "fire-and-forget same-request continuation" to a proper
  queued Job dispatched when the live post is created, with its own retry policy and
  failure notification — closes the "crash leaves recording silently unstarted" gap
  noted in §6.
