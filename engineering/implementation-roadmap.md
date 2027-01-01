# SNS platform implementation roadmap

## Decision point this roadmap depends on

Research surfaced that `sngine/sngine/content/plugins/_dev/` already contains prior work showing a **live Laravel 11 application called nkhoj** (github.com/dewanlabung/nkhoj, live at dewanlabung.com.np — 584 web routes, 93 API v1 routes, domain-driven `app/Domains/<feature>/` structure, 108 migrations) plus a feature-by-feature comparison against this Sngine install (`NKHOJ-vs-SNGINE.md`) and one drafted-but-undeployed feature port (an "announcements" module modeled on Sngine's, under `_dev/nkhoj-announcements/`).

A second research pass (2026-12-29) reverse-engineered **Laravel BeMusic** (`bemusic/`) as an additional architectural reference per a later mission directive, and produced a full unified-architecture design in `engineering/unified-architecture.md` assuming a from-scratch modular monolith. This **widens the decision to three paths**, not two:

- **Path A — Extend nkhoj.** Treat everything below as a backlog of features/patterns to port into the existing nkhoj codebase, continuing the approach already started in `_dev/nkhoj-announcements/`. Fastest path to shipping; builds on a live, running product whose own architecture hasn't been independently re-audited in this pass (its structure is known from the prior comparison doc, not from a fresh security/performance review).
- **Path B — BeMusic-informed fresh build.** Treat `engineering/unified-architecture.md` as the spec for a new Laravel app, built using BeMusic's verified-good patterns (service/action-class organization, contract-first swappable infrastructure, polymorphic comment/reaction/vote design, OpenAPI-generated client) with its verified gaps closed (real FKs, deny-by-default routing, content-sniffed uploads, transactional counters) and Sngine's functional/algorithmic reference (feed, social graph, groups/pages/events) layered on top.
- **Path C — New independent platform, informed by neither codebase's structure.** Use only the *functional* findings from both systems (what an SNS needs to do) and `engineering/feature-mapping.md`/`technical-debt.md`'s improved patterns, without adopting either reference system's actual code organization.

Everything in the module sequencing, acceptance criteria and risk estimates below applies to any of the three paths — only the destination codebase and which patterns get adopted wholesale vs. reimplemented differs.

**Decision (made 2026-12-29): Path A.** Extend the existing live nkhoj app rather than building fresh. See the new section immediately below for how that changes module-by-module sequencing (update an existing nkhoj Domain vs. create a new one).

## Path A specifics: new Domain vs. update existing, per module

nkhoj already follows the modular-monolith shape `engineering/unified-architecture.md` recommends — one `app/Domains/<Feature>/` folder per feature, thin controllers, logic in Services (`sngine/content/plugins/_dev/NKHOJ-vs-SNGINE.md` §1, §3). That means **this decision is almost entirely "does a matching Domain already exist," not "which method is faster in the abstract"** — updating an existing Domain and creating a new one cost about the same per unit of work in this codebase, because nkhoj's own convention already makes a new Domain cheap, additive, and isolated from existing code (worked template: `_dev/nkhoj-announcements/` — one migration, a Models/Services/Jobs/Http folder set, one `ServiceProvider`, a handful of routes, no existing file touched). The real lever for speed is **sequencing**: build the net-new SNS primitives first since nothing else can be "social" without them, and treat every existing Domain update as lower-risk, can-happen-anytime work.

**Correction (verified live against `dewanlabung/nkhoj` master, 2026-12-29):** the original `NKHOJ-vs-SNGINE.md` comparison table (written in an earlier session, read-only clone) did not list Stories or Comments/Reactions at all — this had been read as "absent." A direct check of the current GitHub repo (`app/Domains/*`) shows that's wrong for both:

- **Stories exist, but are not their own Domain.** `app/Domains/Blog/Models/Story.php`, `StoryHighlight.php`, `StoryReaction.php` plus `Http/Controllers/StoryController.php` and `StoryReactionController.php` are all present, nested inside `Domains/Blog`. `Story.php` has a real `expires_at` cast, a `scopeActive()` query-time filter (`where('expires_at', '>', now())`), and `isExpired()` — a genuine implementation, not a stub. **But**: no cleanup/cron/schedule/job logic was found in the model, and it wasn't checked elsewhere (Jobs/Console/Kernel) — if nothing physically purges expired rows, this repeats the exact anti-pattern this project's own research warns against (`09-reusable-patterns.md` #4: compute `expires_at` at write time *and* sweep via a locked cron job — never rely on filtering `now() - 24h` at read time alone, since expired rows then never get purged and every "active stories" query keeps scanning them forever). No `StoryAudience`-equivalent model was found either — Sngine's privacy/audience segmentation for stories may be missing entirely in nkhoj's version. Both are unconfirmed and should be checked directly in the repo before building on top of it.
- **Comments/Reactions exist on Blog, but aren't shared — and there are actually two separate, incompatible Comment systems already.** Verified by reading the actual files: `app/Core/Actions/{CrupdateComment,LoadChildComments,PaginateModelComments}.php` already implement a genuinely generic pattern — they accept any `Model $commentable`, filter by `$commentable->getMorphClass()` against `commentable_type`/`commentable_id` columns, and support materialized-path threading (`generatePath()`, `rootOnly()`/`childrenOnly()` scopes) — this is nkhoj's own pre-existing attempt at exactly the BeMusic-style generic comment engine. But they're hardcoded to one concrete class, `App\Models\Blog\Comment` (not `App\Domains\Blog\Models\Comment` — a *different*, older-namespace class with the morph columns and path logic). Separately, `app/Domains/Blog/Models/Comment.php` is a newer, simpler, **non-polymorphic** Comment tied to `post_id` only, with its own `CommentReaction` — no morph columns, no threading, doesn't match what `Core/Actions` expects at all. `Domains/QnA/Models` has a third, independent `AnswerComment.php` with **no reaction/vote model at all** — Q&A answers currently can't be upvoted. And `Domains/Blog/Models/StoryReaction.php` is a *fourth* separate reaction table. `app/Core` has no generic Reaction/vote action or model at all today — only the Comment side got a (half-finished, dual-implementation) generic treatment.
- **This means "build it as a Core module like BeMusic" is a consolidation task with a head start, not greenfield.** The right-shaped home already exists — `app/Core/` is nkhoj's own `common/foundation` equivalent (Actions/Contracts/Models/Policies/Services/Traits, exactly BeMusic's category list) — nkhoj doesn't need a new top-level folder, it needs: (1) pick the one canonical Comment model (the older, already-polymorphic `App\Models\Blog\Comment`, relocated/renamed into `App\Core\Models\Comment` with its namespace fixed, is the better-designed of the two — keep its morph columns and path threading), (2) migrate `Domains/Blog/Models/Comment` + `CommentReaction` rows into it, (3) build a new generic `Reaction`/`ReactionType` pair in `app/Core/Models` (`reactable_type`/`reactable_id` morph columns, composite unique index on `(reactable_type, reactable_id, user_id, reaction_type_id)` — no real FK is possible on a polymorphic column, so the unique index plus an app-level allow-list of valid reactable classes is the safeguard, per `engineering/unified-architecture.md` Module 6), migrating Blog's `Reaction`/`ReactionType` and `StoryReaction` data into it, (4) point QnA's `AnswerComment` at the consolidated Core Comment model instead of its own table — which ships Q&A answer-voting as a side effect, for free, once Reactions exist generically. Story itself moves out of `Domains/Blog` into its own `Domains/Story` (decision below) — either way, it calls the shared `Core\Models\Reaction`, not a bespoke `StoryReaction` table.

So "lacking, though it exists" is the accurate framing: the features aren't missing, they're **fragmented** (two incompatible Comment models, three separate reaction tables, zero generic Reaction layer where one would do) and have at least one **likely-missing lifecycle piece** (story expiry enforced only at read time, not physically swept) — exactly the kind of gap a fresh, from-scratch build wouldn't have, but that accumulates naturally in a live app that added each content type independently over time, including one half-finished attempt at the exact generic Comment engine this project wants (`app/Core/Actions/*`) that nothing was ever reconnected to.

## Final decision on Comment/Reaction/Story structure (2026-12-29)

The user confirmed the shape: **Blog stays a Domain. Comment and Reaction become shared, polymorphic Core modules. Story becomes its own Domain, separate from Blog.** The reasoning, and the concrete target structure:

**Why Comment/Reaction go in `app/Core/`, not a Domain:** they're a *behavior* any content type can have (Post, Answer, Story, a future Group post, a future Event), not a content type in their own right. That's the textbook case for the platform-generic layer — and nkhoj's `app/Core/` is already structurally that layer (it already holds cross-cutting things: bans, OTP, roles, base notifications). Putting Comment/Reaction there finishes a pattern nkhoj already started, rather than introducing a new one.

**Why Story does *not* go in `app/Core/`, even though it's being extracted:** Story is a content type with its own business rules (ephemeral lifecycle, audience/privacy, highlights) — the same category as Post or Answer, just with a time limit. Putting a content type inside the generic/platform layer is exactly BeMusic's own documented mistake (`common/foundation` importing the concrete `App\Models\User`/`Channel` — `sns-docs/architecture/cross-system-analysis/09-reusable-patterns.md` #11): a "generic" layer that depends on one product's concrete concept stops being generic. Story needs its own Domain so it can depend on Core (for Comment/Reaction), never the other way around.

**Target structure:**

```
app/Core/
  Models/Comment.php          ← relocated from App\Models\Blog\Comment, namespace fixed
  Models/Reaction.php         ← new, generic: reactable_type/reactable_id, user_id, reaction_type_id
  Models/ReactionType.php     ← new (or migrated from Blog's existing ReactionType)
  Actions/CrupdateComment.php, LoadChildComments.php, PaginateModelComments.php   ← already exist, just repoint at the relocated Comment model
  Actions/ToggleReaction.php, LoadReactionCounts.php, LoadWhoReacted.php          ← new, mirroring the Comment actions' shape
  Traits/HasComments.php      ← new: comments() morphMany, matches the existing HasBans/HasRoles trait convention already in Core/Traits
  Traits/HasReactions.php     ← new: reactions() morphMany
  Policies/CommentPolicy.php  ← already exists
  Policies/ReactionPolicy.php ← new

app/Domains/Blog/
  Models/Post.php  → use HasComments, HasReactions  (drops its own Comment/CommentReaction/Reaction/ReactionType classes once migrated)

app/Domains/QnA/
  Models/Answer.php → use HasComments, HasReactions  (drops AnswerComment; answers get voting for free)

app/Domains/Story/   ← new Domain, relocated out of Blog
  Models/Story.php, StoryHighlight.php, StoryAudience.php (new — the missing piece)
  Http/Controllers/StoryController.php
  Services/StoryService.php
  Jobs/PurgeExpiredStories.php   ← new — the missing locked-cron sweep
  Policies/StoryPolicy.php
  → Story.php uses HasReactions (drops StoryReaction entirely)
```

**Migration sequencing (live site — no flag day):** (1) build the Core Comment/Reaction tables + Core logic alongside the existing ones, nothing removed yet; (2) backfill-migrate Blog's Comment/CommentReaction/Reaction/ReactionType/StoryReaction rows into the new Core tables; (3) switch Blog's Post to `HasComments`/`HasReactions`, verify, then drop its old classes/tables; (4) switch QnA's Answer the same way — this is where answer-voting ships; (5) move Story's files into the new `Domains/Story`, switch it to `HasReactions`, add `StoryAudience` and `PurgeExpiredStories`; (6) only after all four are verified working, drop the now-unused old tables. Follow the `database-migration-management` skill's discipline throughout (real `down()` on every migration, backfill verified before any drop).

| Unified-architecture module | nkhoj status (per `NKHOJ-vs-SNGINE.md`) | Method | Why |
|---|---|---|---|
| Identity & Authentication | Largely built: 2FA columns, `HibpService`, `LoginAnomalyCheck`, `user_sessions`, `ExportAccountData`, `PurgeDeletedAccounts` | **Update existing** | Closer to "finish/verify" than "build" |
| User Profiles | Live social app already has user profiles | **Update existing** | Verify against Module 2's spec, extend fields |
| Posts / Content | `Domains/Blog` | **Update existing** | Add visibility/audience, wire to the new generic reaction/comment tables |
| Pages / Organizations | `Domains/Pages`, `SocialPages` | **Update existing** | Mostly already matches Module 11 |
| Search & Discovery | `SearchController`, FULLTEXT+LIKE fallback, suggest endpoint, throttled — already ahead of both reference systems | **Update existing** | Just extend indexing to new content types as they land |
| Notifications | `CreateNotification` job already queued | **Update existing** | Extend channels/preference matrix (Module 9) |
| Reporting / Moderation | `Domains/SpamGuard`, spam-control routes | **Update existing** | Extend rules, don't replace |
| Subscription / Monetization | `Domains/Membership`, `Memberships` models | **Update existing** | Audit against Module 16's ledger/invoice-amount requirement before extending |
| Administration | Per-domain admin controllers already exist (e.g. `AnnouncementAdminController`-style) | **Update existing** | Keep the one-admin-controller-per-domain pattern, don't build a parallel dispatcher |
| API & Mobile Integration | `routes/api.php`, Sanctum, `LogApiRequest` audit log — already ahead of both reference systems | **Update existing** | Add OpenAPI generation (Module 19) as an enhancement, not a rebuild |
| SEO & Public Content | JSON-LD already on Events | **Update existing** | Extend the same pattern to Posts/Pages |
| Privacy & Permissions | `HasRoles`/`isAdmin()` gate exists (used by the announcements port) | **Update existing, but add the missing piece** | The single canonical `ResolveVisibility()` function (Module 14) is new — nkhoj's current checks are per-feature, not unified |
| **Social Graph (friends/follow/block)** | Not present — "Topics" follow/mute is a different model (per-topic, not per-person) | **Create new Domain** | This is the one primitive almost everything else (Feed, Messaging, Privacy) depends on — build first |
| **Comments / Reactions (generic polymorphic)** | Partially exists, fragmented: two incompatible Comment models (`App\Models\Blog\Comment`, polymorphic/threaded, driven by `app/Core/Actions/*`; and `App\Domains\Blog\Models\Comment`, `post_id`-only, non-polymorphic), plus `CommentReaction`, `Reaction`/`ReactionType`, `StoryReaction`, and QnA's reaction-less `AnswerComment` | **Decision (2026-12-29): consolidate into `app/Core/` as shared polymorphic models** | Blog stays a pure content Domain; it stops owning Comment/Reaction classes and consumes the Core engine via `HasComments`/`HasReactions` traits, same as every other Domain (QnA, Story). See the dedicated breakdown below |
| **Stories** | Exist, nested inside `Domains/Blog` (`Story`/`StoryHighlight`/`StoryReaction` models, `StoryController`/`StoryReactionController`) — expiry is cast and scoped (`scopeActive`, `isExpired()`) but no cleanup/cron/job found; no audience/privacy model found | **Decision (2026-12-29): own Domain, `app/Domains/Story/`** | Story is a content type (like Post/Answer), not a generic cross-cutting behavior — it must not live in Core (that would repeat BeMusic's own DIP mistake of a "generic" layer depending on a concrete product concept) and must not stay nested in Blog (Blog is a different content type with its own lifecycle). It consumes Core's Comment/Reaction engine the same way Blog and QnA do |
| **News Feed Engine** | Not present (nkhoj has content types but no personalized aggregation feed) | **Create new Domain** | Build last among the new ones — depends on Social Graph + Posts + Comments/Reactions all existing first |
| **Messaging** | Not present | **Create new Domain** | No existing DM/conversation system to extend |
| **News Feed Engine** | Not present (nkhoj has content types but no personalized aggregation feed) | **Create new Domain** | Build last among the new ones — depends on Social Graph + Posts + Comments/Reactions all existing first |
| **Messaging** | Not present | **Create new Domain** | No existing DM/conversation system to extend |
| **Groups / Communities** | Not present (Topics ≠ Groups: no membership roles/approval) | **Create new Domain** | Could reuse Topics' follow/mute table as a starting point, but membership/role semantics are new |
| **Hashtags / Trending** | Not present | **Create new Domain** | Small, low-risk, can be built any time after Posts |
| **Analytics** | Not present | **Create new Domain** | Lowest priority — build once there's real traffic data to compute from |
| Media Management | Upload handling exists per-feature (Blog/Recipe images) but not as one shared pipeline | **Hybrid** | Wrap existing upload code in the one shared, content-sniffing-validated pipeline (Module 7) rather than duplicating it per feature |

**Fastest path overall, in order:** (1) Social Graph, (2) generic Comments/Reactions, (3) Media pipeline consolidation, (4) News Feed Engine — these four unlock everything else and are purely additive, so they carry no regression risk to the live site. In parallel, anywhere nkhoj already has a close match (Search, Notifications, SpamGuard, Membership, API, Admin, SEO), extend it opportunistically rather than waiting — those updates are lower-risk and don't block the new Domains.

## Most attractive user-facing features to port, excluding the feed (asked 2026-12-29)

Ranked by product value, not architectural elegance — distinct from the pattern-level rankings in `sns-docs/architecture/cross-system-analysis/09-reusable-patterns.md`. Full evidence for every row: `engineering/feature-mapping.md` (Sngine) and `sns-docs/architecture/cross-system-analysis/06-feature-comparison.md` (both systems).

1. **Stories (24h ephemeral + highlights)** — Sngine. Genuinely well-engineered (stored-expiry-at-write-time + locked cron sweep, highlights pin out of the sweep by flag not copy) — Sngine's single cleanest subsystem in the whole comparison.
2. **Comments/reactions with Wilson-score ranking** — BeMusic. A real "best"-sort algorithm (not a gimmick), a generic `morphTo` comment system attachable to any model, upvote/downvote incl. anonymous IP-based voting.
3. **Live streaming (Agora/LiveKit, OBS/RTMP ingress)** — Sngine. Config-selectable provider, server-minted role-scoped tokens — a mature subsystem, not a half-built one.
4. **Messaging (1:1 + group DMs, pay-per-unlock messages)** — Sngine. Full-featured, including a monetizable paid-message gate; BeMusic has none.
5. **Groups / Pages / Events as three genuinely distinct primitives** — Sngine. Pages: instant-like, no approval. Groups: approval + optional screening questions. Events: three independent combinable RSVP flags. Each models a different real-world membership shape correctly instead of forcing one generic "join" table.
6. **"Verified creator" (Backstage) request flow** — BeMusic. A creator-economy hook: user applies, admin approve/deny with role/claim side effects — one typed request table, reusable for "apply for verified/creator status" generally.
7. **Channels (curated cross-type collections)** — BeMusic. Admin/creator-curated, ordered collections spanning 6 content types — a ready-made Discover/Featured surface.
8. **Gamification: badges, coin rewards, leaderboard, merits/points** — Sngine (BeMusic has none). Retention-driving, and the reward-rules overlap between Sngine's two systems is already flagged for consolidation in `06-feature-comparison.md`.
9. **Per-type, per-channel notification preferences** (browser/email/mobile push) — BeMusic. Lets users tune noise instead of an all-or-nothing switch; directly reusable pattern.
10. **Pluggable search** (MySQL fulltext → Algolia/Elasticsearch/Meilisearch via one config value) — BeMusic. Scales from launch to a dedicated search backend without a rewrite.
11. **Monetization: wallet, subscriptions, pay-per-unlock content** — both. High business value, but the ledger/billing-integrity gap in both reference systems means the *feature* is worth porting, the *money-handling code* is not (see Module 16 in `engineering/unified-architecture.md`).
12. **AI content-authoring assist** (multi-provider, per-feature) — Sngine. Modern, attractive creator tool; Sngine's provider abstraction is reusable even though its moderation-classifier hook was never wired up.
13. **Reels (short-form video)** — Sngine. A standalone, popular content format, simpler to port than the feed since it's just reverse-chronological, no ranking.
14. **Menu editor** (already covered above) and **native mobile app** (scope pending the user's "both, eventually" answer) round out the list but are operator/infrastructure-facing rather than end-user-attractive in the same way as 1-13.

## User's explicit BeMusic priorities for Path A (2026-12-29)

The user named five BeMusic patterns as the ones they like best and want prioritized when porting into nkhoj — see [[feedback-bemusic-priorities]] (memory) and `engineering/unified-architecture.md` for where each lands:

1. **Modular core system** — already nkhoj's own convention; no new work needed, just keep following it as new Domains are added above.
2. **React SPA frontend** — a frontend-stack decision independent of the backend Domain work above; needs its own scoping once backend Domains are far enough along to need a UI.
3. **Mobile view** — **ambiguous, needs the user's clarification** (asked separately): BeMusic's actual "mobile" story is a native Flutter app consuming a `MobileBootstrapData` bootstrap-API payload (themes/menus/user/settings/locale), not just a responsive web layout. These are very different scopes (a native mobile app + bootstrap API vs. responsive CSS on the React SPA) and the roadmap can't be sequenced for this until it's resolved.
4. **Menu editor** — newly added as its own small module, `Domains/Navigation`, in `engineering/unified-architecture.md` Module 17 (Administration). Low-risk, purely additive — can be built any time, independent of the Social-Graph-first sequencing above.
5. **Common/core shared polymorphic design** — already the #1-ranked Tier 1 pattern in `sns-docs/architecture/cross-system-analysis/09-reusable-patterns.md`; covered by the "generic Comments/Reactions" step in the fastest-path order above.

## Module sequencing (dependency-ordered)

Each module lists: what "done" means, its hard dependencies, its main risk, and the testing/security gate it must pass before being considered complete, per the mission's operating rules.

### Tier 0 — Foundation (blocks everything else)

| Module | Acceptance criteria | Depends on | Main risk | Gate |
|---|---|---|---|---|
| Auth (register/login/social login/2FA) | User can register, verify email, log in via password or OAuth provider, enable TOTP 2FA; bcrypt only, no legacy fallback | — | Password/session design errors are the costliest to fix post-launch | Feature tests for every auth path + a dedicated security review before merge |
| Authorization (roles/policies) | Every mutating action has an explicit Policy; no flat boolean role checks | Auth | Under-scoping policies reintroduces the IDOR-risk pattern noted in `security-audit.md` | Authorization tests per policy, including negative cases |
| Core schema + migrations | All Tier 0-2 tables exist with real FKs, decimal money columns, composite indexes per `performance-analysis.md` | — | Schema decisions are expensive to reverse once data exists; **both** Sngine and BeMusic ship zero enforced FKs (`sns-docs/architecture/cross-system-analysis/04-database-comparison.md`) so neither reference proves this is easy — verify independently | Schema review against `engineering/database-analysis.md` + `database-migration-management` skill before first migration ships |

### Tier 1 — Identity & graph

| Module | Acceptance criteria | Depends on | Main risk | Gate |
|---|---|---|---|---|
| User profiles | View/edit own profile, public profile page, custom fields | Tier 0 | — | Feature tests |
| Social graph (friends/follow/block) | Friend request lifecycle, one-directional follow, mutual blocking hides both directions | Tier 0 | Getting the friends-vs-follow distinction wrong cascades into feed/privacy bugs | Unit tests per state transition |

### Tier 2 — Content core

| Module | Acceptance criteria | Depends on | Main risk | Gate |
|---|---|---|---|---|
| Posts (text/photo/video, polymorphic types) | Create/edit/delete, privacy-scoped visibility, comments + reactions via one generic polymorphic table | Tier 1 | Repeating the per-type reaction-table duplication found in Sngine | Design review confirming the generic reactions table before building a second post type |
| News feed | Correct visibility filtering (privacy/blocks/hidden), hybrid fan-out architecture from day one | Posts, Social graph | This is the #1 scale risk found in Sngine — must not be copied | Load test at 3 connection-count tiers before sign-off (see `performance-analysis.md`) |
| Stories | 24h stored-expiry + scheduled cleanup job, highlights as a flag not a copy | Posts | — | Feature tests covering expiry boundary |
| Media engine | Upload validation by content-sniffing (not extension/client-MIME trust) for every media type, queued transcoding, Storage-facade-backed, signed URLs for private media | Tier 0 | Repeating the extension-only validation gap found in Sngine — and BeMusic's own newer, better-engineered pipeline (Action-based, resumable Tus + S3 transports, pluggable serving strategy) has the *same* client-trust gap just dressed differently (`sns-docs/architecture/cross-system-analysis/07-security-comparison.md`) — adopt the pipeline shape, not the validation step | Security review of upload path specifically, including an SSRF check if any server-side remote-URL fetch is added (confirmed High-severity finding in BeMusic) |

### Tier 3 — Communities

| Module | Acceptance criteria | Depends on | Main risk | Gate |
|---|---|---|---|---|
| Groups | Privacy levels, join approval + optional screening questions, admin roles | Tier 1-2 | Single-owner invariant must be a DB constraint, not scattered `if` guards (Sngine's gap) | Unit test attempting to demote/remove the sole owner |
| Pages | Instant "like," page-authored posts, page inbox via the same polymorphic conversation pattern as DMs | Tier 1-2, Messaging | — | Feature tests |
| Events | Combinable invited/interested/going flags | Tier 1-2 | — | Feature tests |
| Forums | Independent of Groups/Pages/Events; reuse the generic reaction table | Tier 2 | — | Feature tests |

### Tier 4 — Communication

| Module | Acceptance criteria | Depends on | Main risk | Gate |
|---|---|---|---|---|
| Messaging | 1:1 and group DMs, polymorphic participant model shared with Pages | Tier 1 | — | Feature tests, including N-party conversations |
| Notifications | Multi-channel (database/broadcast/mail) via Laravel Notifications | Most content modules | — | Tests per trigger event |
| Realtime | Laravel Reverb + Echo; typing/presence/new-message/new-notification events | Messaging, Notifications | Single-daemon scaling risk found in Sngine — confirm Reverb's horizontal story (Redis broadcasting) before launch. BeMusic's `WebsocketProviderAPI` contract (pluggable Pusher/Ably/Reverb/Null) is a good adoptable shape for provider flexibility, but it only wires one channel in that reference system (no presence/chat) and disables TLS verification on outbound provider calls — build out the channels this platform actually needs and keep TLS verification on | Load test for concurrent connection ceiling |

### Tier 5 — Platform maturity

| Module | Acceptance criteria | Depends on | Main risk | Gate |
|---|---|---|---|---|
| Search & discovery | Laravel Scout with MySQL fulltext as the default driver and a pluggable upgrade path (Algolia/Elasticsearch/Meilisearch) — directly adopting BeMusic's verified pattern (`sns-docs/architecture/cross-system-analysis/06-feature-comparison.md`) — relevance ranking, rate-limited suggest endpoint | Tier 2-3 | BeMusic itself leaves Scout's `queue` config at the package default (`false`); set it explicitly to avoid synchronous in-request reindexing | Feature tests + rate-limit tests |
| Hashtags/trending | Simple frequency-based trending, no ML | Tier 2 | Resist the temptation to over-engineer per the mission's "no ML without justified requirement" rule | — |
| Reporting/moderation | Rules-based spam detection with an explicit, *used* extensibility hook for a future classifier (fixing the unused-hook gap found in Sngine) | Tier 2-3 | — | Security review |
| Admin dashboard | Policy-gated resource areas reusing the same domain controllers as the regular app (BeMusic's pattern — no parallel admin dispatcher tree, `sns-docs/architecture/cross-system-analysis/06-feature-comparison.md`), real (never hardcoded/sample) metrics | All above | Repeating Sngine's fake-dashboard-data-on-missing-module pattern or its 5,539-line single-dispatcher design | Manual QA pass with each feature flag off |
| API layer | One versioned REST API (`/api/v1`), Sanctum auth, Resources for every response, OpenAPI spec generated from code + a typed client generated from the spec (adopting BeMusic's `dedoc/scramble`+`orval` pattern) | All above | Repeating Sngine's two-parallel-API-surfaces mistake; repeating BeMusic's "one scheme, but `optionalAuth` everywhere" mistake, which already caused a live auth-bypass bug in that reference system — route groups default to requiring authentication, not the reverse | API tests per endpoint, including an authenticated/unauthenticated/wrong-owner case for each |

### Tier 6 — Monetization (build only if the product needs it)

| Module | Acceptance criteria | Depends on | Main risk | Gate |
|---|---|---|---|---|
| Wallet/ledger | `decimal` money columns, every balance change wrapped in a DB transaction with the ledger write, an `invoices`-equivalent table that actually stores the amount it represents | Tier 0 | Repeating the balance/ledger desync risk found in Sngine (its single biggest architectural risk) — BeMusic has a narrower version of the same gap (an `invoices` table with no amount column at all, `sns-docs/architecture/cross-system-analysis/04-database-comparison.md`), confirming neither reference system is a safe copy target here | Integration tests simulating concurrent writes to the same wallet |
| Subscriptions | Laravel Cashier; permissions/feature-gating attach to the plan itself through the same code path as role-based checks (BeMusic's standout reusable pattern, `sns-docs/architecture/cross-system-analysis/03-authentication-comparison.md`) | Wallet | — | Feature tests covering renewal/cancellation/failed-payment |
| Payment gateways | Unified `PaymentGateway` interface + adapter per provider, added one at a time, only as actually needed | Wallet | Repeating the ad-hoc-per-gateway-code pattern found in Sngine; webhook signature verification must fail closed if its own secret is unconfigured, never silently trust an unsigned payload — a confirmed real gap in BeMusic's Stripe handler | Security review per gateway adapter (webhook signature verification mandatory, including the missing-secret case) |

### Tier 7 — AI features (optional, explicitly scoped)

| Module | Acceptance criteria | Depends on | Main risk | Gate |
|---|---|---|---|---|
| Content-authoring assist | Swappable provider interface (OpenAI/Anthropic/etc.), per-feature provider selection, credits reserved-then-refunded | Tier 2 | Sending user data to a third party without an audit trail (gap found in Sngine) | Privacy review; persist a prompt/response audit log this time |
| AI-assisted moderation (optional) | Wires into the spam-check pipeline's extensibility point (the thing Sngine built but never used) | Tier 5 moderation, Tier 7 provider interface | False-positive rate on real content | Precision/recall evaluation against a labeled sample before enabling in production |

## Cross-cutting acceptance criteria (every module, every tier)

- No feature ships without: the relevant feature test, an authorization test proving a non-owner/non-member is rejected, and a migration with real foreign keys.
- No admin-facing metric may be a hardcoded placeholder, even temporarily — show "not available" instead.
- Every money column is `decimal`, every balance mutation is DB-transaction-wrapped with its ledger row — this applies to **every** denormalized counter (likes, plays, views), not just currency, per BeMusic's own confirmed counter-drift finding.
- Every third-party API call that includes user content gets a persisted audit record of what was sent and when.
- Every route group defaults to requiring authentication; "public"/"optional auth" is an explicit, narrow, reviewed exception — never the baseline (closing the confirmed live bug this exact posture caused in BeMusic).
- Every mass-assignable model uses an explicit field allow-list, every controller that touches it — a correct pattern used inconsistently (confirmed in BeMusic's own codebase) protects nothing.
- Every outbound HTTP call (to a payment gateway, realtime provider, or any third-party API) keeps TLS certificate verification on, unconditionally.
- Every webhook/signature check fails closed when its own secret/configuration is missing.

## Suggested next engineering task

Before any Tier 0 code is written: **resolve the Path A/B/C decision above** (extend nkhoj, BeMusic-informed fresh build per `engineering/unified-architecture.md`, or a fresh build informed by neither codebase's structure), then re-scope this roadmap's Tier 0 against whichever codebase it lands in (nkhoj's existing `app/Domains/` conventions if Path A; a fresh Laravel skeleton informed by `engineering/unified-architecture.md` if Path B or C). Everything else in this document is written to transfer unchanged across all three paths.
