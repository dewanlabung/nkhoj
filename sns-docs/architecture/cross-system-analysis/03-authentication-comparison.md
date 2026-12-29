# Authentication & Authorization Comparison

## Password hashing

- **Sngine**: bcrypt (`password_hash`/`password_verify`) for current logins, but a **legacy MD5 fallback is still accepted** when changing email/username/password (`includes/class-user.php:3519,3702` — High severity, `engineering/security-audit.md`).
- **BeMusic**: a clean `Hash::isHashed()`-guarded mutator — **no legacy weak-hash fallback found** (`sns-docs/research/bemusic/05-authentication-and-authorization.md`).

**Verdict**: BeMusic is the correct pattern here. The independent platform must never carry a weak-hash fallback forward, even temporarily (already codified in `.claude/CLAUDE.md` rule 6 and the `authentication-security` skill).

## Two-factor / verification codes

- **Sngine**: 2FA/reset/activation codes are 6-digit numeric with **no rate limit on the verify endpoint** (Medium severity).
- **BeMusic**: Fortify-driven 2FA/email-verification; login/2FA/verification endpoints are explicitly rate-limited (5-6/min) — **but** mobile registration and the password-reset-link-*request* route have **no throttle**, a real (if narrower) gap of the same shape.

**Verdict**: both systems get *some* of this right and *some* wrong. The independent platform needs rate limiting on **every** code-verification and code-*request* endpoint without exception — request-side throttling (preventing enumeration/flooding of reset emails or SMS) is as important as verify-side throttling and neither reference system fully does both.

## Session / token security

- **Sngine**: mobile JWT cookie is set **non-HttpOnly** (`class-user.php:4904`, Medium severity); CSRF's real defense is an `X-Requested-With` header check in `is_ajax()`, not the session nonce, and depends on CORS being locked down (unverified in this codebase — no CORS headers found anywhere, so the dependency is currently unmet by default, flagged "needs deeper review").
- **BeMusic**: dual auth — session+CSRF (Sanctum "stateful") for the first-party SPA, named/revocable Sanctum tokens for others, gated by a custom `api.access` permission. One latent risk found: a `UserSession` table stores the **plaintext** Sanctum token rather than only the token's hash/ID (should store only an identifier, per Sanctum's own intended usage).

**Verdict**: neither system is a clean reference for token storage. The independent platform should: HttpOnly+Secure+SameSite=Lax (or Strict where UX allows) on all auth cookies, store only hashed/identified tokens server-side (never the raw bearer value), and real CSRF double-submit or synchronizer-token middleware rather than relying on a custom header check.

## Social login

- **Sngine**: matches social accounts by provider ID, not email (a correctly-implemented pattern, confirmed positive finding).
- **BeMusic** (Socialite): has a **stronger** version of the same idea — if the OAuth-returned email matches an existing *password-protected* account, it requires password confirmation before linking rather than silently merging, closing an account-takeover vector Sngine's simpler provider-ID match doesn't explicitly need to address (Sngine doesn't appear to auto-link to an existing password account by email at all, from the research so far — treat as UNRESOLVED pending a direct re-check if this matters for the new platform's design).

**Verdict**: adopt BeMusic's explicit re-authentication-before-linking step.

## Authorization model

- **Sngine**: authorization is scattered `if` guards per method (`check_privacy()`, `friendship_approved()` fallbacks) — sampled checks were sound, but there's no single declarative policy layer; the pattern lives inside the trait methods themselves.
- **BeMusic**: a **bespoke polymorphic permission system** (not spatie/laravel-permission) — permissions attach to users, roles, **and subscription-plan "Products"** with per-assignment restriction values, so plan-based feature gating and role-based admin checks run through the *same* code path. This is one of the most directly reusable findings from the whole BeMusic research pass. Weakness: no cross-request caching of resolved permissions (a 3-way SQL join on every permission check).
- **BeMusic also has a real, already-occurring bug** from the "optional auth" routing decision (see `02-framework-comparison.md`): at least one endpoint (`RepostController::toggle()`) has no effective authentication because of an in-action `middleware()` no-op.

**Verdict**: BeMusic's permission-attaches-to-{user, role, plan} unification is the standout idea to adopt — it directly solves the "how do feature flags interact with subscription tiers" problem the independent SNS will eventually face (monetization tier → feature access). It needs a cache layer and must sit behind Laravel Policies invoked from route-level middleware, not per-action opt-in checks.
