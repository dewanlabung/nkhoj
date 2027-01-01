# Varient — Routing and Middleware (CI4 Filters)

## Routes

`app/Config/Routes.php` (408 lines) is a flat, non-nested route file (no `Route::resource`-style grouping by default) with one notable exception:

- Public routes are declared individually at the top level: `/` → `HomeController::index` (`Routes.php:14`), social-login callbacks, newsletter/contact/profile POST endpoints (`:17-42`).
- **Exactly one route group exists in the whole file**: `$routes->group($customRoutes->admin, ['filter' => 'auth'], function ($routes) { ... })` (`Routes.php:53`), covering the entire admin panel (`AdminController`, `PostController`, `CategoryController`, `GalleryController`, etc.). `$customRoutes->admin` is a configurable path segment (so the admin panel URL prefix itself is an app setting, not hardcoded `/admin` — a minor but real security-through-obscurity knob some buyers use).

## The `auth` Filter

`app/Filters/Auth.php` implements CI4's `FilterInterface`. Its `before()` hook (`Auth.php:9`) does exactly one check — `authCheck()` (is *any* user logged in, regardless of role) — and redirects to either the public homepage or the admin login page depending on which controller was being reached. It is wired to the admin route group via the `'filter' => 'auth'` array key on `Routes.php:53`, **not** via the `$filters` config array in `app/Config/Filters.php` (that array is empty — `Filters.php:98` — which could look like the filter is unwired if you only check `Filters.php` and miss the route-group binding; it isn't, CI4 supports both mechanisms and this app uses the per-group one exclusively).

## What the filter does **not** do

The `auth` filter only answers "is someone logged in?" — it has no concept of role_id or permission. **Every** authenticated user, including the default "Member" role with an empty `permissions` string, passes this filter and reaches every controller method under `/admin/*` at the routing layer. The only thing stopping a plain Member from, say, deleting a page or editing site settings is a `checkPermission('xxx')` call made manually as the first line of that specific controller method (confirmed across `AdminController.php` — 30+ individual `checkPermission()`/`hasPermission()` call sites, one per action, e.g. `AdminController.php:57,81,101,123,142,164,173,182,205,253,...`).

**This is the single most important authorization finding for Varient**: there is no structural safety net (no attribute, no route-level permission declaration, no centralized policy map) if a new or edited admin method is missing its `checkPermission()` call — it fails open to any logged-in account, not closed. Contrast with nkhoj's existing pattern of binding authorization directly to route middleware/policy classes rather than as the first executable line of a method body.

## Other filter aliases registered but unused

`app/Config/Filters.php:28-36` registers aliases for `csrf`, `toolbar`, `honeypot`, `invalidchars`, `secureheaders`, `cors`, `forcehttps`, `pagecache`, `performance` — of these, only `forcehttps` (required-before, `:52`) and `csrf` (global-before, `:74`) are actually turned on. `honeypot`, `invalidchars`, and `secureheaders` are registered but commented out everywhere they appear (`:70,76,79`) — available, not enabled by default.

## CSRF

CSRF protection is applied globally (`$globals['before'] = ['csrf']`, `Filters.php:74`), using cookie-based tokens (`app/Config/Security.php:18` — `$csrfProtection = 'cookie'`), a dedicated header name (`X-CSRF-TOKEN`, `:45`) for AJAX requests, and SameSite cookie settings. This is standard and matches the vendor's own claimed CSRF-prevention feature — verified, not just taken on faith.
