---
name: messaging-notifications
description: Use when implementing private messaging, in-app/push notifications, or realtime (WebSocket) features for the independent SNS platform — grounded in a verified trace of Sngine v5.1's messaging, dual push-provider, and dual-realtime-server architecture.
---

# Messaging & notifications

## Purpose

Build messaging, notifications, and realtime delivery as one coherent, horizontally-scalable system — avoiding Sngine v5.1's split architecture (two parallel realtime server implementations, poll-based "realtime" notification counters).

## When to activate

- Private messaging / conversation feature work.
- Notification generation or delivery (in-app, push, email).
- WebSocket/realtime/presence feature work.
- Reviewing a PR touching any of the above.

## Architectural principles (verified from Sngine)

1. **Pick one realtime server implementation.** Sngine ships two complete, parallel Socket.IO implementations — `sockets/php/socket.php` (Workerman/phpsocket.io) and `sockets/node/socket.js` (Node), with an admin setting choosing which one runs, launched via `shell_exec` as a daemon (not container-orchestrated). This is real duplicated maintenance burden with no clear advantage from having both. **Use Laravel Reverb** (first-party, horizontally scalable via Redis broadcasting) as the single realtime server — it removes this entire class of duplication and the single-daemon scaling ceiling Sngine has.
2. **"Realtime" counters that are actually poll-based should be named honestly, or made actually realtime.** Sngine's in-app notification unread badge is a plain DB column reset on page view — not pushed over the socket at all, despite the platform having a working realtime layer for chat/calls/livestream. If this platform has Reverb/Echo already wired for messaging, push notification events over the same channel rather than leaving badges on a page-load-poll cadence.
3. **Group messaging needs an explicit participant cap and a clear chatbox/DM distinction if the product wants one.** Sngine's `conversations_users` supports N participants (capped at 10) with a `node_type` distinguishing personal DMs from group/event "chatboxes" and page inboxes — a reasonable pattern. Decide the cap deliberately (not by accident) and decide whether paid/pay-per-unlock messaging (a feature Sngine has, explicitly disabled in group/event chatboxes) is in scope.
4. **Pages' inbox should reuse the same messaging engine, not be a separate system.** Sngine's `pages_conversations` is confirmed to be a thin per-page-admin seen/typing mapping riding on the *same* `conversations`/`conversations_messages` tables used for personal DMs, with the page acting as one conversation participant. This polymorphic-participant pattern is worth keeping: one messaging engine, multiple kinds of participants (user, page).
5. **Push notifications: pick a channel strategy, queue delivery, don't block the request.** Sngine wires two providers — OneSignal (legacy, a blocking inline HTTP call) and Firebase FCM v1 (deferred via `register_shutdown_function`, picked only if explicitly configured per-app). Neither pattern is ideal: a blocking call slows the request, and `register_shutdown_function` is a workaround for not having a proper queue. **Use Laravel Notifications' queued channels** — this gets the "don't block the request" goal correctly, with retry/backoff for free.

## Implementation guidelines

- Conversations: `conversations` + `conversation_participants` (polymorphic `participantable_type`/`participantable_id` to support both User and Page), `messages` with polymorphic media attachments.
- Notifications: Laravel's multi-channel `Notification` classes (database + broadcast + mail/push), dispatched via queued jobs, not inline.
- Realtime: Reverb + Echo; broadcast new-message, typing, presence, and new-notification events on private/presence channels scoped per conversation/user.
- If a "mass notification to all subscribers" feature is needed (Sngine has one, tied to OneSignal broadcast), implement it as a queued batch job, not a synchronous loop over device tokens.

## Database considerations

- Index `messages` on `(conversation_id, created_at)` — Sngine's `conversations_messages` is confirmed to be missing exactly this composite index (`engineering/database-analysis.md`), a direct cause of pagination/unread-count slowdowns as the table grows.
- Index `notifications` on `(notifiable_id, notifiable_type, read_at)` — same category of gap confirmed missing in Sngine's `notifications` table.

## Security requirements

- Conversation access must be checked via a Policy on every read/write (participant-only access) — never trust a conversation ID alone.
- Push notification payloads must not leak content that the recipient hasn't been authorized to see (e.g., a message preview in a push payload must respect the same privacy rules as the in-app view).

## Common failure patterns to avoid

- Running two realtime server stacks "just in case" instead of committing to one (Sngine's actual present-day state).
- A notification counter that's labeled "realtime" but is actually poll-based with no socket push backing it.
- Blocking the HTTP request on a synchronous push-provider API call.
- A separate, bolted-on inbox system for a new participant type (e.g., Pages) instead of extending the existing polymorphic conversation model.

## Debugging procedures

- Notification "not arriving in realtime" → check whether it's actually broadcast over the socket channel or just written to the DB and waiting for next page load/poll.
- Message pagination/unread-count slow → check for the `(conversation_id, created_at)` / `(notifiable_id, read_at)` composite indexes first.
- Push not delivered → check which provider/channel was selected for that notification and whether the queue actually processed the job (vs. a shutdown-function-style fire-and-forget that silently failed).

## Testing requirements

- Feature tests for N-party group conversations (not just 1:1), matching the participant-cap decision made for this platform.
- Tests asserting a non-participant cannot read/write a conversation.
- Queue-based tests confirming push/notification jobs are dispatched (and retried on failure), not fired synchronously.

## Cross-system update (BeMusic, 2026-12-29)

Laravel BeMusic has no user-to-user messaging to compare against, but its realtime and notification *infrastructure* (`sns-docs/research/bemusic/10-api-and-integration-architecture.md`, `12b-search-notifications-comments-votes.md`) is a stronger reference than Sngine's for the plumbing this platform needs:

6. **A contract-first, pluggable broadcast driver is the right shape — adopt it, and build out further than BeMusic did.** BeMusic's `WebsocketProviderAPI` abstract class (Pusher/Ably/Reverb/Null implementations, swappable via config) is exactly principle 1's "pick one realtime server" taken further — abstracted behind a contract so the choice of provider is a config change, not a rewrite. BeMusic itself only wires one private per-user channel (notification delivery) and has no presence/chat channels — this platform needs to build those out (presence, typing, per-conversation channels) using the same contract pattern, not copy BeMusic's narrower scope.
7. **A per-notification-type, per-delivery-channel user preference matrix is a directly reusable pattern.** BeMusic's trait-based preferences (browser/email/mobile-FCM, per notification type) solve exactly the "which notifications should this user get, and where" problem this platform will also face — adopt the shape, and extend its *trigger* coverage to match an SNS's much broader notification surface (Sngine's domain breadth, not BeMusic's narrower one).
8. **Never disable TLS verification on an outbound provider API client.** BeMusic's `WebsocketProviderAPI::getClient()` disables TLS verification for all outbound Pusher/Ably calls — the same anti-pattern flagged in `media-management`'s cross-system update, here applied to realtime-provider admin introspection calls. Keep TLS verification on for every outbound call, including to "trusted" third-party realtime providers.

## References

- `sns-docs/modules/messaging.md` — conversation/message data model, group messaging, paid messages.
- `sns-docs/modules/notifications-realtime.md` — notification triggers, push providers, the dual realtime architecture.
- `sns-docs/architecture/webhooks.md` — webhook directory findings (confirmed empty in this checkout; payment-gateway webhooks are part of the licensed monetization module).
- `sns-docs/research/bemusic/10-api-and-integration-architecture.md`, `12b-search-notifications-comments-votes.md` — BeMusic's realtime/notification architecture, independently verified.
- `sns-docs/architecture/cross-system-analysis/06-feature-comparison.md`, `09-reusable-patterns.md` — the direct comparison this update summarizes.
