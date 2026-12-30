---
name: laravel-architecture
description: Use when designing or reviewing the overall structure of the independent Laravel SNS platform (new modules, service boundaries, where logic should live) — covers the architectural lessons verified from reverse-engineering Sngine v5.1's monolithic, trait-based design.
---

# Laravel architecture

## Purpose

Guide structural decisions for the independent Laravel SNS platform so it does not reproduce the architectural debt found in Sngine v5.1 (see `engineering/technical-debt.md` and `engineering/feature-mapping.md` for the full evidence trail — every claim here is sourced from actual code inspection, not assumption).

## When to activate

- Starting a new feature module (deciding where its logic/controllers/models live).
- Reviewing a PR that adds a new domain concept.
- Deciding whether logic belongs in a controller, a service class, a model, a job, or an event listener.
- Any time "god object" or "fat model" is a live risk — e.g. a `User` model growing feature-specific methods.

## Architectural principles (verified lessons from Sngine)

1. **No global state, ever.** Sngine's entire logic layer depends on `global $db, $system, $smarty, $user` reachable from any of ~55 traits mixed into one class. This is the single biggest reason that codebase is hard to test or reason about. In Laravel: inject dependencies via the container; never reach for a facade as a substitute for a collaborator a class should receive explicitly in non-trivial services.
2. **Domain-scoped services, not a god-object.** Sngine's `class-user.php` (6,326 lines, ~55 traits) does auth, social graph, feed, messaging, and more, all in one place. Use one service class per bounded concern (`FriendshipService`, `FeedService`, `ConversationService`, ...), each with a narrow, testable public API.
3. **The framework is the router.** Sngine has no PHP-side router for its web app — Nginx's rewrite map is the entire URL schema. Laravel's router is a first-class citizen; route definitions belong in `routes/`, not inferred from infrastructure config.
4. **One API surface, one auth scheme.** Sngine ships two independent, differently-authenticated API layers (`apis/php/` with HMAC+JWT, and `api.php`/`developers.php` with app_id/app_secret) that evolved in parallel. Decide the API auth strategy once (Sanctum, typically) and never add a second parallel surface.
5. **Decouple what is actually optional.** Sngine's monetization module is a separately-licensed, dynamically-fetched add-on — a real design choice, but one that makes the billing layer unauditable and revocable by a third party. If a feature area is genuinely optional, use Laravel's own mechanisms (feature flags, conditional service providers) — never couple "optional" to "fetched at runtime from outside your own deploy."
6. **Prefer composition over inheritance-by-trait-pile.** A single model gaining 10+ traits is the same anti-pattern as Sngine's `User` class, just moved into PHP's trait system instead of avoided.

## Implementation guidelines

- New feature → new `app/Domains/<Feature>/` (or `app/Models` + `app/Services` + `app/Http/Controllers` if the codebase doesn't use a domain convention) — never add methods to an existing unrelated model or service.
- Controllers stay thin: validate (FormRequest), call one service method, return a Resource/view. No query building in controllers.
- Business rules and queries live in Services, not in Eloquent model methods, once a model's query logic exceeds a handful of simple scopes.
- Cross-cutting concerns (notifications, audit logging, cache invalidation) go in model Observers or event listeners, not inline in every call site that mutates the model.

## Database considerations

- Every table gets real foreign keys from the first migration — Sngine has **zero** FK constraints across 204 tables, which is the single largest piece of debt this platform must not repeat (see `engineering/database-analysis.md`).
- Favor Eloquent polymorphic relations over ad-hoc `type` string columns with no DB constraint, following the pattern in `sns-feed-engine` and `social-graph` skills.

## Security requirements

- See `authentication-security` skill for auth/session specifics. At the architecture level: authorization decisions belong in Policies, resolved through the container — never as scattered `if ($user->_is_admin)`-style checks copy-pasted per feature (Sngine's actual pattern, confirmed in `sns-docs/security/authorization-permissions.md`).

## Common failure patterns to avoid

- A model or service accumulating unrelated responsibilities over time ("just add one more method, it's convenient") — this is exactly how Sngine's `User` class reached 6,326 lines.
- Two ways to do the same thing (two API surfaces, two auth schemes, two realtime servers — Sngine has all three). Pick one, deprecate the other immediately if it appears.
- Treating infrastructure config (Nginx rewrites, Docker Compose) as part of the application's routing/architecture rather than as deployment detail.

## Debugging procedures

- When a bug spans "which layer owns this logic," check: is this validation (FormRequest), authorization (Policy), business rule (Service), or presentation (Resource/view)? Misplaced logic is the most common root cause of hard-to-trace bugs in this style of app.
- Trace a request top-down: Route → FormRequest → Controller → Service → Model/Event, and confirm each layer does only its own job before looking deeper.

## Testing requirements

- Service classes get unit tests with mocked collaborators.
- Controllers get feature tests (HTTP-level, real DB via `RefreshDatabase`).
- Any service touching money, permissions, or data visibility gets an explicit negative-case test (wrong user, wrong role, wrong state).

## Documentation requirements

- Every new domain module gets a short README or ADR entry (`sns-docs/decisions/`) explaining why it's structured the way it is, especially if it deviates from the conventions above.
- Update `engineering/feature-mapping.md` when a module is actually built, marking it done and noting any deviation from the original recommendation (with rationale).

## Cross-system update (BeMusic, 2026-12-29)

A second reference system — Laravel BeMusic, a real Laravel 12 app (`sns-docs/research/bemusic/`) — was reverse-engineered and compared (`sns-docs/architecture/cross-system-analysis/`). It confirms Laravel itself is a viable, current foundation (Sanctum, broadcasting, Scout, Fortify, Horizon all wired in a real production app of comparable complexity) but shows that "it's Laravel" does not by itself prevent architectural debt — it just moves to different places:

7. **A platform/product package split must bind to contracts, not concrete classes.** BeMusic splits into a "generic" shared package (`common/foundation`) and a product app (`bemusic/app`) — the right *shape* for a modular monolith's shared core — but the shared package hard-imports the product's own concrete `User`/`Channel` classes in 88 files, inverting the dependency it was supposed to abstract. If this platform's design uses a similar shared-core/domain-module split, the shared core binds to an interface (`Authenticatable`, a `HasChannel` contract, etc.), never to a concrete domain model.
8. **"Optional auth, enforce in the action" is not a substitute for route-level deny-by-default.** BeMusic applies `optionalAuth:sanctum` across its entire API route group and relies on per-action `Gate::authorize()` calls for real enforcement — and this already produced a live bug (an action that tried to add auth via `$this->middleware('auth')` inside its own body, a Laravel no-op, leaving the endpoint effectively unauthenticated). Route groups in this platform default to deny-by-default; "optional auth" is an explicit, reviewed, narrow exception, never the baseline posture.
9. **A correct pattern used inconsistently provides no protection.** BeMusic allow-lists mass-assignable fields correctly in `TrackController`/`AlbumController` but not in `PlaylistController` (which does `$model->fill($request->all())->save()` against a `$guarded=[]` model) — the same class of risk as Sngine's scattered-`if`-authorization pattern, just in a different layer. Prefer structural enforcement (a base controller/trait that only ever accepts an explicit field allow-list) over "the right way to do it, present somewhere in the codebase."

## References

- `engineering/feature-mapping.md` — full feature-by-feature Sngine→Laravel mapping.
- `engineering/technical-debt.md` — the full debt list this skill exists to prevent repeating.
- `sns-docs/architecture/overview.md`, `sns-docs/architecture/request-routing.md` — primary evidence.
- `sns-docs/research/bemusic/02-framework-architecture.md`, `06-controller-service-model-flow.md`, `15-design-patterns.md` — BeMusic's architecture, independently verified.
- `sns-docs/architecture/cross-system-analysis/01-architecture-comparison.md`, `02-framework-comparison.md`, `09-reusable-patterns.md`, `10-anti-patterns.md` — the direct comparison this update summarizes.
