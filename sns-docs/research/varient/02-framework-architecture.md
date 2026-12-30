# Varient — Framework Architecture (CodeIgniter 4)

## Directory shape vs. Laravel

| Varient (CI4) | Laravel/nkhoj equivalent | Note |
|---|---|---|
| `app/Controllers/*.php` | `app/Http/Controllers` | One controller per *area* (Post, Gallery, Category, Profile...), not one per resource — see "fat controller" note below |
| `app/Models/*.php` | `app/Models` (Eloquent) | CI4 Models extend `CodeIgniter\Model` (query-builder style, array/stdClass rows by default), not an ActiveRecord-per-row object — no Eloquent-style relationships, accessors, or mutators |
| `app/Config/*.php` | `config/*.php` | CI4 config is typed PHP classes with public properties, not arrays |
| `app/Filters/*.php` | middleware | CI4 "Filters" implement `FilterInterface::before()/after()`, registered by alias in `app/Config/Filters.php`, then attached per route or route-group |
| `app/Views/*.php` | `resources/views/*.blade.php` | Plain PHP templates (`<?= ?>`), no Blade-equivalent templating engine in use here |
| `app/Libraries/*.php` | `app/Services` | Ad hoc helper classes (`QueryBuilder`, `RssParser`, `GoogleIndexer`, `reCAPTCHA`, `VideoURLParser`) — no DI container wiring, just `new X()` |
| `app/Common.php` | — (no direct Laravel equivalent) | A **single 2,569-line file defining 165 global functions** (`app/Common.php`), auto-loaded by CI4's "Common" mechanism. This is the dominant architectural fact about Varient — see below. |
| `system/*` | vendor/laravel/framework | The CI4 framework itself, vendored in-repo rather than via Composer's `vendor/` — same "framework source sits alongside app code" shape Sngine has |

## The `Common.php` global-function layer

`app/Common.php` (2,569 lines, 165 `function` declarations, each wrapped in `if (!function_exists(...))`) is where almost everything that isn't a Controller/Model method lives: auth checks (`authCheck()`, `user()`, `isSuperAdmin()`), permission checks (`hasPermission()`, `checkPermission()` — `05-authentication-and-authorization.md`), caching helpers (`getOrSetStaticCache()`, `getOrSetStableCache()` — `14-performance-analysis.md`), URL building, string/number sanitizing (`clrNum()`, `cleanStr()`), session/cookie wrappers, and more.

This is architecturally the same category of pattern this workspace already flagged in Sngine (`CLAUDE.md`: *"procedural/global-state/trait-pile design is explicitly what the new platform must avoid"*) — a large, flat, global-function surface instead of injected services/classes. It's slightly better-contained than Sngine in one respect (everything lives in one file with a defensive `function_exists()` guard, rather than scattered across many files with no such guard), but it's still global mutable-adjacent state: `Globals::$authUser`, `Globals::$generalSettings`, `Globals::$settings` etc. (`app/Config/Globals.php`) are static-class properties read by nearly every helper and controller, populated once per request in `BaseController`/`BaseAdminController::initController()`.

## `BaseModel.php`

`app/Models/BaseModel.php` is a thin shared base every model extends (confirmed via e.g. `PostModel extends BaseModel`, `ReactionModel extends BaseModel`); it wires the CI4 query builder (`$this->db->table(...)`) and shared constructor concerns. There's a separate, framework-level `system/BaseModel.php` as well (CI4's own internal base), distinct from the app's own `app/Models/BaseModel.php` — two same-named classes at two different layers, which is a minor naming collision risk for anyone reading the codebase quickly (not a bug, just a readability trap).

## Autoloading

`system/Autoloader` is CI4's own PSR-4 autoloader (configured via `app/Config/Autoload.php`), distinct from Composer's autoloader — CI4 ships able to run with zero Composer dependencies for its own framework classes, falling back to Composer only for `app/ThirdParty/*` vendor integrations (AWS SDK, Google API client, Facebook/VKontakte OAuth clients — each vendored as its own mini-`vendor/` tree under `app/ThirdParty/<name>/vendor/`, not a single root-level `vendor/`).

## Takeaway for nkhoj

Nothing here is a *code* pattern worth porting (Laravel's service container, Eloquent, and Blade are categorically better tooling for this), but the global-helper-sprawl problem is a concrete negative example: nkhoj already uses proper service classes (e.g. `App\Core\Services\AudienceVisibility` from this workspace's own recent work) instead of a `Common.php`-style dumping ground — this is a point of validation for nkhoj's existing direction, not a new idea to adopt. See `17-reusable-laravel-patterns.md` for what *is* worth taking from Varient.
