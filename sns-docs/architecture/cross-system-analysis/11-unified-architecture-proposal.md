# Unified Architecture Proposal (summary)

Full per-module design is in `engineering/unified-architecture.md` (Phase 6 deliverable). This file is the bridge from comparison to proposal — the architectural decisions the module design assumes.

## Core decision: modular monolith, Laravel-native

Evaluated against the mission's explicit instruction to consider a modular monolith before microservices: nothing in either reference system's actual operational scale (Sngine: single-server-oriented with optional Redis; BeMusic: single Laravel app + one submodule package) justifies microservices at launch. **Decision: a modular monolith**, structured as domain modules under `app/Domains/<Feature>/` (matching the `nkhoj` precedent already found in this workspace's prior research — see `.claude/CLAUDE.md`'s three-way decision point), each with its own Models/Services/Actions/Http/Events/Policies — not BeMusic's split of "one small product app + one giant shared package," and not Sngine's monolith-with-traits.

## What the independent platform takes from each reference, concretely

| Decision | Source | Why |
|---|---|---|
| Framework | Laravel (12 at time of writing) | Already the mission's explicit preference; BeMusic confirms the stack (Sanctum, Reverb/broadcasting, Scout, Fortify, Horizon) is a viable, current reference for a real production app of comparable complexity |
| Module boundary style | Domain folders (`app/Domains/<Feature>/{Models,Services,Actions,Http,Events,Policies}`) | Avoids BeMusic's platform/product DIP violation by not having a separate "generic package" at all — one codebase, clearly bounded domains, contracts only where a provider is genuinely swappable (storage, search, notification channel, payment gateway) |
| Business logic organization | Single-action command classes (one verb-phrase class, one `execute()`), per BeMusic Tier-1 pattern | Confirmed to keep controllers thin in BeMusic's own best examples (`PlaylistController`, `TrackController`) |
| Social graph | Sngine's functional model (friends+follows+block), reimplemented as an explicit state machine with DB-level invariants | Only functional reference for this domain; Sngine's *implementation* (scattered `if` guards) is explicitly excluded |
| Feed engine | Neither reference; hybrid fan-out designed fresh per `sns-feed-engine` skill | Sngine's fan-out-on-read is the #1 risk to avoid; BeMusic has no feed to inform ranking |
| Content/reactions model | BeMusic's polymorphic behavior-pivot pattern (likeable/commentable/votable/taggable), with real FKs added | Composes better than Sngine's single `posts` hub; both need FKs added since neither has them |
| Comments | BeMusic's `morphTo('commentable')` + materialized-path threading | Closest to a correct generic implementation found in either system |
| Ranking (votes/comments) | BeMusic's Wilson-score pattern | Statistically sound, reusable as-is |
| Permissions | BeMusic's user+role+plan unified permission attachment, reimplemented with a cache layer and Policy-based enforcement | Directly solves the feature-flag-vs-subscription-tier problem the platform will eventually face |
| Auth | Fortify+Sanctum composition (BeMusic's stack), with Sngine's weak-hash mistake and BeMusic's own rate-limiting gaps both explicitly closed | Modern, well-supported first-party Laravel packages; neither reference's auth implementation is adopted wholesale |
| Money/billing | Built from first principles (decimal columns, transactional ledger writes) — explicitly NOT copying either system | Both get this wrong in different ways (see `04-database-comparison.md`) |
| Media/uploads | BeMusic's Action-pipeline + Tus/S3 transports + `FileResponseFactory` serving strategy, with mandatory content-sniffing added at the validation step | Most complete upload architecture found in either system; its one real gap (trust-the-client validation) is fixed, not inherited |
| Search | BeMusic's Scout-driver-abstraction (MySQL fulltext default, pluggable upgrade path) | Directly adoptable; Sngine's search wasn't deeply researched and isn't a comparison point |
| Realtime | BeMusic's pluggable-broadcast-driver contract, built out with the channels (presence, typing, live counters) BeMusic itself never needed to build | Sngine's dual-implementation/SPOF realtime is explicitly excluded |
| Notifications | BeMusic's per-type/per-channel preference matrix, applied across Sngine's broader notification-trigger surface (an SNS needs more notification *triggers* than a music app does, even though the *delivery* pattern is the same) | Combines each system's strength |
| Frontend | React 19 SPA + OpenAPI-generated typed client (BeMusic's stack and Scramble+orval pattern) | Modern, currently-working reference; Sngine's server-rendered Smarty approach is not adopted |
| Admin | Policy-gated resource controllers per admin area, reusing the same domain controllers (closer to BeMusic's approach than Sngine's monolithic switch dispatcher); Filament considered for the fast 80% per `engineering/feature-mapping.md` | Avoids Sngine's unmaintainable single-dispatcher pattern |
| Third-party extensibility | Open question — Laravel's native events/listeners by default; Sngine-style plugin/hook registry only if a confirmed product requirement emerges | No current evidence either reference system's extensibility model is needed at launch |

## What this does NOT resolve

This proposal assumes the independent platform is a genuinely new codebase informed by both references. It does **not** resolve the still-open three-way decision recorded in `.claude/CLAUDE.md`: extend the existing live **nkhoj** Laravel app, use this BeMusic-informed design as a from-scratch foundation, or build fresh independent of both. See `engineering/implementation-roadmap.md` for that decision point and `engineering/unified-architecture.md` for the full per-module breakdown assuming the decision is made.
