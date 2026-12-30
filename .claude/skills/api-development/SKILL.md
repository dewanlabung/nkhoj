---
name: api-development
description: Use when designing or implementing the REST API layer (web/mobile clients, third-party developer apps) for the independent SNS platform — grounded in a verified finding that Sngine v5.1 ships two parallel, differently-authenticated API surfaces that should not be repeated.
---

# API development

## Purpose

Build one coherent, versioned API surface with one authentication scheme — Sngine v5.1's verified mistake is having two independent API layers that evolved in parallel with different auth models and no real use of its own version constant.

## When to activate

- Designing any new API endpoint.
- Adding third-party/developer app access (OAuth-style integrations).
- Reviewing a PR touching `routes/api.php` or API Resources/Controllers.
- Deciding on API versioning strategy.

## Architectural principles (verified from Sngine)

1. **One API surface.** Sngine has `apis/php/` (an Express.js-style PHP micro-router for mobile apps, with per-app HMAC via `x-api-key`/`x-signature`/`x-timestamp` plus per-user JWT via `x-auth-token`) and, separately, `api.php` + `developers.php` + `developers_apps*` tables (a simpler `app_id`/`app_secret`/`access_token` OAuth-style scheme for third-party integrations) — two different auth models maintained in parallel. **This platform gets one `routes/api.php`, one auth scheme (Sanctum, with personal access tokens for third-party/developer use and session/cookie auth for the first-party web app).**
2. **Version the API for real, from the first endpoint.** Sngine defines an `API_VER` constant (`1.0`) that is never actually used for route versioning (confirmed in research) — version is defined but decorative. Use `Route::prefix('v1')`/`Route::prefix('v2')` (or header-based versioning, chosen deliberately) from the very first API route, so it's load-bearing when a v2 is eventually needed, not retrofitted.
3. **Third-party/developer apps need their own access model, distinct from first-party mobile clients.** Sngine's `developers_apps`/`developers_apps_categories`/`developers_apps_users` tables model app registration, categorization, and per-user app authorization — a reasonable shape for an OAuth-style "connect your account to a third-party app" flow. If this platform wants a developer-app ecosystem, Laravel Passport (OAuth2 server) is the natural fit; if it only needs first-party mobile API access, Sanctum alone is simpler and sufficient — don't build both schemes unless both use cases are real.
4. **Log API usage from day one.** (Cross-referenced from the nkhoj comparison research: nkhoj's own API already does per-call audit logging via `LogApiRequest`.) Every API request should be attributable (who, when, which endpoint, rate-limit bucket) for both security and debugging.

## Implementation guidelines

- Every endpoint: FormRequest for validation, a Resource class for the response shape (never return a raw model/array), consistent error envelope (`{data, meta, errors}` is a reasonable default, matching the pattern already used in the related nkhoj codebase per prior comparison research).
- Rate-limit every public write and every search/suggest endpoint explicitly (`throttle:` middleware) — don't rely on infrastructure-level rate limiting alone.
- Owner-only writes go through a Policy, resolved the same way as the web app's authorization (no separate API-only authorization logic).

## Database considerations

See `database-architecture` skill. API-specific: if building a developer-app ecosystem, model app-to-user authorization as its own pivot table with explicit scopes, not a blanket access token.

## Security requirements

- Signature/HMAC schemes (if used for server-to-server integrations) must validate timestamp freshness to prevent replay, matching the intent (though not necessarily the implementation) of Sngine's `x-timestamp` header.
- Personal access tokens (Sanctum) should be scoped and revocable per-device/per-app, not a single long-lived blanket token.
- Every API error response must avoid leaking internal details (stack traces, query errors) — map exceptions to a clean error envelope.

## Common failure patterns to avoid

- Adding a second API auth scheme "just for this one integration" instead of extending the existing one (exactly how Sngine ended up with two surfaces).
- Defining a version constant that nothing actually reads or branches on.
- Returning raw Eloquent models from an endpoint instead of an explicit Resource (couples the API contract to the DB schema).

## Debugging procedures

- Unexpected 401/403 → check which auth scheme (session vs. token) the request actually used, and confirm there's only one scheme to check in the first place.
- API behaving differently for mobile vs. web → check for drift between two code paths that should be the same Controller/Service, just different auth middleware.

## Testing requirements

- Every endpoint gets an API test (authenticated + unauthenticated + wrong-owner cases).
- Rate-limit tests for every throttled endpoint.
- A contract test (or at minimum a Resource-shape test) so response structure changes are caught deliberately, not accidentally.

## Documentation requirements

- Every new endpoint gets an entry in the API reference (`sns-docs/api/`), matching the "a row in docs/API.md for every new endpoint" discipline already identified as a good practice in the related nkhoj codebase.

## Cross-system update (BeMusic, 2026-12-29)

Laravel BeMusic (`sns-docs/research/bemusic/02-framework-architecture.md`, `09-frontend-and-blade-architecture.md`) ships exactly the "one API surface" principle 1 recommends — a single `v1`-prefixed route group — and adds a pattern worth adopting outright, plus a route-level risk worth excluding:

5. **Generate the API spec from code, then generate the client from the spec.** BeMusic uses `dedoc/scramble` to auto-generate an OpenAPI 3.1 spec directly from routes/FormRequests/Resources (with a public-vs-internal docs split by route-prefix/tag), and `orval` to generate a typed TypeScript client from that spec. This eliminates an entire class of frontend/backend drift that hand-maintained API docs (Sngine has none in any formal sense) are prone to — adopt this pipeline for the independent platform's own API.
6. **"One auth scheme" must still be deny-by-default at the route-group level, not just singular.** BeMusic has exactly one auth scheme (Sanctum) but applies it as `optionalAuth:sanctum` across the entire API group — "authenticate if possible, never reject" — pushing all real enforcement into per-action `Gate::authorize()` calls. This already caused a confirmed bug (an endpoint whose only auth check was a no-op `$this->middleware('auth')` called from inside the action). Having one scheme doesn't protect you if that one scheme is configured to not actually require authentication by default — route groups should default to requiring authentication, with "public" as the explicit opt-out, not the reverse.

## References

- `sns-docs/api/rest-api-overview.md` — the two-surface finding in full detail.
- `engineering/feature-mapping.md` — row 2 (API surface recommendation).
- `sns-docs/research/bemusic/02-framework-architecture.md`, `09-frontend-and-blade-architecture.md` — BeMusic's single-surface, OpenAPI-driven API architecture.
- `sns-docs/architecture/cross-system-analysis/02-framework-comparison.md`, `09-reusable-patterns.md` — the direct comparison this update summarizes.
