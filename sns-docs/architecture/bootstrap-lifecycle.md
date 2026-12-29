# Sngine 5.1 — Bootstrap → Bootloader → Page Lifecycle

## Verified from
- `sngine/bootstrap.php` (full file, 164 lines)
- `sngine/bootloader.php` (full file, 59 lines)
- `sngine/index.php` (full file, 369 lines)
- `sngine/includes/functions.php` (`licence_*` functions, `user_access()` L3273, `_error()` family)
- `sngine/includes/functions-system.php` (`init_system()`, `init_db_connection()`, `init_system_session()`, `init_system_datetime()`, `init_smarty()` L909+)
- `sngine/includes/functions-plugins.php` (`plugins_load()` L649, `plugin_boot()` L676, `plugin_include()` L704)
- `sngine/includes/class-user.php` (constructor, L170-230+)
- `sngine/apis/php/index.php` (API-specific variant of the same lifecycle)

## Stage-by-stage walk of `bootstrap.php`

`bootstrap.php` is `require`d by both `bootloader.php` (web pages) and `apis/php/index.php` (REST API), making it
the single true "kernel boot" file. Steps, in source order:

1. **`ABSPATH` constant** (`bootstrap.php:11`) — defines the absolute filesystem root used by every subsequent
   `require`. The API entry point (`apis/php/index.php:18`) computes the same constant relative to its own two
   levels up, so both entry points converge on the same include root.
2. **Version + exceptions** (`:14-15`) — `includes/sys_ver.php` defines `SYS_NAME`, `SYS_VER` (`5.1`) and
   `API_VER` (`1.0`); `includes/exceptions.php` declares the typed exception hierarchy
   (`SQLException`, `PrivacyException`, `ValidationException`, `BadRequestException`, `AuthorizationException`,
   `NoDataException`, …) used for structured error signalling throughout the trait library.
3. **Composer autoload** (`:19`) — pulls in every third-party SDK (Smarty, HybridAuth, Stripe, AWS, Firebase JWT,
   Predis, etc.) — see `engineering/system-inventory.md`.
4. **Function libraries** (`:23-26`) — `includes/functions.php` (core library) then, conditionally,
   `includes/functions-payments.php` (a **licensed add-on module** — its absence is tolerated via `is_file()`,
   confirming payments are an optional, separately-distributed monetization module; see `licence_module_*`
   functions at `functions.php:559-1274`).
5. **Maintenance check** (`:30`) — `updates_maintenance_check(isset($override_shutdown))` from
   `functions-updates.php`; admin-only scripts (e.g. `admin.php:11`) set `$override_shutdown = true` *before*
   requiring `bootstrap.php` so admins can still reach the dashboard during a maintenance window.
6. **Config existence gate** (`:34-36`) — if `includes/config.php` doesn't exist, redirect to `/install` (the
   installer). This is the only "first run" branch; it does **not** `exit`, so execution falls through and will
   fatal on the next `require` if the redirect header is ignored by the client — a minor robustness gap.
7. **Load config constants** (`:40`) — `includes/config.php` (copied from `config-example.php`) defines
   `DB_NAME/DB_USER/DB_PASSWORD/DB_HOST/DB_PORT`, `SYS_URL`, `URL_CHECK`, `DEFAULT_LOCALE`, `DEBUGGING`,
   `LICENCE_KEY` — see `config-example.php:1-54`.
8. **Debug/error-reporting mode** (`:44-50`) — toggles `display_errors` and `error_reporting` based on the
   `DEBUGGING` constant; production installs should have this `false`.
9. **i18n scaffold** (`:54`) — `$gettextTranslations = []` placeholder, populated later (step 16) only if a
   plugin registers the `translations` filter.
10. **System URL check** (`:58-60`) — `check_system_url()` (optional, gated by `URL_CHECK`) presumably validates
    the configured `SYS_URL` matches the actual host, guarding against host-header style misconfiguration.
11. **System datetime** (`:64`) — `init_system_datetime()` returns `$date`, the canonical "now" used everywhere
    instead of calling `date()`/`time()` ad hoc, which also seeds `apiError`/`apiResponse` timestamps.
12. **DB connection** (`:68-72`) — `init_db_connection()` returns the global `$db` handle; failure throws and is
    caught to call `_error('DB_ERROR')`, which (per the `_error` family in `functions-errors.php`) renders a
    user-facing error page and halts.
13. **System settings** (`:76-80`) — `init_system()` returns the `$system` associative array (the full settings
    table, feature flags, theme name, licence-derived flags, banned-IP flag, etc.).
14. **Session init** (`:84`) — `init_system_session()` starts/configures the PHP session (cookie params, same-site,
    etc.) and is what makes `$_SESSION['secret']` available afterward (assigned to Smarty at `:160`).
15. **Licence verification** (`:88-94`) — `licence_load_payload(true)` (strict mode) loads and
    cryptographically validates the licence payload (`licence_validate_integrity`/`licence_validate_payload`,
    `functions.php:305-357`), then `licence_has_entitlement('monetization')` and `licence_module_installed()`
    determine whether the paid monetization module (wallet/payments/packages/funding/campaigns — the six
    "stub-if-absent" traits seen in `class-user.php:40-57`) is present and licensed. A broken licence file is
    fatal (`_error(...'license file has been broken'...)`).
16. **Smarty engine** (`:98`) — `init_smarty()` (detailed in `overview.md` §3) builds the theme-aware, modifier
    and plugin-registered Smarty instance.
17. **User object** (`:102-107`) — `new User()` authenticates the current visitor from cookies
    (`c_user`/`xs`) or a `x-auth-token` JWT header against `users`/`users_sessions` (see
    `class-user.php:170-230`), producing either a logged-in `User` or an anonymous "guest" instance. Construction
    failure is fatal via `_error`.
18. **Plugin loading** (`:111-119`) — `plugins_load()` iterates every *active* plugin row, validates its
    manifest/requirements/licence grant, `include_once`s its `plugin.php`, runs upgrade callbacks if the on-disk
    version differs from the DB-recorded version, and finally fires `do_action('plugins_loaded')` then
    `do_action('init')` — the two hook points third-party plugins use to register their own routes/menus/ajax
    handlers (see `functions-plugins.php:649-721` and the plugin lifecycle table in
    `content/plugins/_dev/SYSTEM-FLOW.md`, used here only as corroborating, not copied, evidence). The
    **Country Flags** plugin is special-cased with a direct `require` of its `site/loader.php` immediately after
    `plugins_load()` (`:112-115`), outside the generic plugin include path — an inconsistency worth normalizing
    in a rewrite.
19. **Translations** (`:116-118`) — only runs `translations_init()` if some plugin registered the `translations`
    filter; otherwise the system presumably uses its own, separate base translation mechanism found elsewhere in
    `functions.php` (`translations_load`/`translations_base`, `functions.php:3761-3813`).
20. **Essential request gates** (`:122-142`) — four sequential guards, each calling `_error()` (which the trace
    shows throws into the HTML error page, not a redirect) when tripped, *unless* the current user is an admin or
    `$override_shutdown`/`$override_banned` was pre-set by the calling script:
    - system not live → show `$system['system_message']`
    - a DB migration is pending/maintenance active → `updates_maintenance_page()`
    - viewer IP banned → generic blocked message
    - viewer account banned → ban message + sign-out link carrying the CSRF `secret` token
21. **Control panel vars** (`:148-154`) — sets `$control_panel['title']`/`['url']` to `Admin`/`admincp` or
    `Moderator`/`modcp` depending on `$user->_is_admin` / `_is_moderator`, consumed by UI chrome and by
    `admin.php`'s own redirect logic.
22. **Final Smarty assigns** (`:158-163`) — licence flags, CSRF secret, `$date`, `$system`, `$user` pushed into
    the template scope for every page to use.

## `bootloader.php` — the web-page-only layer on top of bootstrap

`bootloader.php` (`:11`) requires `bootstrap.php` first, then adds **session/UX conveniences that only make sense
for an authenticated HTML page**, not for the API:

- If logged in: loads the user's recent search log, builds the "online/offline friends" sidebar list
  (skipped on phones that aren't tablets, via `Detection\MobileDetect`), checks subscription/package status
  (`check_user_package()`), optionally loads countries (only if a geography-dependent feature is enabled), and
  loads the language list.
- Regardless of login state: initializes the affiliate system (`init_affiliates()`), loads static pages for the
  footer/menu, and loads header/footer ad slots.

Critically, **`apis/php/index.php` does *not* use `bootloader.php`** — it calls `bootstrap.php`'s equivalent steps
inline with its own variant (adds `checkAPIRequest()`, `isUserAuthenticated()`, spam-restriction check, and skips
the HTML-page-only sidebar/ads logic), confirming the API is a parallel kernel, not a thin wrapper over the web
bootstrap.

## Where the page script takes over (example: `index.php`)

After `require('bootloader.php')` (`index.php:11`), the newsfeed controller:
1. Assigns the app QR code.
2. Branches on `$user->_logged_in`.
3. For logged-out, non-public installs: gathers signup-form data (genders, countries, custom fields, groups,
   announcements) — still inside `bootloader.php`'s minimal context.
4. For logged-in users: calls `user_access()` (the standard "must be authenticated" gate used by nearly every
   page, `functions.php:3273`), then switches on `$_GET['view']` (`index.php:94-356`) across ~10 cases
   (default feed, `popular`, `discover`, `saved`, `scheduled`, `memories`, `stories_archive`, `boosted_posts`,
   `boosted_pages`, `boosted_groups`, `boosted_events`), each calling the relevant `$user->get_posts(...)` /
   `$user->get_*()` trait method with a `get` filter argument, assigning results to Smarty, and calling
   `page_header()`/eventually `page_footer('index')` (`:368`) to render.

## What could be improved
- The config-missing branch (`bootstrap.php:34-36`) sends a redirect header but does not `exit`/`die`, so on
  clients that ignore `Location` headers (bots, some HTTP libs) execution continues and fatals ungracefully on the
  next `require`.
- Bootstrap mixes **infrastructure concerns** (DB, session) with **product concerns** (licence/monetization
  gating) in one linear script — a rewrite should separate "kernel boot" from "feature-flag/entitlement
  resolution" into distinct middleware-like phases.
- The Country Flags special-case `require` (`bootstrap.php:112-115`) bypasses the generic plugin loader, which
  means its lifecycle (activation, licensing, upgrade) is inconsistent with every other plugin.
- Two independent "kernels" (`bootstrap.php` consumed by web pages via `bootloader.php`, and `apis/php/index.php`'s
  own inline re-implementation) duplicate most of the same steps with slight divergences (e.g. API skips `IP
  banned`/`banned user` HTML messages in favor of JSON errors) — a single composable lifecycle would reduce drift.

## How this maps to a Laravel rewrite
- The entire `bootstrap.php` sequence becomes Laravel's own HTTP kernel + a short stack of custom middleware:
  `EnsureConfigured`, `CheckMaintenanceMode` (Laravel already ships this), `CheckLicense`, `CheckBannedUser`,
  `CheckBannedIp`, registered once in `app/Http/Kernel.php` and reused identically by both web and API route
  groups — eliminating the current two-kernel duplication.
- `init_system()`'s settings array becomes a cached `Settings` facade/service backed by a DB table + Laravel cache.
- `plugins_load()` becomes Laravel's own service-provider discovery/boot cycle (each plugin ships a
  `ServiceProvider`), with `do_action('plugins_loaded')`/`do_action('init')` equivalent to Laravel's `booting`/
  `booted` callbacks or dedicated custom events.
- `bootloader.php`'s page-only extras (friends sidebar, ads, affiliates) become a `ShareViewData` middleware or a
  View Composer bound only to the web route group, not the API group — making the current implicit
  "web-only vs API" split explicit and enforced by the framework rather than by which file happens to be required.
