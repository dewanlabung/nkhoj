# Sngine v5.1 — Authentication

Scope: `sngine/modules/sign.php`, `sngine/modules/activation.php`, `sngine/modules/started.php`, `sngine/modules/connect.php`, `sngine/includes/class-user.php`, `sngine/includes/functions.php`, `sngine/install.php`. All line numbers verified against the current source tree, not copied — logic is paraphrased.

## 1. Entry points

| Flow | File | Notes |
|---|---|---|
| Login/register page render | `modules/sign.php:20-125` | `do=in`/`do=up` render forms; `do=out` signs out; `do=reset` renders forgot-password page |
| Sign-in (AJAX) | `includes/ajax/core/signin.php` → `User::sign_in()` | |
| Sign-up (AJAX) | `includes/ajax/core/signup.php` → `User::sign_up()` (not read in full; `sign_up` itself at `class-user.php:4359`) | |
| Admin-created users | `User::create_user()` `class-user.php:4564` | used by admin panel, not public registration |
| Social login | `modules/connect.php:16-202` via HybridAuth, plus a custom `sngine` OAuth-like provider (lines 158-201) | `User::social_signin()` `class-user.php:5415`, `User::social_signup()` `class-user.php:5508` |
| Email activation | `modules/activation.php` → `User::activation_email()` `class-user.php:5952` | |
| Getting-started onboarding | `modules/started.php` | gated on `user_activated`/`user_approved`, not itself an auth mechanism |

## 2. Password hashing — verified scheme

- **Current scheme:** `password_hash($password, PASSWORD_DEFAULT)` via the wrapper `_password_hash()` (`includes/functions.php:2291-2294`). `PASSWORD_DEFAULT` is bcrypt on the PHP versions Sngine targets. Verification uses PHP's `password_verify()` everywhere a login/credential check happens (`sign_in()` `class-user.php:4742`, `verify_password()` `class-user.php:6153`).
- **Legacy weak-hash fallback (confirmed, real finding):** In `User::settings()`, both the `account` branch (`class-user.php:3519`) and the `password`-change branch (`class-user.php:3702`) accept a stored password as valid if **`md5($input) == stored_hash`**, in addition to `password_verify()`. The source comment at both sites reads "validate current password (MD5 check for versions < v2.5)". This means any account whose `user_password` column still holds a raw, unsalted MD5 digest (carried over from a pre-v2.5 Sngine install that was upgraded in place and never had its hash rotated) is accepted as authenticated with a cryptographically weak, fast, unsalted hash — trivially crackable offline (rainbow tables / GPU brute force) if the database is ever exposed.
  - **Inconsistency worth flagging:** `User::sign_in()` (`class-user.php:4709-4757`) does **not** have this MD5 fallback — it calls `password_verify()` only. `password_verify()` returns `false` (not an error) on a non-bcrypt-shaped hash, so a legacy MD5-hashed account would fail to log in via the normal sign-in form, yet the same stale MD5 hash would still be accepted by the "verify current password" checks inside account-settings edits. This divergence was not fully traced to its root cause (no DB-migration/upgrade script that rehashes legacy passwords was located in the scope reviewed) — **flagged as "needs deeper review"**: confirm whether any upgrade routine rehashes `user_password` on login or on upgrade, and whether any legacy MD5 rows can still exist in a live v5.1 database.
- No peppering, no per-user salt column beyond what `password_hash` embeds in its own hash string (bcrypt salt is self-contained — this is normal/acceptable).
- Password policy: minimum 6 / maximum 64 characters (`check_password()` `class-user.php:6166-6196`); optional complexity toggle (`$system['password_complexity_enabled']`) requiring upper/lower/digit/special char. Six characters is a low floor by modern standards if complexity is left disabled.

## 3. Registration (`sign_up`, `class-user.php:4359-4556`)

Order of checks: registration-enabled flag → invitation code (if enabled) → per-IP account cap (`_check_ip()`, `class-user.php:5080-5089`, keyed off `$system['max_accounts']`) → name/username/email/phone format and uniqueness (`valid_username`, `reserved_username`, `check_username`, `valid_email`, `check_email`, `check_phone`) → password policy (`check_password`) → gender/age-restriction validation → custom fields → CAPTCHA (reCAPTCHA / Cloudflare Turnstile / hCaptcha, whichever `$system['captcha_provider']` selects, only when `from_web`) → user-group selection → privacy-policy checkbox (web only) → insert row with `_password_hash()` → spam/auto-connect hooks → activation email or SMS dispatch → cookie or JWT issuance.

Notable: **CAPTCHA is only enforced when `$args['from_web']` is true** (`class-user.php:4453,4461,4467`). Native-app/API registrations (`from_web = false`) bypass CAPTCHA entirely, relying solely on `_check_ip()`'s per-IP account cap for anti-automation — a mobile-API-specific bot/abuse risk.

## 4. Login (`sign_in`, `class-user.php:4709-4837`)

1. Resolve identifier as email or username (`check_email`/`check_username` with `$return_info = true`), throwing a (deliberately generic in message but distinguishing email-vs-username) `ValidationException` if not found.
2. **Brute-force lockout** (`$system['brute_force_detection_enabled']`): if the failing IP matches `user_failed_login_ip`, the failed count has reached `$system['brute_force_bad_login_limit']`, and the lockout window (`brute_force_lockout_time` minutes) hasn't elapsed, login is blocked outright (`class-user.php:4735-4740`) before the password is even checked.
3. `password_verify()` against `user_password`; on failure, failed-count bookkeeping increments or resets per the lockout window (`class-user.php:4742-4757`). On success, failed count is reset (`class-user.php:4891,4928`).
4. **Two-factor authentication**, if `user_two_factor_enabled` and the system-wide method matches the user's stored method (`email`, `sms`, or `google`): a one-time key is generated/emailed/texted (email/sms types) or the user is prompted for their Google Authenticator TOTP code (google type), and `sign_in()` returns/modals a 2FA challenge instead of completing login (`class-user.php:4758-4822`). Mismatched/disabled system config auto-disables 2FA for that user via `goto set_authentication` (`class-user.php:4762-4776`).
5. On full success, cookies (web) or a JWT (API) are issued — see `session-management.md`.

### Two-factor authentication (`two_factor_authentication()`, `class-user.php:5774-5811`)

- Google Authenticator (TOTP) path uses `Sonata\GoogleAuthenticator\GoogleAuthenticator::checkCode()` against the stored `user_two_factor_gsecret` — a real, standards-based TOTP check.
- Email/SMS path compares the submitted code against `user_two_factor_key`, a 6-character **numeric-only** code generated by `get_hash_key(6, true)` (`includes/functions.php:2304-2313`, `only_numbers=true` → digits 0-9 only → 1,000,000 possible values).
- **No attempt-rate-limiting / lockout was found** on the 2FA-verification AJAX endpoint (`includes/ajax/core/two_factor_authentication.php`) — it is a plain try/catch around `User::two_factor_authentication()`, with no counters analogous to the login brute-force detector. A 1,000,000-value numeric space with no server-side throttling is brute-forceable in an online attack if the attacker can sustain enough request volume; this is a verified gap (confirmed by reading the full endpoint and the full `two_factor_authentication()` method — no counters, no `WHERE attempts < N` style guard anywhere in that path).

## 5. Forgot / reset password (`class-user.php:5842-5938`)

- `forget_password()`: validates email exists, runs the configured CAPTCHA provider (web only), generates a 6-digit **numeric** reset key via `get_hash_key(6, true)`, stores it in `user_reset_key` with `user_reseted='1'`, emails it.
- `forget_password_confirm()` (`class-user.php:5893-5904`) and the AJAX wrapper `includes/ajax/core/forget_password_confirm.php`: compares the submitted `(email, reset_key)` pair against the DB with a simple `COUNT(*)` query — **no attempt counter, no lockout, no CAPTCHA re-check on this step**. Same 1,000,000-value numeric space problem as the 2FA key, verified by reading the full method and its sole AJAX caller.
- `forget_password_reset()`: re-checks the reset key, enforces password policy, rehashes with `_password_hash()`, and **invalidates all existing sessions** for that account (`DELETE FROM users_sessions WHERE user_id = ...`, `class-user.php:5936`) plus associated push-notification device rows — correct session-invalidation hygiene on password reset.

## 6. Account activation

- Email: `activation_email($code)` (`class-user.php:5952-5972`) compares the submitted code to `user_email_verification_code` with `!=` (not a constant-time comparison, but this is a non-secret-length-sensitive equality check in PHP where timing differences are negligible in practice for a 6-char value served over a network — low real-world risk, noted for completeness). Like the reset key, this is a `get_hash_key(6, true)` 6-digit numeric code with **no visible rate limiting** on `activation_email_resend()`/the activation endpoint beyond what the mail provider itself throttles.
- SMS: parallel `activation_phone()` path, same code format/strength characteristics.

## 7. Social login (`modules/connect.php`, `social_signin`/`social_signup`)

- Standard providers (Apple, Google, Facebook, Twitter/X, Discord, LinkedIn (OpenID), VKontakte, WordPress) go through `hybridauth/hybridauth` (`modules/connect.php:95-157`), each gated by its own `$system['<provider>_login_enabled']` flag (`modules/connect.php:28-85`).
- A bespoke `sngine` provider (lines 158-201) implements a custom OAuth-like handshake by calling `https://$app_url/api/authorize` and `.../api/get_user_info` directly via cURL with `app_id`/`app_secret`/`auth_key` — this is Sngine-to-Sngine federation (one Sngine instance as an identity provider for another), not a standard protocol. `curl_set_ca_bundle()` is used, indicating TLS verification is intentionally configured (not disabled) for these calls — a positive finding, not independently re-verified against the function's implementation in this pass.
- **Account linking is done by provider-specific ID column** (`apple_id`, `google_id`, etc.), **not by matching email addresses** (`social_signin()` `class-user.php:5466`). This is the correct, safer pattern — it avoids the classic "attacker registers with victim's email on an OAuth provider that doesn't verify email, then auto-merges into the victim's existing account" takeover vector. Verified by reading the full `social_signin()` method.
- If no existing account matches the social ID, and the visitor isn't logged in, they're routed to a web-only `signup_social.tpl` flow (`social_signup()`, `class-user.php:5508+`), which re-runs the same validation as normal registration (CAPTCHA presence in that path was not independently re-verified in this pass — **needs deeper review**).
- `connect.php`'s `revoke` action unlinks a social provider by `$user->_data['user_id']` from the authenticated session (`modules/connect.php:204-263`) — correctly scoped to the caller, not an arbitrary user ID from the request.

## 8. JWT (mobile/API authentication)

- Library: `firebase/php-jwt`. Algorithm: **HS256** (symmetric), keyed by `$system['system_jwt_key']`.
- Issued by `_set_authentication_JWT()` (`class-user.php:4915-4936`) for non-web (`from_web=false`) sign-in/sign-up/2FA completions. Payload is minimal: `{uid, token}` where `token` is a freshly generated 16-byte random hex session token (`get_hash_token()`, `includes/functions.php:2321-2324`) that is also inserted as a new row in `users_sessions`.
- Consumed in `User::__construct()` (`class-user.php:176-184`): the JWT is read from the `x-auth-token` header (or passed in directly), decoded, and its `uid`/`token` claims are then **joined against `users_sessions` in the DB** (`class-user.php:187`) — the JWT signature alone is not sufficient to authenticate; the embedded session token must also exist as a live row. This materially limits the blast radius of a forged/leaked JWT secret: forging a signature doesn't let an attacker pick an arbitrary session, only requires both a correct `uid` **and** a `token` value that happens to match a real, still-valid session row for that user.
- **Key provisioning (needs deeper review as a production-default risk):** the authoritative generation path is `install.php` (`generate_jwt_key()`, `includes/functions.php:1409-1412` → `bin2hex(random_bytes(16))`, 128 bits of entropy), invoked at `install.php:8535` and written via `update_system_options()`. This is correct when the web installer completes normally. However, the bundled SQL schema/seed dump embedded in `install.php` also contains a **hardcoded placeholder value** for the `system_jwt_key` system option (`install.php:4584`: `'6357b829564db829f1b77688e6473b2a'`). If a deployment is provisioned by importing that SQL dump directly (restoring a DB snapshot, cloning a dev/demo environment, certain automated deployment pipelines) without the installer's step 4 (`update_system_options`) actually running and completing, every such deployment would share the same **publicly-known-from-source** JWT signing key. Given the DB-session-join requirement described above, this alone is not a full authentication bypass, but it does let an attacker who also obtains/guesses a valid `(uid, session_token)` pair forge an equally-signed JWT for it, and it undermines the signature's purpose as an integrity guarantee on any system that shares the default key. **Not confirmed to be exploitable in a properly-installed instance; flagged for the engineering team to confirm no deployment path skips the key regeneration step.**
- No separate "refresh token" concept was found: the long-lived `token` claim doubles as the bearer credential, matching the web cookie model's session token.

## 9. License-signature key (`includes/public.pem`)

- Used exclusively for **license verification**, not user authentication. `includes/functions.php:276-296` (`licence_public_key()`) loads this PEM as an RSA public key via `openssl_pkey_get_public()`, consumed by `licence_validate_integrity()` (`includes/functions.php:299+`) to verify a signed license payload (product/domain/license type/entitlements/expiry claims, per `includes/functions.php:265-272`) that `bootstrap.php`'s `licence_load_payload` references. This key cannot be used to forge user sessions or JWTs; it is a separate, asymmetric, read-only trust anchor for the vendor's own licensing system. Confirmed by usage search; the key's bytes were not inspected or used.

## 10. Recommendations for an independent Laravel implementation

1. Use Laravel's `Hash` facade (bcrypt/argon2id) from day one; there is no legacy-hash problem to replicate — do not port the MD5 fallback.
2. Replace numeric 6-digit OTPs for 2FA-email/SMS, password reset, and activation with either (a) longer random tokens delivered as links, or (b) short numeric codes **plus** mandatory server-side throttling (e.g., Laravel's rate limiter / `ThrottlesLogins`-style counters) on every verification endpoint — including a per-identifier lockout, not just per-IP.
3. Keep CAPTCHA enforcement symmetric across web and API/mobile registration, or substitute an equivalent bot-defense (e.g., device attestation, stricter per-IP/per-device throttling) for the API path.
4. Keep the "JWT + server-side session row" dual-check pattern — it is a sound defense-in-depth idea — but ensure the signing key is always generated fresh per-deployment and never shipped with a hardcoded fallback value anywhere reachable by a non-interactive install path.
5. Regenerate the session identifier (Laravel does this automatically via `Auth::login()` + session regeneration) on every privilege-changing event: login, password change, 2FA enable/disable, "login as" impersonation.
