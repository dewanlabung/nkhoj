---
name: authentication-security
description: Use for any authentication, session, CSRF, authorization, or general security-sensitive work on the independent SNS platform — grounded in a verified security audit of Sngine v5.1, including its one High-severity finding (legacy MD5 password fallback) and several Medium findings.
---

# Authentication & security

## Purpose

Implement authentication, sessions, and authorization correctly from the start, using Sngine v5.1's verified security audit (`engineering/security-audit.md`) as a concrete list of mistakes to not reproduce, and its verified strengths as patterns worth keeping.

## When to activate

- Any login, registration, password, session, 2FA, or OAuth code.
- Any authorization/permission check.
- Any code handling file uploads, user-submitted content rendering, or third-party API calls with user data.
- Security review of any PR.

## Architectural principles (verified from Sngine's audit)

1. **Never ship a legacy weak-hash fallback.** Sngine's single most serious finding: `password_hash`/`password_verify` (bcrypt) is correct for current logins, but `User::settings()` has a legacy `md5($input) == stored_hash` fallback for changing email/username/password (`class-user.php:3519`, `:3702`, explicit source comment "MD5 check for versions < v2.5"). If this platform ever needs to import/migrate legacy accounts, hash them to bcrypt (or rehash-on-next-login with a dated flag) — never leave a permanent weak-hash acceptance path in the codebase.
2. **CSRF needs a real, explicit token check — not an incidental header.** Sngine's `$_SESSION['secret']` is mostly a cache-buster; the actual de-facto CSRF defense across ~184 AJAX endpoints is the `X-Requested-With` header check in `is_ajax()`, which only works if CORS is locked down (unverified in the audit, flagged "needs deeper review"). Laravel's built-in CSRF middleware is the correct default — don't invent a parallel ad-hoc token scheme, and don't rely on an incidental header check as the real defense.
3. **SameSite cookie policy is a tradeoff, not a default.** Sngine sets `SameSite=None` on auth cookies deliberately, to support Apple/OAuth callback flows — but this removes SameSite as a CSRF backstop. If this platform needs the same OAuth-callback accommodation, scope `SameSite=None` to only the cookies that need it, and keep the session cookie itself on `Lax` or `Strict` wherever possible.
4. **Rate-limit every code-verification endpoint.** Sngine's 2FA/password-reset/activation codes are 6-digit numeric (1,000,000 combinations) with no rate limit on the verify endpoint (Medium finding). Any numeric/short code verification route gets Laravel's rate limiter from day one — this is a cheap, mandatory control.
5. **Auth tokens delivered to a client need the right cookie flags.** Sngine's mobile JWT cookie is set non-HttpOnly (Medium finding, `class-user.php:4904`) — any token delivered via cookie (not just session cookies) needs `HttpOnly`, `Secure`, and an appropriate `SameSite` set explicitly, not left to defaults.

## Implementation guidelines

- Use Laravel Fortify/Breeze + Sanctum as the baseline; avoid hand-rolling session/token logic.
- Social login: match accounts by provider ID, not email (Sngine does this correctly — avoids account-takeover via an unverified OAuth-provided email matching an existing account).
- 2FA: `pragmarx/google2fa-laravel` (or equivalent), with rate-limited verify, matching Sngine's correct choice to generate the TOTP QR locally rather than via a third-party service (a privacy-positive pattern worth keeping).
- Password reset/change must invalidate other active sessions server-side (confirmed correct in Sngine — keep this behavior).

## Database considerations

- Store only hashed passwords, never the legacy fallback hash format alongside bcrypt in a way that makes the weak path reachable.
- Session/token tables need appropriate expiry and revocation columns from day one.

## Security requirements (this skill's core content)

- Authorization: use Laravel Policies/Gates for every mutating action, resolved through the container — never a scattered `if ($user->is_admin)` check copy-pasted per feature (Sngine's audit found this pattern, though its sampled ownership/IDOR checks were themselves sound — the risk is in the *pattern* scaling badly, not a specific bug found).
- File uploads: validate by content-sniffing for every media type, not extension allow-list alone (see `media-management` skill for detail — this is a Medium finding in the audit, `functions-storage.php` ~892-977).
- Any `shell_exec`/`exec`-adjacent code: always escape arguments (see `php-engineering` skill — a Medium finding in the audit, `functions-ffmpeg.php:141,149`).
- Any third-party API call carrying user content needs a persisted audit record of what was sent (flagged in the AI-features research as a current gap worth not repeating).

## Common failure patterns to avoid

- Keeping a legacy weak-hash path "just in case" during a migration, and forgetting to remove it (Sngine's actual, present-day state).
- Treating an incidental header check as sufficient CSRF defense instead of using the framework's real mechanism.
- No rate limit on a short numeric code's verify endpoint.
- Non-HttpOnly cookies for any bearer token.

## Debugging procedures

- Suspected auth bypass → check the full chain: route middleware, Policy, and whether any legacy/fallback code path exists that a well-formed-but-wrong request could hit.
- Suspected CSRF gap → confirm the actual mechanism in place (framework CSRF token vs. header-only) and whether CORS is correctly scoped, not assumed.

## Testing requirements

- Every auth flow gets a negative test (wrong password, expired token, wrong 2FA code, rate-limit triggered).
- Every Policy gets a test proving a non-authorized user/role is rejected, not just that an authorized one succeeds.
- A dedicated security review (not just functional tests) before any auth-adjacent PR merges, per the mission's "before implementing each module, evaluate its threat model" rule.

## Documentation requirements

- Any deliberate security tradeoff (e.g., a scoped `SameSite=None` cookie for OAuth) gets documented in `sns-docs/security/` with the reasoning, so it reads as a decision, not an oversight.

## Cross-system update (BeMusic, 2026-12-29)

A second reference system (Laravel BeMusic) was audited (`sns-docs/research/bemusic/05-authentication-and-authorization.md`, `13-security-analysis.md`; comparison in `sns-docs/architecture/cross-system-analysis/03-authentication-comparison.md` and `07-security-comparison.md`). It has **no** legacy weak-hash fallback (a clean `Hash::isHashed()`-guarded mutator) — but adds new, independently-verified findings worth closing here that Sngine's audit didn't surface:

6. **Rate-limit the request side of a flow, not just the verify side.** BeMusic rate-limits login/2FA/verify (5-6/min) correctly but has **no throttle on password-reset-*request*** or mobile registration — an attacker can flood reset emails/SMS even though guessing the code itself is rate-limited. Both the request and verify steps of every code-based flow need a limiter.
7. **Never store a raw bearer token server-side.** BeMusic's `UserSession` table stores the plaintext Sanctum token instead of a hash/identifier — store only a hashed or opaque reference to any credential the server must later look up.
8. **Route-level "optional auth" pushes all enforcement into per-action checks — and that already failed once.** BeMusic's entire API route group uses `optionalAuth:sanctum` ("authenticate if possible, never reject"), relying on `Gate::authorize()` calls inside each action for real enforcement. This produced a live, confirmed bug: one controller tried to gate itself via `$this->middleware('auth')` *inside the action body* — a documented Laravel no-op — leaving that endpoint with no effective authentication at all. **Default every route group to deny-by-default; treat "optional auth" as an explicit, reviewed exception, never the baseline, and never attempt to register middleware from inside a controller action.**
9. **A signature/secret check must fail closed, not open.** BeMusic's Stripe webhook handler silently trusts an unsigned payload if the webhook secret isn't configured. Any signature verification whose own configuration is missing must reject the request, never bypass the check.
10. **A stronger social-login re-authentication step than Sngine's.** BeMusic requires password confirmation before linking an OAuth-returned email to an existing *password-protected* account, rather than silently merging on email match alone — adopt this in addition to Sngine's correct provider-ID matching.
11. **Unify role-based and plan-based access through one permission model, deliberately.** BeMusic's permissions attach to users, roles, *and* subscription-plan "Products" through the same code path — directly solves the later "does this feature require a paid tier" problem. Add a cache layer (BeMusic's version does a 3-way SQL join per check with no caching) and invoke it from Policies/route middleware, never from ad-hoc per-action calls (reinforces principle 11 above about Policies/Gates).

## References

- `engineering/security-audit.md` — the full OWASP-style findings table with severities and file:line citations.
- `sns-docs/security/authentication.md`, `session-management.md`, `authorization-permissions.md` — detailed traces.
- `sns-docs/research/bemusic/05-authentication-and-authorization.md`, `13-security-analysis.md` — BeMusic's independently audited auth/security findings.
- `sns-docs/architecture/cross-system-analysis/03-authentication-comparison.md`, `07-security-comparison.md` — the direct Sngine-vs-BeMusic comparison this update summarizes.
