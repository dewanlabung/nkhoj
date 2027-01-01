# Unified Laravel SNS Architecture (Phase 6 deliverable)

Synthesized from the full Sngine v5.1 + Laravel BeMusic reverse-engineering pass and the 11-file cross-system comparison (`sns-docs/architecture/cross-system-analysis/`). This is a **design**, not an approval to build — see `engineering/implementation-roadmap.md` for sequencing and the still-open nkhoj/BeMusic-foundation/fresh-build decision in `.claude/CLAUDE.md`.

## 0. Structural decision: modular monolith

Evaluated per the mission's explicit instruction to consider this before microservices. Neither reference system's actual scale justifies microservices at launch (Sngine: single-server-oriented with optional Redis; BeMusic: one Laravel app + one shared package, no service mesh). **Decision: a modular monolith**, one Laravel app, domain-bounded modules under `app/Domains/<Feature>/{Models,Services,Actions,Http,Events,Listeners,Policies,Resources}`, each module:

- Owns its own migrations, models, and business logic.
- Exposes other modules only through a thin public contract (an interface or a small set of Action classes), never a direct cross-domain Eloquent relationship reach-through.
- Binds any genuinely swappable infrastructure (storage disk, search driver, payment gateway, broadcast driver, notification channel) to a contract, resolved from the container — generalizing BeMusic's Strategy pattern (`09-reusable-patterns.md` #6) while avoiding its dependency-inversion mistake (`10-anti-patterns.md` #12: the "generic" package importing concrete product classes). No module's "generic" layer may import another module's concrete model.

This is deliberately **not** BeMusic's own split (one small product app depending on one giant shared package) and **not** Sngine's monolith-with-traits — it's domain folders within a single codebase, matching the `nkhoj` precedent already found in this workspace (`.claude/CLAUDE.md`).

## 1. Identity and Authentication

- **Responsibilities**: registration, login, logout, password reset, email verification, 2FA, social login (OAuth), session/token management, account deactivation/deletion.
- **DB entities**: `users`, `password_reset_tokens`, `sessions` (or equivalent), `two_factor_credentials`, `social_accounts` (provider, provider_user_id, user_id — unique on provider+provider_user_id), `personal_access_tokens` (Sanctum, storing only a hash).
- **Relationships**: `User` hasMany `SocialAccount`; `User` hasOne `TwoFactorCredential`.
- **Services/Actions**: `RegisterUser`, `AuthenticateUser`, `VerifyEmail`, `RequestPasswordReset`, `ResetPassword`, `Enable2FA`/`Verify2FA`, `LinkSocialAccount` (with re-authentication-before-link if the OAuth email matches an existing password-protected account — BeMusic's correct pattern, `03-authentication-comparison.md`).
- **Controllers**: Fortify-driven (`AuthenticatedSessionController`, `RegisteredUserController`, `TwoFactorAuthenticationController`), a `SocialiteController`.
- **Events/Listeners**: `UserRegistered` → send verification email, create default profile row; `PasswordReset` → invalidate other active sessions server-side (confirmed-correct pattern in both Sngine and BeMusic).
- **Jobs/queues**: email/SMS delivery queued, never inline.
- **APIs**: `POST /v1/auth/{register,login,logout,password/forgot,password/reset}`, `POST /v1/auth/2fa/{enable,verify}`, `GET /v1/auth/social/{provider}/redirect|callback`.
- **Policies**: none at this layer (auth is a precondition, not an authorization decision) — but every route group downstream defaults to deny-by-default auth middleware (never BeMusic's `optionalAuth` blanket posture, `02-framework-comparison.md`).
- **Security boundaries**: bcrypt only, no legacy-hash fallback (Sngine's top finding); rate limiting on both the request and verify side of every code-based flow (password-reset-request included — BeMusic's gap); HttpOnly+Secure+SameSite cookies; store only a hashed/opaque token server-side, never the raw bearer value (BeMusic's `UserSession` mistake).
- **Testing**: negative-case test for every flow (wrong password, expired token, wrong 2FA code, rate-limit triggered); session-invalidation-on-password-change test.
- **Docs**: `sns-docs/decisions/` entry for the 2FA method chosen and the social-login re-auth rule.

## 2. User Profiles

- **Responsibilities**: public profile data, avatar/cover media, bio/links, profile visibility settings, username/handle management.
- **DB entities**: `profiles` (user_id FK, display_name, bio, handle unique), `profile_links` (polymorphic-free, simple hasMany), `profile_images` (avatar/cover, type enum).
- **Relationships**: `User` hasOne `Profile`; `Profile` hasMany `ProfileLink`, `ProfileImage`.
- **Services**: `UpdateProfile`, `ChangeHandle` (with reservation/uniqueness check + cooldown), `UploadProfileImage` (delegates to the Media module's upload pipeline, never a separate upload path).
- **Controllers**: `ProfileController` (show/update), `ProfileImageController`.
- **Events**: `ProfileUpdated` → cache invalidation for any denormalized profile summary used in feed/search.
- **APIs**: `GET /v1/users/{handle}`, `PATCH /v1/profile`, `POST /v1/profile/avatar`.
- **Policies**: `ProfilePolicy::update` — owner only; `ProfilePolicy::view` — routes through the Privacy module's single visibility-resolution function (never reimplemented per-feature, per `social-graph` skill principle 3).
- **Security boundaries**: handle changes rate-limited/cooldown to prevent impersonation churn; profile image upload goes through the Media module's content-sniffing validation, not a shortcut path.
- **Testing**: handle-uniqueness race test; profile-visibility test matching the platform's chosen privacy rule.

## 3. Social Graph

- **Responsibilities**: friend requests (symmetric, mutual-accept), one-directional follows, blocking, mutual-connection queries, restricted-account state.
- **DB entities**: `friendships` (user_id, friend_id, status enum, unique on canonical pair — lower id first, per `social-graph` skill), `follows` (follower_id, followed_id, unique pair), `blocks` (blocker_id, blocked_id, unique pair, one-directional storage).
- **Relationships**: `User` belongsToMany `User` through `friendships`/`follows`/`blocks` (three distinct relations, never merged).
- **Services**: `SendFriendRequest`, `RespondToFriendRequest` (accept/decline — explicitly decide and document whether decline/unfriend toggles follow state, per `social-graph` skill principle 1), `Follow`/`Unfollow`, `BlockUser`/`UnblockUser`.
- **Controllers**: `FriendshipController`, `FollowController`, `BlockController`.
- **Events/Listeners**: `FriendRequestAccepted` → notification; `UserBlocked` → purge any cached feed/recommendation state referencing the blocked pair.
- **APIs**: `POST /v1/friendships`, `PATCH /v1/friendships/{id}`, `POST /v1/follows/{user}`, `DELETE /v1/follows/{user}`, `POST /v1/blocks/{user}`.
- **Policies**: `FriendshipPolicy`, `BlockPolicy` — a block action is always self-service (no target-user approval needed); a block is enforced bidirectionally at every read path via a single scope/trait (per `social-graph` skill principle 2), never reimplemented per query.
- **Security boundaries**: block-state check must happen before any query returns data (feed, search, profile, messaging), not filtered client-side; single-owner/structural invariants (if any community-admin logic depends on graph state) enforced at the DB level (unique constraint + model event), not scattered `if` guards (Sngine's actual, confirmed-weak pattern).
- **Testing**: every friend-request state transition and its documented side effects; block bidirectionality across every visibility surface; concurrency test for simultaneous friend-request send/accept.
- **Docs**: an ADR for the unfriend/unfollow coupling rule, since both reference systems leave this kind of rule implicit or inconsistent.

## 4. News Feed Engine

- **Responsibilities**: personalized feed generation, ranking, pagination, cross-type content aggregation (posts, shared content, page/group activity).
- **DB entities**: `feed_items` (user_id, feedable_type, feedable_id, created_at, source) for fan-out-on-write accounts; no table needed for fan-out-on-read segments (computed at query time).
- **Relationships**: polymorphic `feedable` pointing at Posts/shared content.
- **Services**: `FeedFanOutOnPublish` (queued job, writes `feed_items` rows for followers/friends below the fan-out threshold), `BuildFeedPage` (the read-time assembler — unions fan-out-on-write rows with a direct query for fan-out-on-read segments, applies privacy re-check, paginates).
- **Controllers**: `FeedController` (index only — `GET /v1/feed?cursor=...`).
- **Events/Listeners**: `PostPublished` → dispatch `FeedFanOutOnPublish` job.
- **Jobs/queues**: fan-out is always queued, chunked for high-follower accounts (never a synchronous loop over followers — this is the exact shape of risk flagged in `08-performance-comparison.md` #2 for any "notify every X" operation).
- **APIs**: `GET /v1/feed` (cursor-paginated, never offset — both reference systems' pagination inconsistency, per `sns-feed-engine` skill, is explicitly excluded here).
- **Policies**: no separate policy — visibility is enforced inside `BuildFeedPage` via the single privacy-resolution function (Module 14), re-checked at read time regardless of fan-out strategy (the #1 principle in `sns-feed-engine` skill, since a block/privacy change after fan-out must still be honored).
- **Security boundaries**: a feed row fanned out before a block/privacy change must never surface after that change — tested explicitly, not assumed.
- **Testing**: load test at multiple connection-count tiers before launch (both reference systems' performance analysis was static-only, per `08-performance-comparison.md`); privacy-re-check-after-fanout test; ranking-function unit test isolated from the query layer.
- **Docs**: ADR for the chosen fan-out threshold and ranking approach (chronological-first, per the mission's "no ML without justification" rule).

## 5. Posts and Content

- **Responsibilities**: creating/editing/deleting posts, attaching media, polls, link previews, visibility/audience selection.
- **DB entities**: `posts` (user_id, body, visibility enum, published_at), with content-type-specific satellite tables where genuinely different (e.g. `poll_options`) — but generic behaviors (likeable/commentable/taggable/repostable/saveable) live in **per-behavior polymorphic pivot tables**, not bolted onto `posts` itself (BeMusic's pattern, preferred over Sngine's single monolithic hub table — `04-database-comparison.md`, `09-reusable-patterns.md` #7).
- **Relationships**: `Post` belongsTo `User`; `Post` morphMany `Like`/`Comment`/`Repost` via the shared pivots; `Post` hasMany `PollOption` where applicable.
- **Services**: `CreatePost`, `UpdatePost`, `DeletePost`, `RepostPost`.
- **Controllers**: `PostController`.
- **Events/Listeners**: `PostPublished` (Module 4 listens), `PostDeleted` → cascade-clean reactions/comments (via real FK `onDelete` cascade, not an application-level sweep).
- **APIs**: `POST /v1/posts`, `PATCH /v1/posts/{id}`, `DELETE /v1/posts/{id}`, `POST /v1/posts/{id}/repost`.
- **Policies**: `PostPolicy` — owner-only mutate, visibility-gated read via Module 14's resolver.
- **Security boundaries**: mass-assignment via an explicit allow-list only, every controller, no exceptions (BeMusic's own `PlaylistController` outlier — `07-security-comparison.md` — is the direct cautionary example: a correct pattern existing elsewhere in the codebase protects nothing by itself).
- **Testing**: ownership-enforcement test per mutation; visibility test per audience setting.

## 6. Comments and Reactions

- **Responsibilities**: threaded comments on any content type, reactions/votes (like, upvote/downvote, or a reaction-set), ranking by score.
- **DB entities**: `comments` (commentable_type/id via `morphTo`, parent_id for threading, body, deleted_at for tombstoning), `reactions` (reactable_type/id, user_id, type, unique on reactable+user+type).
- **Relationships**: generic `morphTo('commentable')`/`morphTo('reactable')`, adopted directly from BeMusic's foundation package (`09-reusable-patterns.md` #1, #2) — the strongest, most directly-reusable pattern found in either reference system.
- **Services**: `PostComment`, `DeleteComment` (tombstone if it has replies, hard-delete if it's a leaf — BeMusic's rule), `React`/`Unreact`, `RankByWilsonScore` (the vote-ranking algorithm, `09-reusable-patterns.md` #2).
- **Controllers**: one generic `CommentController`/`ReactionController` parameterized by a `modelTypeToNamespace()`-style resolver (BeMusic's pattern) — never a per-content-type comment controller.
- **Events/Listeners**: `CommentPosted` → notify the content owner (Module 9); reaction-count increment happens **inside the same DB transaction** as the reaction row write (closing BeMusic's own gap, `10-anti-patterns.md` #2).
- **APIs**: `POST /v1/{type}/{id}/comments`, `DELETE /v1/comments/{id}`, `POST /v1/{type}/{id}/react`.
- **Policies**: `CommentPolicy` (owner or content-owner can delete), reaction is self-service only.
- **Security boundaries**: the `modelTypeToNamespace()`-style resolver must validate against an explicit allow-list of commentable/reactable model classes — never resolve an arbitrary class string from client input.
- **Testing**: threading-depth test; tombstone-vs-hard-delete rule test; transactional-counter-integrity test under concurrent reactions.

## 7. Media Management

- **Responsibilities**: upload (images/video/audio/documents), validation, processing (resize/thumbnail/transcode), storage, serving (public/private/signed), live-streaming (if in scope).
- **DB entities**: `media` (model_type/id via morph, disk, path, mime, size, checksum).
- **Relationships**: polymorphic `media` attachable to any model (posts, profiles, messages).
- **Services**: `UploadMedia` (Action pipeline: validate → content-sniff → store → create DB row → event → type handler — BeMusic's pattern, `09-reusable-patterns.md` #10, with the content-sniffing gap it itself has closed), `ProcessMedia` (queued job: thumbnail/transcode), `ServeMedia` (a `FileResponseFactory`-style strategy: local range-response, S3 presigned redirect, streamed).
- **Controllers**: `MediaUploadController`, `MediaController` (serve).
- **Events/Listeners**: `MediaUploaded` → dispatch `ProcessMedia` job.
- **Jobs/queues**: all processing queued, never inline in the upload request.
- **APIs**: `POST /v1/media` (supports resumable/Tus and direct-to-S3 transports per BeMusic's pattern), `GET /v1/media/{id}`.
- **Policies**: `MediaPolicy` — visibility inherited from the attached-to model's own policy, not a separate media-level rule that can drift out of sync.
- **Security boundaries**: content-sniff (magic bytes) **before storage**, every media type, never extension/client-MIME trust (the one mistake both reference systems share, `07-security-comparison.md`); server-generated filenames only; never disable TLS verification for any remote-fetch feature (closing BeMusic's SSRF finding); escape every shell-exec argument unconditionally if any ffmpeg-equivalent processing is used.
- **Testing**: deliberately-mismatched extension/content test per accepted media type; a static CI check that no shell-exec call site accepts unescaped input.

## 8. Messaging

- **Responsibilities**: 1:1 and group conversations, typing/presence, read receipts, media attachments in messages, page-as-participant inboxes.
- **DB entities**: `conversations`, `conversation_participants` (polymorphic `participantable_type`/`id` — supports User and Page, BeMusic/Sngine-informed pattern, `06-feature-comparison.md`), `messages`.
- **Relationships**: `Conversation` hasMany `ConversationParticipant`, hasMany `Message`.
- **Services**: `StartConversation`, `SendMessage`, `MarkRead`.
- **Controllers**: `ConversationController`, `MessageController`.
- **Events/Listeners**: `MessageSent` → broadcast over the conversation's private channel + queue a push/notification job.
- **Jobs/queues**: push delivery queued (never a blocking inline provider call, per `messaging-notifications` skill).
- **APIs**: `POST /v1/conversations`, `POST /v1/conversations/{id}/messages`, WebSocket channel `private-conversation.{id}`.
- **Policies**: `ConversationPolicy::view|send` — participant-only, checked every time, never trusted from a conversation ID alone.
- **Security boundaries**: a message's realtime broadcast payload must respect the same privacy rules as the in-app view (no content leak via push-notification preview text to a non-participant).
- **Testing**: N-party group conversation test (not just 1:1); non-participant-cannot-read/write test.

## 9. Notifications

- **Responsibilities**: in-app, email, and push delivery across every trigger in the platform; per-type/per-channel user preferences.
- **DB entities**: `notifications` (Laravel's standard morphable table, indexed on `(notifiable_id, notifiable_type, read_at)`), `notification_preferences` (user_id, type, channel, enabled — BeMusic's trait-based matrix pattern, `09-reusable-patterns.md` #3).
- **Services**: Laravel's multi-channel `Notification` classes, one per trigger type, dispatched via queued jobs.
- **Events/Listeners**: every module that needs to notify fires its own domain event; a listener maps it to the right `Notification` class, checked against the user's preference matrix before sending on any channel.
- **Jobs/queues**: all delivery queued; a "notify all followers of X" case is a chunked batch job, never a synchronous loop.
- **APIs**: `GET /v1/notifications`, `PATCH /v1/notifications/{id}/read`, `GET/PATCH /v1/notification-preferences`.
- **Policies**: notifications are always scoped to their own `notifiable` — no cross-user read.
- **Security boundaries**: push payload content must respect the recipient's current permission to see the underlying content (re-checked at send time, not assumed from when the triggering event fired).
- **Testing**: queue-dispatch test per trigger type; preference-matrix-respected test (a disabled channel must not receive the notification).

## 10. Groups and Communities

- **Responsibilities**: group creation, membership (open/approval-gated/screening-questions), roles (admin/moderator/member), group-scoped posts.
- **DB entities**: `groups`, `group_memberships` (status enum: pending/approved/banned, role enum), `group_join_questions`/`group_join_answers` if screening is in scope.
- **Relationships**: `Group` hasMany `GroupMembership`; shares a `HasAdmins` trait/interface with Pages/Events (Module 11) rather than a shared table (per `social-graph` skill principle 4 — the semantics genuinely diverge and forcing one polymorphic membership table creates more special-casing than it saves).
- **Services**: `CreateGroup`, `RequestToJoin`/`ApproveJoinRequest`, `ChangeMemberRole`.
- **Controllers**: `GroupController`, `GroupMembershipController`.
- **Events/Listeners**: `JoinRequestApproved` → notification; `MemberRoleChanged` → audit log entry.
- **APIs**: `POST /v1/groups`, `POST /v1/groups/{id}/join`, `PATCH /v1/groups/{id}/memberships/{user}`.
- **Policies**: `GroupPolicy`, enforcing the single-owner/last-admin invariant at the DB level (unique constraint + a model event that rejects the mutation — never a scattered `if` check, which is Sngine's confirmed-weak actual pattern).
- **Security boundaries**: join-approval flow must not leak pending-member lists to non-admins.
- **Testing**: single-owner-invariant test (attempt to demote the sole admin, confirm rejection).

## 11. Pages and Organizations

- **Responsibilities**: public-facing brand/organization pages, no membership-approval gate, instant "like"/follow, page-as-messaging-participant, page admin roles.
- **DB entities**: `pages`, `page_admins` (sharing the `HasAdmins` pattern with Groups/Events, not a shared membership table).
- **Relationships**: `Page` hasMany `PageAdmin`; `Page` can be a `ConversationParticipant` (Module 8).
- **Services**: `CreatePage`, `AssignPageAdmin`, `FollowPage`.
- **Controllers**: `PageController`, `PageAdminController`.
- **APIs**: `POST /v1/pages`, `POST /v1/pages/{id}/follow`, `PATCH /v1/pages/{id}/admins`.
- **Policies**: `PagePolicy` — always public-readable (no privacy column, matching Sngine's deliberate design choice, `social-graph` skill principle 4), admin-only mutate.
- **Security boundaries**: page-admin assignment restricted to existing admins/owner; never a self-service admin grant.
- **Testing**: page-admin-permission-boundary test; verify page visibility is never gated (a regression here would silently change a deliberate product decision).

## 12. Search and Discovery

- **Responsibilities**: full-text search across posts/users/groups/pages, search suggestions, pluggable backend.
- **DB entities**: none beyond the searchable models themselves — search state lives in the chosen driver's index, not a platform table.
- **Services**: Laravel Scout `Searchable` trait on each searchable model; a pluggable driver config (MySQL fulltext default, Algolia/Elasticsearch/Meilisearch opt-in) — directly adopting BeMusic's pattern (`09-reusable-patterns.md`, `06-feature-comparison.md`).
- **Controllers**: `SearchController` (one endpoint, type-filterable), `SearchSuggestionsController`.
- **Jobs/queues**: Scout's `queue` config set explicitly to `true` in this platform's own config (closing BeMusic's own gap of relying on an unconfirmed package default, `08-performance-comparison.md` #3) — index updates never run synchronously in a user-facing request.
- **APIs**: `GET /v1/search?q=...&type=...`.
- **Policies**: search results filtered through the same visibility rules as direct access (Module 14) — a private post must never be discoverable via search just because it's indexed.
- **Security boundaries**: search query input is never interpolated into raw SQL — Scout/driver abstractions handle this, but any custom fallback query must use bound parameters.
- **Testing**: a private/blocked-from-viewer item must not appear in that viewer's search results.

## 13. Hashtags and Trending

- **Responsibilities**: hashtag extraction/attachment, trending computation, hashtag pages.
- **DB entities**: `hashtags`, `hashtaggables` (polymorphic pivot, same per-behavior-pivot pattern as Module 5/6, with real FK + composite unique index).
- **Services**: `ExtractHashtags` (on post creation), `ComputeTrending` (scheduled job, windowed count — not a live query on every page load).
- **Jobs/queues**: `ComputeTrending` runs on Laravel's scheduler, not computed per-request.
- **APIs**: `GET /v1/hashtags/trending`, `GET /v1/hashtags/{tag}`.
- **Policies**: hashtag pages respect the same content-visibility rules as the feed (a hashtag page is a filtered feed view, not a separate privacy surface).
- **Security boundaries**: hashtag extraction must sanitize/normalize input (case-folding, length cap) to avoid an unbounded-cardinality table.
- **Testing**: trending-computation test with a fixed time window; visibility-respecting hashtag-page test.

## 14. Privacy and Permissions

- **Responsibilities**: the single, canonical content-visibility resolution function every other module calls; role/permission/subscription-tier-gated feature access.
- **DB entities**: `roles`, `permissions`, `role_permissions` (one representation only — BeMusic's own foundation package has two overlapping ones, inline JSON blob and normalized table, flagged as a design smell not to repeat, `04-database-comparison.md`), `permission_assignments` (polymorphic: user, role, **and subscription plan** — BeMusic's standout reusable idea, `03-authentication-comparison.md`, unifying role-based and plan-gated access through one code path).
- **Services**: `ResolveVisibility($viewer, $content)` — the one function every module calls, never reimplemented per-feature (Sngine's `check_privacy()` is the functional reference, reimplemented as an explicit, testable function rather than scattered `if` guards); `CheckPermission($actor, $permission)` with a cache layer (closing BeMusic's uncached 3-way-join gap).
- **Controllers**: none directly — this module is consumed by Policies across every other module.
- **Events/Listeners**: `RoleChanged`/`PermissionGranted` → invalidate the permission cache for the affected user.
- **APIs**: internal only (no public endpoint — this module is infrastructure for every other module's Policies).
- **Policies**: every Policy across the platform depends on this module; this module itself has no Policy (it *is* the authorization layer).
- **Security boundaries**: every route group defaults to deny-by-default auth + an explicit Policy check — never BeMusic's "optional auth, enforce in the action" posture, which already produced a live bug in that reference system (`02-framework-comparison.md`, `10-anti-patterns.md` #13).
- **Testing**: every Policy gets a test proving a non-authorized actor is rejected, not just that an authorized one succeeds; a cache-invalidation test for permission changes.

## 15. Reporting and Moderation

- **Responsibilities**: user-submitted reports on any content type, moderator review queue, action (warn/remove/ban), spam/rule-based pre-filtering.
- **DB entities**: `reports` (reportable_type/id via morph, reporter_id, reason, status), `moderation_actions` (audit trail — who did what, when, why).
- **Services**: `SubmitReport`, `ReviewReport` (approve/dismiss/escalate), `ApplyModerationAction`.
- **Controllers**: `ReportController`, `ModerationController` (admin-scoped).
- **Events/Listeners**: `ReportSubmitted` → notify moderators if it crosses a threshold (rules-based spam detection, per Sngine's functional reference — not ML, unless a concrete need emerges later).
- **APIs**: `POST /v1/{type}/{id}/report`, `GET/PATCH /v1/admin/reports/{id}` (admin-scoped).
- **Policies**: `ReportPolicy` (any authenticated user can report; only moderators can review); `ModerationActionPolicy`.
- **Security boundaries**: a report submission must never reveal the reporter's identity to the reported user; moderation-action audit trail is append-only (no update/delete on `moderation_actions`).
- **Testing**: reporter-anonymity test; audit-trail-immutability test.

## 16. Subscription and Monetization

- **Responsibilities**: subscription plans, billing (Stripe/PayPal or equivalent), feature gating by plan, invoicing — explicitly **not** a wallet/internal-balance system unless a concrete product requirement justifies one (neither reference system's wallet/ledger design is safe to copy, `04-database-comparison.md`).
- **DB entities**: `plans`, `subscriptions`, `invoices` (**must** have a real `amount` column — closing BeMusic's specific gap of an `invoices` table with no amount field at all, `04-database-comparison.md`), all money columns `decimal`, never float/varchar/bare-integer-with-ambiguous-unit.
- **Services**: `Subscribe`, `CancelSubscription`, `HandleWebhook` (gateway-specific, behind a contract — BeMusic's gateway-Strategy pattern, `09-reusable-patterns.md` #6).
- **Jobs/queues**: webhook processing queued after signature verification (never processed inline from the webhook request itself, to avoid gateway timeout retries compounding a slow handler).
- **APIs**: `POST /v1/subscriptions`, `DELETE /v1/subscriptions/{id}`, `POST /v1/webhooks/{gateway}` (signature-verified).
- **Policies**: subscription management is self-service only; plan-gated feature checks route through Module 14's permission-assignment-to-plan pattern.
- **Security boundaries**: webhook signature verification **fails closed** if its own secret is unconfigured — never silently trusts an unsigned payload (closing BeMusic's confirmed gap, `07-security-comparison.md`); any balance/ledger mutation (if ever added) happens inside a DB transaction with its ledger row, never a bare counter update (the #1 architectural risk in Sngine's design, repeated in miniature in BeMusic's own `invoices` gap).
- **Testing**: webhook-with-missing-secret-rejected test; a concurrency test for any balance mutation if one is ever introduced.

## 17. Administration

- **Responsibilities**: admin dashboards, content moderation tools, user management, system configuration — reusing the same domain Controllers/Policies as the regular user-facing surfaces, gated by permission (BeMusic's pattern — no parallel admin controller tree — is architecturally cleaner than Sngine's single 5,539-line nested-switch dispatcher, `06-feature-comparison.md`).
- **DB entities**: none new beyond what each domain module already owns; admin is a *view*/*permission scope* over existing data, not a separate schema.
- **Services**: reuses each domain module's own Services, invoked through admin-scoped Controllers with `Gate::authorize('admin.<domain>')` checks.
- **Controllers**: `Admin\*Controller` per domain, or a Filament/equivalent resource-admin panel for the fast 80% (per `engineering/feature-mapping.md` row 26's recommendation) — reserve hand-built admin UI for anything a generic resource admin can't express well.
- **Security boundaries**: no dashboard metric is ever a hardcoded placeholder indistinguishable from real data — the exact failure mode found in Sngine's admin dashboard when its monetization module is absent (`engineering/performance-analysis.md`); a degraded/empty state is always visibly labeled as such.
- **Testing**: permission-boundary test per admin action (a non-admin must be rejected, not just a UI element hidden).
- **Navigation/menu editor** (user-flagged top priority, 2026-12-29): adopt BeMusic's position-based admin-editable navigation concept — named, fixed "positions" (header, footer, sidebar, auth dropdown, etc.), each an independently editable ordered list of items, edited through one admin screen with no-deploy changes, and pluggable per-item-type loader classes so an item can be a static link, a page, or dynamically-populated content. Model it as its own small module (`Domains/Navigation`): `menus` (id, position slug, label) and `menu_items` (menu_id FK, label, type, target — polymorphic or a `payload` JSON column for the dynamic-item case, `order` integer) — real FKs, not BeMusic's own JSON-blob-in-settings storage (`sns-docs/research/bemusic/17-reusable-laravel-patterns.md` §7).

## 18. Analytics

- **Responsibilities**: engagement metrics, growth/retention dashboards, per-content/per-user insights.
- **DB entities**: derived/aggregated tables only (e.g. `daily_active_users`, `content_engagement_snapshots`), computed by scheduled jobs from the event log — never a live aggregate query over raw high-volume tables on every dashboard load.
- **Services**: `ComputeDailyMetrics` (scheduled job).
- **Jobs/queues**: all analytics computation is scheduled/queued, never synchronous.
- **APIs**: `GET /v1/admin/analytics/*` (admin-scoped).
- **Security boundaries**: analytics must never expose per-user data at a granularity that violates the platform's own privacy rules (e.g., an aggregate dashboard must not allow reconstructing one specific user's private activity).
- **Testing**: a snapshot-computation test against known fixture data.

## 19. API and Mobile Integration

- **Responsibilities**: the one, versioned API surface serving both the web SPA and any mobile clients; OpenAPI generation; third-party developer access if in scope.
- **DB entities**: `personal_access_tokens` (Sanctum, shared with Module 1), `developer_apps`/`developer_app_authorizations` only if third-party OAuth access is a confirmed requirement (Sngine's reference shape; not built speculatively).
- **Services/pattern**: one `routes/api.php`, `v1`-prefixed; `dedoc/scramble`-equivalent OpenAPI generation from routes/FormRequests/Resources; a generated typed client for the frontend (BeMusic's pattern, `09-reusable-patterns.md` #5) — adopted outright.
- **Security boundaries**: every route group defaults to requiring authentication; "public" is the explicit, narrow, reviewed opt-out — never the reverse (closing BeMusic's `optionalAuth`-everywhere mistake, `02-framework-comparison.md`, `10-anti-patterns.md` #13). Per-call API audit logging (who, when, endpoint, rate-limit bucket) from day one, per the `nkhoj` precedent already noted in `api-development` skill.
- **Testing**: authenticated/unauthenticated/wrong-owner test per endpoint; a contract test against the generated OpenAPI spec so response-shape drift is caught.

## 20. SEO and Public Content

- **Responsibilities**: public-facing pages' crawlability, meta tags/structured data, sitemap generation.
- **DB entities**: none beyond what each content module owns.
- **Services**: `RendersClientSideApp`-equivalent branching (API request → JSON; crawler detected → a server-rendered/prerendered view; else → SPA shell) — adopted from BeMusic's pattern, since the chosen frontend (Module 19's companion decision) is a client-side SPA with no native SSR.
- **Jobs/queues**: sitemap generation is a scheduled job, not computed per-request.
- **Security boundaries**: a prerendered/crawler-facing view must respect the same content-visibility rules as the authenticated view — never serve a crawler a version of a private page that leaks content a logged-out visitor couldn't otherwise see.
- **Testing**: a crawler-user-agent test confirming the prerendered path matches the authenticated-visibility rules, not a privileged "always full content" shortcut.

---

## Special focus: SNS Feed Engine (detail beyond Module 4)

Already the most detailed module above; the mission calls out specific sub-decisions explicitly:

- **Fan-out-on-write vs. read vs. hybrid**: hybrid, threshold-based (Module 4). Fan-out-on-write for accounts below the threshold; fan-out-on-read (direct query across friends/follows/pages/groups at request time) for very-high-follower accounts, where writing to millions of feed rows per post is itself the scaling problem Sngine's design didn't have to solve (it never fans out on write at all) and BeMusic never needed to solve (no feed).
- **Feed ranking / relevance scoring**: chronological-first (mission's "no ML without justification" rule); Wilson-score available for any "best"/"top" secondary sort mode (BeMusic-sourced pattern).
- **Engagement signals**: likes/comments/reposts/shares feed into the Wilson-score ranking input, computed from the same transactionally-consistent counters as Module 6 — never a separately-drifting analytics-only count.
- **Following relationships / group and page distribution**: feed items can originate from friends, follows, groups, and pages — the `feed_items.source` column (Module 4) discriminates, and privacy re-check (Module 14) applies uniformly regardless of source type.
- **Post visibility**: re-checked at read time, every time, regardless of fan-out strategy — the single most-repeated principle across this whole design.
- **Pagination**: cursor/keyset only, platform-wide — never offset, and never mixed strategies (both reference systems mix 2-3 pagination mechanisms inconsistently; this platform picks one).
- **Duplicate prevention**: a `feed_items` unique constraint on `(user_id, feedable_type, feedable_id)` prevents double fan-out from a retried job.
- **Cache invalidation**: feed-page cache (if added beyond `feed_items` itself) uses tag-based invalidation on new-content-from-a-followed-entity, with an explicit TTL — never Sngine's unbounded `posts_cache`.
- **Feed freshness**: fan-out-on-write jobs are queued immediately on publish, not batched/delayed, to keep perceived freshness high for the common case.
- **Abuse prevention**: rate-limit post creation per account; a spam/report threshold (Module 15) can suppress an account's fan-out without a full ban.

## Special focus: Social Graph (detail beyond Module 3)

- **Friend requests**: symmetric, explicit mutual-accept state machine (pending/accepted/declined/cancelled), enforced via DB unique constraint on the canonical pair, never relying on an `if` guard alone.
- **Followers and following**: independent of friendship; the unfriend/unfollow coupling rule is documented in an ADR (Module 3) and enforced in one place.
- **Mutual connections**: a query (not a stored/denormalized value) over the `friendships` table, indexed for the actual "friends of X who are also friends of Y" predicate shape.
- **Blocking**: one-directional storage, bidirectional enforcement via one scope/trait applied at every read path.
- **Restricted accounts**: a dedicated account-state flag (not overloaded onto the block/privacy tables), checked by Module 14's visibility resolver.
- **Privacy settings**: per-user default audience + per-post override, both resolved through Module 14's single function.
- **Relationship state transitions**: every transition fires a domain event other modules (notifications, feed privacy re-check) can listen to, rather than being buried inside a transaction with no observable hook.

## Special focus: Reliability

- **Database consistency**: real FK constraints everywhere (both reference systems' shared, confirmed gap); every balance/counter mutation wrapped in a DB transaction with the event row that caused it (Module 6, 16's recurring principle).
- **Queue reliability**: Horizon (or equivalent) for visibility into queue health; failed jobs retried with backoff, not silently dropped; idempotent job handlers (a retried fan-out/notification job must not double-send).
- **Idempotent processing**: webhook handlers (Module 16) and any job triggered by an external callback check an idempotency key before acting.
- **Retry handling**: exponential backoff on external-service calls (payment gateway, push provider, third-party metadata import) — never a synchronous call with no retry/timeout policy (BeMusic's `AlbumLoader` synchronous-call gap, `08-performance-comparison.md` #2, is the cautionary example).
- **Race condition prevention**: unique constraints for anything that must be exactly-once (friend-request pair, reaction, hashtag attachment); DB transactions for anything read-then-write under concurrency (balance/counter updates).
- **Rate limiting**: every public write, every code-verification endpoint (request and verify side), every search/suggest endpoint.
- **Auditability**: moderation actions (Module 15) and permission/role changes (Module 14) are append-only audit-logged; API requests are logged per-call (Module 19).
- **Backup and recovery**: migrations that aren't purely additive run within a maintenance-window policy; backups verified restorable (not just taken) before any destructive migration, per `deployment-devops` skill.

## Recommended technology stack

Laravel 12 (confirmed current and viable via BeMusic), PHP 8.2+, MySQL/PostgreSQL with real FKs, Redis (cache + queue + broadcasting), Laravel Reverb (realtime, built out beyond BeMusic's single-channel scope), Laravel Scout + MySQL fulltext by default with a pluggable upgrade path (Algolia/Elasticsearch/Meilisearch), Sanctum (first-party + token-based third-party access) + Fortify (auth scaffolding) + Socialite (OAuth), Laravel Horizon (queue monitoring) + Pulse (app metrics) + a real error tracker (Sentry or equivalent), `dedoc/scramble`-equivalent OpenAPI generation + a generated typed frontend client, React (or the team's preferred SPA framework) as a client-side app with the `RendersClientSideApp`-style crawler/prerender branching for SEO, Laravel Policies/Gates for all authorization (never a parallel ad-hoc permission check), real Laravel migrations (no signed-manifest self-update system — see `deployment-devops` skill for which *qualities* of Sngine's update pipeline to preserve via CI/release-process instead).
