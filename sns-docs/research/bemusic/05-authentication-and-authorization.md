# BeMusic — Authentication & Authorization

Research scope: `bemusic/common/foundation/src/Auth/*`, `Permissions/*`, `Roles/*`, plus `bemusic/app` glue code. All paths below are relative to `C:\Users\dewan\OneDrive\Desktop\sngine\bemusic\` unless stated otherwise. BeMusic is licensed commercial software (CodeCanyon) — findings describe its patterns in prose; no large verbatim code blocks are reproduced.

Labels used throughout: **VERIFIED** (read directly from source), **ASSUMPTION** (inferred, not directly confirmed), **RECOMMENDATION** (guidance for the independent SNS), **UNRESOLVED** (needs further investigation).

---

## 1. Stack confirmation

**VERIFIED** — `composer.json` requires `laravel/framework: ^12.0`, `php: >=8.2`, `laravel/fortify: ^1.25`, `laravel/sanctum: ^4.0`, `laravel/socialite: ^5.18`, `laravel/horizon: ^5.3`, `moneyphp/money: ^4.6`.

**VERIFIED** — Almost the entire platform-level domain layer (auth, billing, permissions, roles, files, settings, workspaces, etc.) lives in a git submodule, `common/foundation` (namespace `Common\*`), not in `app/`. `app/` holds only the music-specific domain (tracks, albums, artists, playlists) plus thin subclasses of `Common` controllers/policies. `common/foundation/src/CommonServiceProvider.php` is a single, large service provider that wires almost everything: route loading, migrations, gates/policies, middleware, validation rules, artisan commands + schedule, event listeners, custom mail drivers, and the Eloquent morph map.

- **REUSABLE ENGINEERING CONCEPT**: separating a reusable "platform" package (auth, billing, permissions, files, settings) from the product-specific app is a clean boundary — the same `common/foundation` package is shared across BeMusic and other CodeCanyon apps by the same vendor. For an independent SNS this argues for a `packages/platform` (or similar) module boundary even inside a single repo, so social-specific code (feed, graph, posts) stays decoupled from auth/billing/permissions.
- **POTENTIAL LIMITATION**: one ~700-line `CommonServiceProvider` aggregating policy registration, middleware stacks, command registration, and event wiring is hard to unit-test in isolation and creates a single point of merge conflicts.
- **RECOMMENDATION**: keep the "one package, one boundary" idea, but split service-provider responsibilities per-domain (`AuthServiceProvider`, `BillingServiceProvider`, `PermissionServiceProvider`, ...) deferred through Laravel's standard provider list, rather than one monolithic provider.

---

## 2. Authentication architecture (Fortify)

### 2.1 Wiring

**VERIFIED** — `Auth/Fortify/AppFortifyServiceProvider.php` is the composition root for Laravel Fortify:
- Binds custom response classes for login (`LoginResponse`), two-factor login (`TwoFactorLoginResponse`), logout (`LogoutResponse`), and registration (`RegisterResponse`) against Fortify's contracts — i.e., Fortify handles the auth *logic*, the app overrides only the HTTP *response shape* (JSON bootstrap payload instead of redirects), appropriate for an SPA/API-first app.
- `Fortify::createUsersUsing(FortifyRegisterUser::class)`, `resetUserPasswordsUsing(ResetUserPassword::class)`, `updateUserPasswordsUsing(UpdateUserPassword::class)` — standard Fortify action hooks.
- `Fortify::authenticateUsing(fn (Request $r) => (new ValidateLoginCredentials())->execute($r))` — login credential validation is a plain invokable class, not a Fortify action class with DI, making it easy to reuse from `MobileAuthController` directly (see §2.4).

**VERIFIED** — `common/foundation/config/fortify.php` enables exactly: `registration`, `resetPasswords`, `emailVerification`, `updatePasswords`, `twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])`. `'views' => false` confirms this is API/SPA-only (no Blade-rendered Fortify views).

### 2.2 Rate limiting on auth endpoints

**VERIFIED** — in `AppFortifyServiceProvider::boot()`:
```php
RateLimiter::for('login', fn ($r) => Limit::perMinute(5)->by($r->email . $r->ip()));
RateLimiter::for('two-factor', fn ($r) => Limit::perMinute(5)->by($r->session()->get('login.id')));
```
Both are registered under `fortify.limiters.login` / `fortify.limiters.two-factor` in config, so Fortify's own routes apply them automatically; `routes/api.php`'s mobile login route (`auth/login`) explicitly re-pulls the same `fortify.limiters.login` value to throttle the mobile JSON login endpoint too (`$limiter ? 'throttle:'.$limiter : null`).

**VERIFIED** — email-verification resend/OTP-validate endpoints (`routes/web.php`) are throttled independently at `throttle:6,1` (6/min); the mobile equivalent (`routes/api.php`, `auth/email/verification-notification`) uses `config('fortify.limiters.verification', '6,1')` — same default, overridable.

**VERIFIED (gap)** — `routes/api.php`: `auth/register` (mobile) and `auth/password/email` (password-reset-link request, via Fortify's own `PasswordResetLinkController`) are registered with **no throttle middleware** at all in the mobile route group; only `guest:` middleware is applied to the password-reset request. This is a real difference from the login/2FA/verification endpoints, which are all explicitly throttled.
- **POTENTIAL LIMITATION**: an unthrottled password-reset-request or registration endpoint is an enumeration/abuse vector (mail-bombing a victim's inbox with reset emails, or registration spam).
- **RECOMMENDATION**: for the SNS, rate-limit *every* unauthenticated auth-adjacent endpoint (login, register, password-reset request, password-reset confirm, email-verification resend, OTP validate, 2FA challenge) by IP **and** by the submitted identifier (email/username), not just by one dimension — this directly addresses the "unrated-limited 6-digit codes" weakness already flagged in `engineering/security-audit.md` for the Sngine reference platform. Don't assume a dependency's defaults (Fortify ships none of these by default) are applied everywhere; audit every route group explicitly, as BeMusic itself missed two.

### 2.3 Credential validation & password hashing

**VERIFIED** — `Auth/Fortify/ValidateLoginCredentials.php`: looks up the user by email, checks an email-domain blacklist (`FortifyRegisterUser::emailIsValid()`) *before* checking the password (and increments the login rate limiter + throws a generic validation message either way — same message shape whether the email is blacklisted or the password is wrong, avoiding user enumeration via different error text), then does a plain `Hash::check($request->password, $user->password)`. No legacy/weak-hash fallback path was found anywhere in this class or in `BaseUser`.

**VERIFIED** — `Auth/Models/BaseUser.php` defines a `password` Eloquent attribute mutator: `Hash::isHashed($value) ? $value : Hash::make($value)`. This means: (a) passwords are always stored through Laravel's configured hasher (bcrypt/argon2 per `config/hashing.php`, not shown but standard Laravel default), (b) the mutator is idempotent — re-saving an already-hashed value (e.g. from a factory or admin import) does not double-hash it. No MD5/SHA1/legacy fallback exists in this code path.
- **RECOMMENDATION**: directly reuse this pattern (hash-aware mutator attribute) in the SNS `User` model. This is the correct contrast to the Sngine reference platform's legacy MD5 fallback already flagged as a must-not-repeat item in `engineering/security-audit.md` and the project `CLAUDE.md`.

### 2.4 Login flow (web + mobile) and session/token issuance

**VERIFIED** — Two separate login entry points share the *same* credential-validation class (`ValidateLoginCredentials`), but diverge in session vs token issuance:
- **Web/SPA login** goes through Fortify's own `AuthenticatedSessionController` (not overridden) using `Fortify::authenticateUsing()`; on success Fortify issues a standard Laravel session (cookie), and the custom `LoginResponse` returns the SPA's bootstrap JSON payload instead of a redirect.
- **Mobile login** (`Auth/Controllers/MobileAuthController::login()`) re-runs `ValidateLoginCredentials` manually, then (optionally) calls `Auth::logoutOtherDevices()` when the `single_device_login` setting is enabled, then `Auth::login($user)` (still session-based!) and finally issues a Sanctum personal-access token via `MobileBootstrapData::refreshToken($tokenName)`. So "mobile" auth is session login *plus* a bearer token — not purely stateless.
- **ASSUMPTION**: the reason mobile still creates a web session is that `Common\Auth\Models\UserSession::createNewOrTouchExisting()` keys off `session()->getId()` in addition to the Sanctum token, i.e. the "active sessions" / "log out other devices" feature (see §2.6) is built around Laravel sessions, so even API clients get one.

### 2.5 Sanctum (API tokens) vs session auth — how they coexist

**VERIFIED** — Both guards are active simultaneously:
- `Common\Core\Middleware\EnsureFrontendRequestsAreStateful` (project's own wrapper around Sanctum's stateful-request middleware) is pushed onto the `api` middleware group (`CommonServiceProvider::registerMiddleware()`), which makes **first-party SPA requests** (same-domain, with the XSRF cookie) authenticate via the session cookie, matching Sanctum's standard "SPA authentication" mode.
- Sanctum's own `EnsureFrontendRequestsAreStateful` is additionally pushed onto the `web` group *only if* `config('sanctum.middleware.authenticate_session')` is set — this is the usual pattern recommended by Sanctum docs to keep sessions alive across SPA navigation.
- Requests that are **not** "from frontend" (`requestIsFromFrontend()` helper — presumably checks `Referer`/custom header against `APP_URL`) must carry a bearer token and pass `Auth/Middleware/VerifyApiAccessMiddleware`, which additionally requires the authenticated user (or the guest role) to hold the `api.access` permission — i.e., API access itself is a permission-gated feature, not just "any authenticated user can call the API."
- `Auth/Controllers/AccessTokenController` lets a logged-in (session) user mint/revoke **named** Sanctum tokens (`createToken($tokenName)` / `tokens()->where('id', $id)->delete()`) from their account-settings UI — this is the standard "personal access tokens" pattern, letting a session user generate tokens for third-party/mobile use without re-entering credentials over the API.
- **REUSABLE ENGINEERING CONCEPT**: gating raw API access behind a `permission`, not just "authenticated", lets the SNS disable third-party API access for free-tier users or ban abusive API clients independently of their login ability. Combined with per-user **named** tokens (not a single opaque token), revocation is targeted (revoke the "iOS app" token without logging the user out of the web app).
- **RECOMMENDATION**: adopt the same dual-guard model for the SNS — session+CSRF for the first-party web/SPA client, Sanctum personal-access tokens (scoped, named, individually revocable) for mobile/third-party, with an explicit `api.access` permission gate as a kill switch independent of authentication.

### 2.6 Session security / device management

**VERIFIED** — `Auth/Models/UserSession.php`: on every login/touch, records IP, user agent (truncated to 500 chars), browser/platform/device (via `jenssegers/agent`), GeoIP country/city, the Laravel session ID, and the Sanctum token string — essentially a "where you're logged in" device list keyed by `(session_id, token, user_id)`, de-duplicated via `latest()->first()` lookup before insert (touches `updated_at` instead of inserting a duplicate row for the same session/token). `Auth/Controllers/UserSessionsController` and `Auth/Resources/UserSessionResource` expose this for an account-security UI; `settings('single_device_login')` lets an admin force one active device per user (enforced via `Auth::logoutOtherDevices()` on next login, not immediately on other devices).
- **POTENTIAL LIMITATION**: the token column stores the **plaintext token string** (`$user->currentAccessToken()?->token`), while Sanctum itself stores only a SHA-256 hash of the token in `personal_access_tokens`. If `UserSession.token` were ever exposed in an API response or dumped from a backup, it would leak a valid bearer credential, unlike Sanctum's own table.
- **RECOMMENDATION**: if replicating a "where you're logged in" feature, store only the Sanctum token **ID** (not the plaintext token) in the session-tracking table and join to `personal_access_tokens` for revocation, never persist the raw token string in a second table.

### 2.7 Two-factor authentication

**VERIFIED** — Uses Fortify's built-in `TwoFactorAuthenticatable` trait (TOTP + recovery codes, `laravel/fortify`'s standard implementation) with `confirm: true, confirmPassword: true` (user must re-enter password and confirm a code before 2FA is actually turned on — prevents locking yourself out by half-enabling it). `Auth/Controllers/TwoFactorAuthenticationController` and `TwoFactorQrCodeController` are thin subclasses of Fortify's own controllers; the only override is wrapping `store()` (enabling 2FA) with `BlocksFunctionalityOnDemoSite` — a demo-site guard trait, not a security change. `bacon/bacon-qr-code` is used (transitively, via Fortify) to render the QR code. 2FA challenge responses go through the custom `TwoFactorLoginResponse` (JSON bootstrap payload, same pattern as `LoginResponse`).
- **VERIFIED**: the `two-factor` rate limiter (5/min, keyed by `session('login.id')`) is the standard Fortify mechanism to stop 2FA code brute-forcing — confirmed registered (see §2.2), not left at Fortify's internal default.

### 2.8 Email verification — custom OTP, not Fortify's signed-URL

**VERIFIED** — BeMusic does **not** use Fortify/Laravel's default "click a signed verification link" flow for its primary email-verification UX; it layers a custom 6-digit numeric OTP on top:
- `Auth/Models/OtpCode.php`: `type = 'email_verification'`, `code = random_int(100000, 999999)`, `expires_at = now()->addMinutes(30)`. `createForEmailVerification()` **deletes any prior unused code for that user+type** before creating a new one (so only one valid code exists at a time — correct, prevents an attacker from racing an older still-valid code after the user requests a new one).
- `BaseUser::sendEmailVerificationNotification()` **overrides** the Laravel/Fortify default no-op-if-disabled check: if `settings('require_email_confirmation')` is false, it does nothing (a global admin toggle to turn email verification off entirely) — otherwise creates the OTP and sends `VerifyEmailWithOtp` notification. The comment in source explicitly notes this override exists because "there's no easy way to disable laravel's default SendEmailVerificationNotification listener."
- `BaseUser::emailVerificationOtpIsValid($code)` checks exact code match **and** expiry; `EmailVerificationController::validateOtp()` additionally runs `Gate::authorize('update', $user)` before accepting the code (i.e., must be authenticated as that same user — the OTP alone is not a magic login credential, it only marks an already-identified account verified).
- **POTENTIAL LIMITATION**: `OtpCode::code` comparison in `emailVerificationOtpIsValid()` (`$otp->code !== $code`) is a plain `!==` string compare, not a constant-time comparison (`hash_equals`). For a 6-digit code behind a 6/min rate limit this is a low-severity timing-attack surface (search space is small and rate-limited anyway), but it is still not best practice.
- **RECOMMENDATION**: for the SNS, keep the "single active OTP, delete-then-recreate" pattern (good anti-replay property) and the explicit admin toggle for whether verification is required at all, but (a) use `hash_equals()` for code comparison as defense-in-depth, (b) consider also supporting the signed-link style verification for email clients that can't easily surface a 6-digit code (e.g. transactional emails opened on a different device than the one completing signup).

### 2.9 Social login (Socialite)

**VERIFIED** — `env.example` configures `GOOGLE_ID/SECRET`, `TWITTER_ID/SECRET`, `FACEBOOK_ID/SECRET` (and a separate, unrelated `SPOTIFY_ID/SECRET` pair used only for the music-catalog/genre-import feature, **not** as a login provider — confirmed because `Oauth::$validProviders = ['google', 'facebook', 'twitter', 'envato']` in `Auth/Models/Oauth.php` does not include `spotify`).
- `Auth/Models/Oauth.php` is the actual social-login orchestrator (not a Fortify feature at all — Socialite/Oauth is independent of Fortify). Flow (`Auth/Controllers/SocialAuthController`):
  1. `login($provider)` / `connect($provider)` → gated by `settings("social.$provider.enable")` → `Socialite::driver($provider)->redirect()`.
  2. `loginCallback($provider)` → `Oauth::socializeWith()` fetches the provider profile (supports both OAuth2 web-redirect flow and a mobile/native flow where the app already has a `tokenFromApi`/`secretFromApi` pair, via `userFromToken()`/`userFromTokenAndSecret()`).
  3. Resolution order: (a) if already logged in → attach this social profile to the current user (`attachProfileToExistingUser`, fires `SocialConnected` event); (b) if a `SocialProfile` already links this provider-id to a user → log that user in (fires `SocialLogin` event); (c) `envato` provider has a hard business-rule check (no valid purchases → reject, specific to this commercial product, not reusable); (d) if `social.requireAccount` setting is on and no match → reject with "sign up or try another method" (social login can be configured as login-only, not sign-up); (e) if an account with that email already has a password set → do **not** silently merge accounts; instead stash the social profile in the session and ask the user to confirm by entering their existing password (`connectWithPassword()` / `getPopupResponse('REQUEST_PASSWORD')`) — this prevents account-takeover-by-email-collision (an attacker who controls a Google account with the victim's email cannot silently take over the victim's existing password-based account); (f) otherwise, create a brand-new user from the OAuth profile.
  - The whole exchange with the browser popup window uses a dedicated Blade view (`common::oauth/popup`) that `postMessage`s a `{status, data}` payload back to the opening window — a standard "OAuth popup" pattern for SPAs, decoupling the callback's server response from a full-page navigation.
- **REUSABLE ENGINEERING CONCEPT**: the "existing password? require password confirmation before linking" rule is the single most important anti-account-takeover control in this whole social-login flow and should be carried into the SNS verbatim as a design decision, not re-derived from scratch.
- **UNRESOLVED**: whether `getUsersIdentifierOnService()` (`$profile->id ?? $profile->email`) can collide across *different* providers (e.g. a Twitter numeric ID matching a Google profile ID string) was not fully traced — `SocialProfile` presumably scopes by `(service_name, user_service_id)` together, which would avoid this, but the uniqueness constraint should be confirmed in the `social_profiles` migration before reuse.

### 2.10 Bans

**VERIFIED** — `Auth/Traits/Bannable.php` + `Auth/Models/Ban.php`: polymorphic (`morphMany`) so any model (not just users) could theoretically be bannable. `createBan()` sets `banned_at = now()` on the owning model *and* creates a `Ban` row with either `expired_at = null` (permanent) or a caller-supplied `ban_until`; `isBanned()` checks both the denormalized `banned_at` flag and the ban row's expiry. `Auth\Middleware\ForbidBannedUser` (pushed onto both `api` and `web` groups globally) presumably calls this on every request (not read directly, but wired in `CommonServiceProvider::registerMiddleware()`). `Auth/Commands/DeleteExpiredBansCommand` runs daily (`CommonServiceProvider`, scheduled `dailyAt('02:50')`) to prune expired ban rows — but note it prunes the `Ban` row, not the `banned_at` denormalized column, so `isBanned()`'s fallback logic (`!$bannedUntil || $bannedUntil->isFuture()`) must be re-checked: after the `Ban` row is deleted, `$this->bans->first()` would be null, and the code calls `->expired_at` on it — **this is a null-pointer risk** if a cron run deletes the ban row while `banned_at` is still set on the user (the two are not updated transactionally together). This specific interaction was not traced further (not clear if `DeleteExpiredBansCommand` also clears `banned_at`).
- **UNRESOLVED**: confirm whether `DeleteExpiredBansCommand` clears `banned_at` on the owning model in the same operation; if not, this is a latent bug.
- **RECOMMENDATION**: for the SNS, make ban expiry a single source of truth — either always compute `isBanned()` from the `Ban` row(s) only (no denormalized flag), or clear the denormalized flag transactionally whenever the row is deleted/expires.

---

## 3. Authorization model — custom-built, not spatie/laravel-permission

**VERIFIED** — This is **not** spatie/laravel-permission. It is a bespoke polymorphic permission system:

- `Permissions/Models/Permission.php` — a flat table of named permissions (e.g. `admin`, `roles.update`, `api.access`, `permission.view`…). Each permission can carry **restrictions**: a JSON array of `{name, value}` pairs attached per-assignment (via the pivot table, not the permission itself) — e.g. a quota like "max uploads per day" attached to the *assignment* of a permission to a specific role/product, not to the permission definition globally. `mergeRestrictions()` lets multiple sources of the same permission (user-direct + role + subscription-plan) combine their restriction sets, keeping the **most generous** restriction found anywhere in the merge (first-come, non-overwriting `push` if a restriction with that name doesn't already exist).
- `Permissions/Traits/HasPermissionsRelation.php` — `permissions(): morphToMany(Permission::class, 'permissionable')`. **Any** model can be a "permissionable": confirmed for `BaseUser` (direct per-user permission grants), `Role` (`Roles/Models/Role.php`, via the same trait), and `Billing/Models/Product.php` (subscription plans!). `hasPermission($name)` returns true if the exact permission **or** the special `admin` permission is present — `admin` acts as a wildcard superuser grant everywhere permission checks happen, not a separate `isAdmin()` check.
- `Auth/Models/BaseUser::loadPermissions()` is the actual authorization resolver: for a given user it unions permissions granted (a) directly to the user, (b) to any of the user's roles, and (c) to the user's **current subscription plan's `Product`** (`getSubscriptionProduct()` — active/trialing subscription's product, or the `free`-flagged product if none) — then de-duplicates by permission name, preferring the user's own direct override over role-granted over plan-granted (sort order 1/2/3 in the `groupBy('id')->map()` reduction), while *merging* restrictions from all three sources rather than discarding the lower-priority ones outright.
- `Roles/Models/Role.php` — plain `belongsToMany` pivot (`user_role`) + `HasPermissionsRelation`; a role is simply a named bundle of permissions assignable to many users. `getDefaultRole()` finds the role flagged `default = 1` for auto-assignment to new signups (presumably invoked from `Auth/Actions/CreateUser.php`, not traced in this pass).
- Policies (`Permissions/Policies/PermissionPolicy`, `Roles/Policies/RolePolicy`, and the many `app/Policies/*`) are standard Laravel policies, but their bodies are almost entirely one-line delegations to `$this->hasPermission($user, 'x.y')` via a shared `BasePolicy` helper (`Common\Core\Policies\BasePolicy`, not fully read in this pass) — i.e., **Policies are a thin HTTP-authorization adapter over the permission system**, not where authorization logic itself lives.
- **REUSABLE ENGINEERING CONCEPT (the single most valuable idea in this subsystem)**: making a **subscription plan** a first-class permissionable alongside users and roles means feature-gating by subscription tier ("Pro plan users can upload lossless audio") uses the *exact same* permission-check code path as role-based admin authorization — no separate "if ($user->plan === 'pro')" conditionals scattered through the app. For a monetized SNS (stories highlighting, ad-free, verified badge, larger upload limits, etc.) this is a directly reusable pattern: attach permissions (with restriction values, e.g. `{name: 'max_upload_mb', value: 500}`) to `Product` rows, and `$user->hasPermission()` / `getRestrictionValue()` "just works" without plan-specific code.
- **POTENTIAL LIMITATION**: `loadPermissions()` runs a hand-written SQL `JOIN` + `orWhere` query across three permissionable types every time permissions are loaded (cached only for the lifetime of the loaded Eloquent model instance via `relationLoaded('permissions')`, not cached across requests) — on a high-traffic social app with permission checks on nearly every request, this needs an application-level cache (e.g. cache `$user->permissions` by `user_id` + plan + role, invalidated on role/plan/permission change) to avoid a 3-way join per request.
- **RECOMMENDATION**: for the SNS, adopt the polymorphic-permissionable + restrictions-value design (it is materially more powerful than spatie/laravel-permission's flat boolean grants, especially for a platform with monetization tiers), but add an explicit cache layer (Redis, keyed by user+role+plan versions) around the resolver from day one rather than retrofitting it under load, and write the resolver as its own tested service class rather than a model method, for testability.

### 3.1 `admin` wildcard — a single point of privilege escalation risk

**VERIFIED** — Because `hasPermission()` treats possessing the literal permission named `admin` as "yes" to *every* permission check platform-wide (`!is_null($this->getPermission($name)) || !is_null($this->getPermission('admin'))`), granting `admin` to a role or product is equivalent to root. `ResetDemoAdminAccount` (an app console command, not `common/foundation`) grants this permission directly via `$admin->permissions()->sync($adminPermission->id)`.
- **RECOMMENDATION**: the SNS should keep a single well-known superuser escape hatch (useful operationally), but audit *every* place it is granted (seeders, demo commands, admin-invite flows) and ensure it's never assignable through user-facing UI without a separate, audited "grant superadmin" action.

---

## 4. Summary table

| Area | BeMusic pattern | Verdict for SNS |
|---|---|---|
| Password hashing | Hash-aware Eloquent mutator, `Hash::isHashed()` guard, no legacy fallback | **Adopt** |
| Login rate limiting | Per-endpoint `RateLimiter::for()`, keyed by email+IP / session | **Adopt**, but close the 2 gaps found (register, password-reset-request) |
| 2FA | Stock Fortify TOTP + recovery codes, `confirm`+`confirmPassword` | **Adopt as-is** |
| Email verification | Custom 6-digit OTP, single-active-code, admin on/off toggle | **Adopt pattern**, add `hash_equals()` |
| API auth | Dual guard: session+CSRF for first-party, named Sanctum tokens for others, gated by `api.access` permission | **Adopt** |
| Device/session tracking | `UserSession` table incl. GeoIP/device, but stores plaintext token | **Adopt concept, fix token storage** |
| Social login | Socialite, explicit password-confirmation before linking to existing account | **Adopt verbatim** |
| Authorization | Custom polymorphic permissions (user/role/**subscription plan**) with per-assignment restriction values | **Adopt core idea**, add caching layer |
| Bans | Polymorphic, denormalized flag + expiring row, possible desync on cron expiry | **Adopt concept, fix desync risk** |

---

## Mermaid — login / 2FA / social-login flow

```mermaid
flowchart TD
    A[POST auth/login] --> B{ValidateLoginCredentials}
    B -->|email blacklisted or bad password| C[Increment login RateLimiter<br/>throw ValidationException]
    B -->|ok| D{2FA enabled on account?}
    D -->|no| E[Auth::login + issue session<br/>mobile: + Sanctum token]
    D -->|yes| F[Store login.id in session<br/>return 'needs 2FA code']
    F --> G[POST two-factor challenge]
    G --> H{TwoFactorRateLimiter 5/min}
    H -->|code valid| E
    H -->|invalid| I[Reject, count against limiter]
    E --> J[UserSession::createNewOrTouchExisting]
    J --> K[BootstrapData JSON returned to SPA/mobile]

    L[GET auth/social/provider] --> M{settings social.provider.enable}
    M -->|off| N[403]
    M -->|on| O[Socialite redirect]
    O --> P[Provider callback]
    P --> Q{Already logged in?}
    Q -->|yes| R[Attach profile to current user<br/>fire SocialConnected]
    Q -->|no| S{Existing SocialProfile for this provider id?}
    S -->|yes| E
    S -->|no| T{Email matches existing user with a password?}
    T -->|yes| U[Stash profile in session<br/>ask for password confirmation]
    U --> V[POST connectWithPassword]
    V -->|password correct| R
    T -->|no| W[Create new User from OAuth profile]
    W --> E
```
