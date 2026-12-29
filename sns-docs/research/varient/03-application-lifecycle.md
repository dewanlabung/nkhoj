# Varient — Application Lifecycle

## Boot sequence

`varient/index.php` is unmodified CI4 framework bootstrap: checks the PHP version floor (8.1, `index.php:9`), sets `FCPATH`, loads `app/Config/Paths.php`, then hands off to `system/Boot.php`'s `CodeIgniter\Boot::bootWeb()`. None of this is app-specific — Varient doesn't customize the framework's own boot path.

## Where Varient's own code first runs

`app/Config/Events.php` registers two events the app actually uses:

1. **`pre_system`** (`Events.php:26`) — a zlib-output-compression guard, framework boilerplate, not app logic.
2. **`DBQuery`** (`Events.php:58`) — this is the interesting one. Every database query fired anywhere in the app passes through this handler, which inspects the raw SQL text and, for any `INSERT`/`UPDATE`/`DELETE` whose SQL happens to contain one of a hardcoded list of table-name substrings (`ad_spaces, categories, fonts, general_settings, languages, language_translations, pages, polls, poll_votes, roles_permissions, routes, settings, themes, widgets` — `Events.php:74`), calls `resetCacheStatic(false)` to invalidate the static-config cache described in `14-performance-analysis.md`.
   - **Verified bug:** two of those fourteen names — `roles_permissions` and `routes` — do **not** exist as tables in the current schema (`install/sql/install_varient.sql` has no `CREATE TABLE` for either; confirmed by direct grep). They're dead entries, almost certainly left over from a renamed/removed table at an earlier version. Harmless by itself (matching a non-existent substring just never fires), but it signals this invalidation list isn't kept in sync with schema changes — a live gap of the same shape would silently serve stale cached config for up to the cache's 7-day TTL.

## Per-request lifecycle for an admin request

1. Router resolves the path to a controller/method (`04-routing-and-middleware.md`).
2. If the route is inside the single `admin` route group, the `auth` **Filter** runs first (`App\Filters\Auth::before()`) — redirects out immediately if `authCheck()` is false, before the controller is even instantiated.
3. The controller's `initController()` runs (CI4's constructor-equivalent) — for anything extending `BaseAdminController`, this re-checks `authCheck()` (redundant with step 2, but cheap), checks maintenance mode, loads `Globals::$generalSettings`/`$settings`/`$languages` into instance properties, resolves the active theme/language, and pre-loads category/pagination state used by nearly every admin view.
4. The actual action method runs — and is where **authorization** (as opposed to authentication) happens, via a `checkPermission('xxx')` call placed as the method's first line (see `05-authentication-and-authorization.md` — this is the one step that is NOT enforced by the filter or the base controller, and is each method's own responsibility).
5. View rendering: CI4's `\Config\Services::renderer()` with plain PHP templates (`<?= ?>`), seeded with the shared `activeLang`/`activeTheme`/`generalSettings`/etc. data set in step 3.

## Takeaway

The lifecycle is conventional CI4; the one app-specific wrinkle worth remembering is that cache invalidation is driven by **parsing executed SQL text**, not by explicit "this model changed, bust this cache key" signals — a working but fragile-to-schema-drift mechanism, and already caught drifting in one verified spot.
