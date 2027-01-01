# Sngine 5.1 — Architecture Overview

## Verified from
- `sngine/bootstrap.php`, `sngine/bootloader.php`, `sngine/index.php`
- `sngine/includes/sys_ver.php`, `sngine/includes/exceptions.php`
- `sngine/includes/functions.php`, `sngine/includes/functions-system.php` (`init_smarty()` L909-978+)
- `sngine/includes/functions-plugins.php`
- `sngine/includes/class-user.php` (trait composition, L36-130)
- `sngine/includes/config-example.php`
- `sngine/docker/nginx/conf.d/default.conf`
- `sngine/composer.json`, `sngine/package.json`
- `sngine/content/plugins/_dev/SYSTEM-FLOW.md` (vendor-authored internal note, used only to cross-check, not copied)

## 1. Paradigm: procedural, flat-file PHP — not MVC

Sngine 5.1 (`SYS_NAME`/`SYS_VER` defined in `includes/sys_ver.php:4-7` as `Sngine` / `5.1`) is **not** built on a
front-controller MVC framework. There is no router class for the web app, no dependency-injection container, and no
`App::class`. Instead:

- Every user-facing "page" is its **own top-level PHP script** at the repo root (`index.php`, `profile.php`,
  `groups.php`, `settings.php`, `admin.php`, …). Each script is a self-contained controller + inline view-model
  builder that ends by handing data to a single shared Smarty instance (see `index.php:1-15` requiring
  `bootloader.php`, then branching on `$_GET['view']`).
- Business logic is **not** in model classes per-entity. It lives in one giant `User` god-object
  (`includes/class-user.php`) assembled from ~60 PHP **traits** under `includes/traits/*.php` (one trait per
  feature domain: `posts.php`, `groups.php`, `pages.php`, `dating.php`, `wallet.php`, …; trait list at
  `class-user.php:66-130`). Every page script does `$user->get_posts()`, `$user->get_groups()`, etc. — i.e. the
  "model layer" is really "methods bolted onto whichever user is making the request."
- A second, much larger free-function library, `includes/functions.php` (4,400+ lines) plus the
  `includes/functions-*.php` siblings (`functions-system.php`, `functions-plugins.php`, `functions-cache.php`,
  `functions-storage.php`, `functions-ai.php`, `functions-push.php`, `functions-sockets.php`, `functions-spam.php`,
  `functions-cronjob.php`, `functions-dashboard.php`, `functions-design.php`, `functions-errors.php`,
  `functions-ffmpeg.php`, `functions-images.php`, `functions-messaging.php`, `functions-updates.php`), supplies
  cross-cutting, non-OOP utilities: security/escaping (`secure()` at `functions.php:2249`), auth gates
  (`user_access()` at `functions.php:3273`, `admin_access()` at `functions.php:3331`), licence/module
  verification (`licence_*` family, `functions.php:145-1360`), QR codes, image/video helpers, JSON API envelopes
  (`return_json()` at `functions.php:2785`), etc. There is no namespacing — everything is a global function in the
  global namespace, loaded once via `require` in `bootstrap.php:23`.
- Views are **Smarty 5** templates (`composer.json:3` `smarty/smarty ^5.5`) under
  `content/themes/<theme>/templates/`, selected per-installation via `$system['theme']`
  (`functions-system.php:920`). Three themes ship: `nova`, `caelus`, `terminal` (per `package.json` Vite build
  scripts and `content/themes/`), nova being the only one present uncompiled in this checkout.

## 2. Global state pattern

Every request bootstraps the same four globals, assigned in `bootstrap.php` and then mutated/read by every
downstream script and trait via `global $x;`:

| Global | Set in | Purpose |
|---|---|---|
| `$db` | `bootstrap.php:69` (`init_db_connection()`) | mysqli-style DB handle used by virtually every trait method via raw `sprintf("SELECT ... %s", secure(...))` SQL string building — there is no query builder or ORM. |
| `$system` | `bootstrap.php:77` (`init_system()`) | Associative array of **every** site setting (feature toggles, theme, URLs, payment switches, licence flags) loaded from the DB `system` table once per request and cached. Pages read flags like `$system['stories_enabled']`, `$system['packages_enabled']` directly (see `index.php:103`, `:130`). |
| `$user` | `bootstrap.php:104` (`new User()`) | The trait-composed god object representing the current viewer (or a logged-out "guest" instance) — see `class-user.php:170-230` constructor, which authenticates via cookies (`c_user`/`xs`) or a JWT header (`x-auth-token`). |
| `$smarty` | `bootstrap.php:98` (`init_smarty()`) | The single Smarty engine instance that every page script assigns template variables to and that `page_footer()` ultimately renders/displays. |

There is also `$_SESSION['secret']` — a per-session CSRF-style token assigned in `bootstrap.php:160` and echoed into
every "danger" link (sign-out, admin dashboard refresh) as a `?cache=` / `?refresh=` query parameter, compared with
`hash_equals()` (e.g. `admin.php:50`).

This is the architecture's central risk for a rewrite: **state is passed by global variable, not by constructor
injection**, so every trait method implicitly depends on `$db`/`$system`/`$smarty` existing in global scope. A
Laravel rewrite replaces this with a service container and explicit injection (see "How this maps" below).

## 3. Request lifecycle (prose)

1. Nginx rewrites a clean URL (e.g. `/groups/my-club/about`) to a query-string hit on a root PHP file
   (`group.php?username=my-club&view=about`) — see `docker/nginx/conf.d/default.conf:87-330` for the full rewrite
   map. There is no PHP-side router for the web app; Nginx *is* the router.
2. The target script (`index.php`, `group.php`, …) `require`s `bootloader.php`, which in turn `require`s
   `bootstrap.php`.
3. `bootstrap.php` does, strictly in this order: version/exception classes → Composer autoload → function
   libraries → maintenance-mode check → config file existence check (redirects to `/install` if missing) →
   config constants → debugging/error-reporting mode → system URL check → system datetime → DB connection →
   `$system` array → PHP session → licence payload verification → Smarty engine → `$user` object → plugin loading
   → "is system live / is system updating / is viewer IP banned / is viewer banned" gates → control-panel title
   vars → final `$smarty->assign()` calls (see full walk in `bootstrap-lifecycle.md`).
4. `bootloader.php` (only used by *authenticated-page* entry scripts, not by `apis/php` or `api.php`) layers
   session-scoped UI data on top: sidebar friend list, user's static pages, header/footer ads, affiliate init.
5. The page script itself runs, inspects `$_GET['view']` (and often `$_GET['sub_view']`) in a `switch`, calls
   `$user->*` trait methods and free functions to build data, `$smarty->assign()`s it, and finally calls
   `page_footer($templateName)` to render.
6. Smarty renders the theme template, which itself is built from smaller files and `{hook name=...}` tags that
   trigger `do_action('template_<name>')` — the plugin system's extension point (see
   `content/plugins/_dev/SYSTEM-FLOW.md` lines 27-35, corroborated by `functions-plugins.php` hook primitives
   `add_action`/`do_action`/`apply_filters`, `functions-plugins.php:10-120`).

## 4. Directory layout meaning

| Path | Meaning |
|---|---|
| `*.php` (root) | One "controller" script per top-level site section (newsfeed, profile, groups, events, settings, wallet, admin, moderator, developers, support, sitemap, …). ~60 files. |
| `admin.php` | Single 256 KB admin-panel controller, dispatch by nested `$_GET['view']`/`$_GET['sub_view']` switches (see `request-routing.md`). |
| `install.php` | One-shot installer wizard (458 KB) — writes `includes/config.php`, runs schema creation. |
| `includes/` | Core library: `functions*.php` free-function modules, `class-*.php` OOP helpers (`User`, `Pager`, `Image`, QR code), `config-example.php`/`config.php`, `traits/` (User trait bodies), `updates/` (DB migration scripts run by the self-update system), `ajax/` (legacy AJAX endpoints), `module-names.json` (per-install feature renaming/i18n map). |
| `apis/php/` | The REST API used by mobile apps and third-party developer apps — a small Express.js-style PHP micro-framework (see `rest-api-overview.md`). |
| `api.php` | A **separate, older/alternate** API surface (OAuth-like 3rd-party app flow: `oauth`, `authorize`, `get_user_info` — see `developers.php`/`developers_apps*` tables). Distinct from `apis/php`. |
| `modules/` | A handful of auxiliary root-level controllers reached via Nginx rewrites: `sign.php` (sign in/up/out), `connect.php` (social login connect/revoke), `activation.php`, `started.php` (onboarding), `static.php`, `contact.php`. |
| `sockets/` | Real-time servers: `node` and `php` implementations (Workerman `phpsocket.io`, per `composer.json`) backing chat/notifications/live, proxied by Nginx at `/socket.io/` (`default.conf:32-40`). |
| `content/` | Mutable, web-writable runtime data: `themes/` (Smarty templates + compiled cache + built JS/CSS), `plugins/` (installed plugin packages, each gated by a per-domain signed `sys_verif.php`), `uploads/`, `cache/`, `backups/`, `languages/`. Nginx explicitly denies execution of scripts under `content/uploads`, `content/backups`, `content/cache` and restricts `content/plugins` to static assets (`default.conf:43-74`) — an important security boundary. |
| `docker/` | Reference deployment topology (Nginx + PHP-FPM + MySQL + Redis + phpMyAdmin) — see `deployment/docker-setup.md`. |
| `vendor/` | Composer dependencies (see `engineering/system-inventory.md`). |
| `node_modules/`, `package.json` | Vite 8 + Tailwind 4 + jQuery front-end build pipeline for the three themes. |

## What could be improved
- **No dependency injection / no testability seam.** Every trait method reaches into `global $db, $system, …`,
  making unit testing without a live DB essentially impossible, and makes it easy to forget a `global` declaration
  and silently operate on an undefined variable.
- **Raw SQL string interpolation everywhere** (`sprintf(... %s ..., secure($x))`) instead of prepared statements
  or a query builder — correctness and injection-safety depend entirely on every call site remembering to wrap
  every variable in `secure()`.
- **One 4,400-line function file and one 60-trait God class** are both maintainability and mergeability risks
  (constant git-conflict surface, no clear ownership boundary per feature).
- **Nginx owns all URL structure.** Adding a route requires editing the web-server config, not application code —
  this couples deployment config to application behavior and makes the route table hard to review/test in isolation.
- **Two parallel, inconsistent "API" surfaces** (`apis/php` Express-style REST API, and the much simpler
  OAuth-ish `api.php`) with different auth mechanisms (`x-api-key`/`x-signature`/`x-auth-token` JWT vs.
  `access_token` opaque string) — confusing for integrators and doubles the attack surface to audit.

## How this maps to a Laravel rewrite
- Root `*.php` controller scripts → Laravel route files (`routes/web.php`) + dedicated Controller classes per
  resource (`GroupController`, `EventController`, …), with `view=`/`sub_view=` query-string branching replaced by
  real route segments and route-model binding.
- `$system` settings array → a `Settings`/config repository service (cached, typed, injected), or Laravel's own
  `config()` + a DB-backed settings package.
- `User` god-object + traits → one Eloquent `User` model plus **separate domain services** per current trait
  (`PostService`, `GroupService`, `WalletService`, …), each with its own tests, injected via the container instead
  of composed via `use Trait1, Trait2, …` on one class.
- `includes/functions.php` grab-bag → a set of focused Laravel service classes / helpers namespaced per concern
  (`Security\Sanitizer`, `Media\QrCodeService`, `Licensing\LicenseService`, …), registered in the container.
- Smarty templates → Blade views/components, with the theme-selection mechanism becoming Laravel view namespaces
  or a theme-aware view finder.
- `admin.php` giant switch → `Admin` route group with one controller + method per current `case`, protected by
  Laravel policies/gates instead of the manual `$user->_is_admin` checks sprinkled through the file.
- Nginx rewrite map → Laravel's own router (`routes/web.php`), so route definitions live in version-controlled
  application code instead of server config.
- Plugin hook system (`add_action`/`apply_filters`) → Laravel events/listeners and a formal package/service-provider
  based plugin architecture.
