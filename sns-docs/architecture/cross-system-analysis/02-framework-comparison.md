# Framework Comparison: Sngine (no framework) vs. BeMusic (Laravel 12)

## Bootstrap & request lifecycle

**Sngine**: `bootstrap.php` runs a long linear sequence on every request — ABSPATH define → exceptions → `vendor/autoload` → `functions.php` → maintenance check → `config.php` → DB connect → `init_system()` → session init → licence check → Smarty init → `$user = new User()` → plugin loading → translations → `do_action('init')` → live/maintenance/banned gates → Smarty variable assignment. `bootloader.php` then runs per-request setup (search log, sidebar friends via MobileDetect, package check). There is no routing layer in the Laravel sense — Nginx's rewrite map (`docker/nginx/conf.d/default.conf`) **is** the URL schema, mapping clean URLs onto the ~45 root `*.php` files, each of which does its own `switch($_GET['view'])`.

**BeMusic**: Laravel 12's no-`Kernel.php` convention. `bootstrap/app.php` delegates entirely to `Common\Core\Application::create()`, which registers exactly 3 providers in a fixed order (`AppFortifyServiceProvider` → `CommonServiceProvider` → `App\Providers\AppServiceProvider` last, so app bindings override package defaults). No `bootstrap/providers.php` (explicitly disabled). Config merging is a deliberate 3-tier strategy (`mergeConfigFrom` app-wins, `replaceConfigRecursivelyFrom` deep-merge, `forceOverrideConfigFrom` package-wins) — a notably more sophisticated config-composition approach than a stock Laravel app, necessary because the platform package ships its own opinionated defaults for fortify/sanctum/sentry/database that the product app must be able to override per-key.

**Comparison point**: Sngine's bootstrap sequence is linear and easy to read top-to-bottom but impossible to extend without editing the file; BeMusic's is declarative/composable (provider registration + config-merge tiers) but requires understanding Laravel's own lifecycle to follow. For an independent platform, BeMusic's approach is the correct direction — but the 3-tier config-merge *pattern itself* (not the specific tiers) is worth adopting deliberately for any platform/product package split, since a plain Laravel app with one `config/` directory doesn't need it.

## Dependency injection & service organization

**Sngine**: none — everything resolves via `global`. A function or trait method reaches `$db`/`$system`/`$user` by declaring `global` at the top of its body; there is no container, no interface, no mocking seam.

**BeMusic**: constructor injection throughout controllers and services; contracts exist for the genuinely swappable infrastructure pieces (billing gateway, websocket provider, search driver, metadata provider) but are applied inconsistently — `app/Models/Channel.php` picks a content source via a hardcoded `match` statement inside the Eloquent model itself rather than through a contract, meaning adding a new content source requires a core-file edit (see `sns-docs/research/bemusic/15-design-patterns.md`).

**Recommendation**: the independent SNS should use constructor injection and interface-bound infrastructure services everywhere a swap is plausible (storage driver, search driver, notification channel, feed-ranking strategy) — correctly generalizing BeMusic's *intent* while avoiding its inconsistent execution.

## Exception handling

**Sngine**: `includes/exceptions.php` + ad-hoc error pages; see `engineering/security-audit.md` for inconsistencies in how different modules surface errors (some silent, some verbose).

**BeMusic**: a real rebound `BaseExceptionHandler` class (not a `withExceptions()` closure) registered through the Application bootstrap — a conventional, centralized approach. Sentry (`sentry/sentry-laravel`) is a declared dependency; whether it's actually configured for production reporting wasn't fully confirmed (UNRESOLVED per the framework-architecture research).

**Recommendation**: adopt a single centralized exception handler with environment-aware verbosity (full traces in local/staging, sanitized user-facing messages + structured logging in production) and wire real error-tracking (Sentry or equivalent) from day one — this is cheap to get right from the start and expensive to retrofit.

## Routing

**Sngine**: Nginx rewrite map + per-file `switch($view)` — no framework route list, no named routes, no middleware groups in the Laravel sense (its closest equivalent is `is_ajax()`/session/banned-IP checks scattered in `bootstrap.php`/`bootloader.php`).

**BeMusic**: `routes/{web,api,console,channels}.php`, a single `v1`-prefixed API group. **Notable risk, not a strength**: the entire API route group applies `optionalAuth:sanctum` + `verified` — "authenticate if possible, never reject" — pushing all real access control into per-action `Gate::authorize()`/`$this->authorize()` calls. This was independently confirmed to have already caused a real bug: `RepostController::toggle()` calls `$this->middleware('auth')` *inside the action body* (a documented Laravel no-op, since middleware registered after the controller is constructed never runs), meaning that endpoint currently has **no effective authentication enforcement** at all (`sns-docs/research/bemusic/06-controller-service-model-flow.md`).

**Recommendation for the independent platform**: route-level authentication middleware must be the enforced default (deny-by-default groups, opt-in to "public" rather than opt-in to "protected"), with authorization (ownership/permission checks) as a *second*, independent layer — never the only layer, and never attempted from inside a controller action's body.
