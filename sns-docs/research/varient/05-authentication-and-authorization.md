# Varient — Authentication and Authorization

## Login

`AuthModel::login()` (`app/Models/AuthModel.php:27`): looks up by email, checks `status == 0` for a banned account, then `password_verify($data['password'], $user->password)`. Passwords are hashed with `password_hash($data, PASSWORD_DEFAULT)` (bcrypt as of current PHP) at three call sites — registration (`AuthModel.php:201`), password reset (`:231`), and change-password (`:289`). **No legacy MD5/SHA1 fallback** anywhere in `AuthModel.php` — unlike Sngine (which this workspace already flagged for exactly that), Varient's password handling is clean on this specific point.

On success, `loginUser()` (`AuthModel.php:44`) stores two session values: `vr_ses_id` (the user's row id) and `vr_ses_key` — the output of `getUserSessionkey($user)` (`app/Common.php:280`), which is `hash('sha256', $user->password . $user->id)`. Every subsequent request's `authCheck()` presumably re-derives and compares this key against the stored password hash to detect a changed/invalidated password (not fully traced — the comparison site wasn't inspected — but the construction itself is sound: it's a server-side session value, not a client-exposed token, and it's unique per password, so a password change implicitly invalidates old sessions without needing a separate `remember_token` rotation step).

## What's weaker than it should be

- **Password minimum length is 4 characters** (`AuthController.php:253`: `'password' => ... 'required|min_length[4]|max_length[200]'`) — far below any reasonable floor (commonly 8-10+). Verified directly in the registration validation rules, not inferred.
- **No login throttling.** `AuthModel::login()` has no failed-attempt counter, no delay, no lockout. `AuthController::registerPost()` is the **only** place reCAPTCHA is actually invoked (`AuthController.php:262`) — the login form itself has no CAPTCHA and no rate limit. Combined with the 4-character minimum, this is a realistic credential-stuffing/brute-force exposure.
- **No IP binding on sessions** (`app/Config/Session.php:72`: `$matchIP = false`) — reasonable for mobile users (IP changes aren't suspicious on cellular networks) but it does mean a stolen session cookie works from anywhere.

## Social login

Facebook/Google/VKontakte, each via its own vendored OAuth client under `app/ThirdParty/<provider>/vendor/league/oauth2-client` (third-party library internals out of scope per this doc's directive — only the integration *pattern* matters): `AuthController::connectWithFacebook()`/`facebookCallback()` etc. (`Routes.php:18-21`) follow the standard OAuth2 authorization-code redirect/callback shape, storing the provider's numeric id in a dedicated column (`users.facebook_id`, `.google_id`, `.vk_id` — `install_varient.sql:1923-1924`) rather than a generic polymorphic "social_accounts" table. One column per provider is simple but means adding a fifth OAuth provider later requires a new migration + new column, not just a new row type.

## Authorization: role/permission model

There is **no fixed 4-way role switch** in code. `roles.permissions` (`install_varient.sql:1780`) is a free-text comma-separated string per role row (e.g. the seeded Author role is literally `'add_post,admin_panel'` — `:1791`), and:

```
hasPermission($permission, $user = null)   // app/Common.php:2440
    → true immediately if $user->is_super_admin == 1
    → else explode(',', $user->permissions) and in_array($permission, $array)

checkPermission($permission)               // app/Common.php:2462
    → redirect to base_url() if hasPermission() is false
```

So "Moderator" isn't a role_id the code recognizes specially — it's whatever custom permission string a Super Admin assigns when creating a role via the admin panel. This makes the system flexible (an operator can define exactly the permission set they want per custom role) but also means **the entire authorization boundary is a string-membership check against a CSV column**, repeated as a manual guard clause at the top of every gated controller method (30+ call sites just in `AdminController.php` — see `04-routing-and-middleware.md` for why this is the single biggest structural authorization risk in the app).

## Email verification / password reset

`users.email_status` (tinyint) gates whether an account is considered verified; `users.token` (`install_varient.sql:1918`) holds a single-purpose verification/reset token column, reused for both flows rather than two separate columns — functionally fine as long as the two flows can never be in-flight simultaneously for the same user (not verified either way in this pass; flagged as a thing to re-check if nkhoj ever needs the exact collision semantics).

## Takeaway for nkhoj

nkhoj already does authorization more safely than this: per-route middleware/policy enforcement is structurally closed-by-default, whereas Varient's per-method `checkPermission()` calls are open-by-default (a forgotten call = a hole). Nothing here should be copied; the 4-char password minimum and absent login throttling are useful negative examples to keep in mind when this workspace's own `authentication-security` skill is applied to nkhoj's auth surface.
