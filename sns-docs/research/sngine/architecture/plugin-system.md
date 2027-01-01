# Sngine Plugin System

Source: `includes/functions-plugins.php` (2991 lines), example plugin `content/plugins/country-flags/`.
All line numbers refer to files inside `sngine/sngine/`.

## 1. The hook engine (WordPress-style, verified)

Sngine ships a genuine, generic pub/sub hook engine — not a simplified stand-in. It lives at the
top of `includes/functions-plugins.php`:

- `hooks_registry()` (line 19) — a single `static` array keyed by hook name, then by numeric
  priority, then a list of callables. Returned by reference so every caller mutates the same store.
- `add_filter($hook, $callback, $priority = 10)` (line 34) — appends the callback under
  `$hooks[$hook][$priority][]` and re-sorts by priority (`ksort`).
- `add_action($hook, $callback, $priority = 10)` (line 50) — a thin alias that calls `add_filter`.
  Actions and filters share **one** registry; the only difference is how they are invoked.
- `remove_filter` / `remove_action` (lines 64, 88) — find-and-unset a specific callback at a
  specific priority.
- `has_filter` / `has_action` (lines 100, 118) — true if any priority bucket for the hook is
  non-empty.
- `apply_filters($hook, $value, ...$args)` (line 132) — runs every callback in priority order,
  threading a value through (`$value = call_user_func($callback, $value, ...$args)`), WordPress-style.
- `do_action($hook, ...$args)` (line 154) — same iteration, no return value threaded.
- `do_action_safe($hook, ...$args)` (line 175) — identical to `do_action` but wraps each callback
  in try/catch and `error_log`s failures instead of taking the whole request down. This is what
  `cronjob.php` and `spam_check()` use to call into plugin code, so one broken plugin cannot break
  core cron/spam processing.

This is conceptually identical to WordPress's `add_action`/`add_filter`/`do_action`/`apply_filters`,
including the priority-bucketed registry and the "filters thread a value, actions don't" distinction.
It is simpler only in that there's no `$accepted_args` parameter — every callback just gets whatever
args the call site passes.

Concrete uses found in the codebase:
- `do_action_safe('cron', ...)` — `cronjob.php:177`, the plugin extension point of the cron runner.
- `apply_filters('spam_check', $result, $text, $context)` — `functions-spam.php:647`, lets a plugin
  override/augment the rules-based spam verdict (e.g. a future AI-scoring plugin could hook here;
  nothing in this codebase currently does).
- `add_filter('translations', ...)` — used by `country-flags/site/loader.php:32` to merge a plugin's
  `.po` file into the core translation strings.
- Template hooks such as `template_head`, `template_body_end`, `template_profile_avatar`,
  `template_user_menu`, `template_footer_scripts`, `sidebar_registry`, `bottom_bar_registry`,
  `settings_nav_registry` — these are `do_action`/`apply_filters` calls sprinkled through the theme's
  `.tpl` files (via a Smarty plugin, see `plugins_template_hook()` at line 2932) and through
  `functions-plugins.php` itself (e.g. `plugins_print_styles`/`plugins_print_scripts` are
  auto-registered on `template_head` / `template_footer_scripts` inside `plugins_load()`, line 657-658).

## 2. Plugin registry, manifest and lifecycle

A second in-memory registry, `plugins_registry()` (line 203), tracks booted state and everything a
plugin registers during its own `plugin.php`: `pages`, `admin_pages`, `admin_crumbs`, `ajax`, `api`,
`payments`, `styles`, `scripts`, and `lifecycle` callbacks.

### Manifest (`plugin.json`)
Parsed/validated by `plugin_manifest_parse()` (line 337). Required/optional fields:

```json
{
  "slug": "country-flags",
  "name": "Country Flags",
  "version": "1.0",
  "description": "...",
  "author": "...", "author_url": "https://...",
  "routes": ["countries"],
  "cron": "",
  "product": "",
  "paid_settings": [],
  "requires": { "sngine": "5.1", "php": "8.2", "extensions": ["mysqli"], "plugins": [] }
}
```
`slug` must match the plugin's folder name and be lowercase/dash-only (`plugin_slug_valid`, line
230). `version` must be semver-ish. `requires` is checked against the running Sngine version, PHP
version, loaded extensions, and other required plugins being active
(`plugin_requirements_errors`, line 405) before the plugin is ever included.

### Boot sequence (`plugins_load()`, line 649 — called once per request from bootstrap)
1. Reads active plugins from `system_plugins` table (`plugins_active()`, line 440, cached).
2. For each active plugin, `plugin_boot()` (line 676):
   - Validates the manifest and requirements.
   - Checks `plugin_licensed($slug)` — plugins can be marketplace-licensed, independent of the
     generic `activate` flag (see §4).
   - `plugin_include()` (line 704) — adds the plugin's `templates/` dir to Smarty
     (`$smarty->addTemplateDir(..., $slug)`, namespaced so plugin templates are referenced as
     `[slug]template.tpl`), then `include_once`s `plugin.php`. This is where `add_action`,
     `plugin_register_page`, etc. calls inside `plugin.php` actually run and populate the registries.
   - If the manifest version differs from the DB-recorded version, runs `plugin_upgrade()` (line 732)
     under a MySQL named lock, invoking the plugin's registered `upgrade` lifecycle callback inside
     `plugin_tables_guard()` (so a failed upgrade doesn't corrupt plugin tables) and then updates
     `system_plugins.version`.
3. Fires `do_action('plugins_loaded')` once all plugins are included.
4. `plugins_shutdown()` is registered via `register_shutdown_function` to catch **fatal** errors
   (E_ERROR/E_PARSE/etc.) that originate from a plugin's own directory and auto-disable + record the
   error against that plugin (`plugin_error_save`, line 508) rather than taking the whole site down
   on the next request.

### Lifecycle hooks
`plugin_on($slug, $event, $callback)` (line 792) registers a callback for one of
`activate | deactivate | uninstall | upgrade`. `plugin_lifecycle_run()` (line 809) invokes all
callbacks registered for an event. `country-flags/plugin.php` uses this for both `activate` and
`upgrade` pointing at the same `cf_install()` function (idempotent `CREATE TABLE IF NOT EXISTS`).

### Install/uninstall mechanics
- `plugin_activate()` / `plugin_deactivate()` / `plugin_delete()` (lines 972, 1152, 1195) flip the
  `enabled` flag in `system_plugins`, run lifecycle callbacks, and — on delete —
  `plugin_tables_drop()` removes the plugin's own DB tables (prefixed, see below) before deleting
  the folder.
- `plugin_install_zip()` (line 1537) is the admin-upload installer: validates the zip only contains
  one top-level folder matching the slug, rejects `..`, absolute paths, and symlinks
  (`plugin_zip_entry_allowed`, line 1518), caps size (5000 files / 64 MB), extracts to a temp
  directory under `content/backups/`, then atomically renames into `content/plugins/{slug}` (with
  the previous version moved aside first so a failed extract can't half-overwrite a working plugin).
  Validates `plugin.json` + presence of `plugin.php` before accepting.
- A plugin's DB tables are always namespaced via `plugin_table($slug, $name)` (line 1285), which
  builds a deterministic prefixed table name (`plugin_table_prefix`, line 1272) — this is how Sngine
  guarantees a plugin can never collide with or touch core tables directly through this helper.

### Request-time registration APIs a plugin calls from `plugin.php`
| Function | Purpose |
|---|---|
| `plugin_register_page($slug, $path, $callback)` | Front-end page under `/{slug}/{path}`; `{param}` segments supported via regex (line 2533). |
| `plugin_register_admin_page($slug, $page, $title, $callback)` | Admin-panel page/tab. |
| `plugin_register_ajax($slug, $action, $callback, $access, $demo)` | AJAX endpoint, access = `guest\|user\|admin`. |
| `plugin_register_api($slug, $method, $route, $callback, $public, $demo)` | REST route mounted at `/plugins/{slug}/{route}` on the app router. |
| `plugin_register_payment($slug, $resolve, $fulfill)` | Lets a plugin sell something through core checkout. |
| `plugin_enqueue_style` / `plugin_enqueue_script($slug, $path, $area)` | Queued and emitted by the `template_head`/`template_footer_scripts` hooks. |
| `plugin_on($slug, $event, $callback)` | Lifecycle hook (see above). |

### Licensing / marketplace layer
Plugins and themes can also be sold through Sngine's own marketplace (`extensions_catalog`,
`extension_license*`, `extension_grant_*`, lines ~1658-2500). A "grant" (signed entitlement,
refreshed periodically from the vendor's API) gates whether a non-core plugin/theme is allowed to
boot at all (`plugin_licensed`/`theme_licensed`, lines 2473, 2485) — independent of the
simple `enabled` flag. This licensing machinery is Sngine-vendor-specific business logic (tied to
`zamblek.com`'s license API) and is not something a Laravel rebuild needs to reproduce unless the
business model requires a paid-extension marketplace.

## 3. Worked example: `content/plugins/country-flags/`

```
country-flags/
  plugin.json          manifest (slug, name, version, requires)
  plugin.php            entry point: hook/registration calls only
  includes/
    core.php            DB tables, privacy rules, flag resolution (business logic)
    front.php            front-end AJAX handlers / page callbacks
    admin.php            admin AJAX handlers / admin page callback
    platform.php         low-level helpers
  templates/*.tpl        Smarty templates, loaded into a `[country-flags]` namespace
  assets/                css/js/svg assets served via plugin_url()
  languages/*.po         gettext translation files, merged via add_filter('translations', ...)
  site/loader.php        an alternate "run as part of core" mode (see below)
  menu-icon.svg, changelog.txt
```

`plugin.php` (the entry file) only ever calls registration functions — `plugin_on`, `add_filter`,
`add_action`, `plugin_register_page`, `plugin_register_ajax`, `plugin_register_admin_page`,
`plugin_enqueue_style/script` — confirming the documented convention that `plugin.php` is pure
wiring, with real logic in `includes/*.php`.

Interesting pattern: `site/loader.php` re-declares the *same* hook wiring but is designed to be
`require`d directly from `bootstrap.php` (bypassing the plugin loader/licence system entirely,
guarded by `if (!defined('ABSPATH') || function_exists('cf_table')) return;`). This looks like a
"vendor the feature into core" escape hatch distinct from the standard plugin lifecycle — worth
flagging as a non-standard pattern if encountered elsewhere, since it does not go through
`plugin_boot()`/licensing/upgrade machinery at all.

The other installed extension, `content/plugins/wowonder-importer/`, is a one-shot data-migration
tool (imports a WoWonder-script database into Sngine) — structurally a normal plugin
(`plugin.json`/`plugin.php`/`templates/`) but functionally a setup wizard, not a long-lived feature.

## 4. Laravel equivalent

Sngine's hook system is solving three different problems that Laravel already separates cleanly:

| Sngine mechanism | Laravel equivalent |
|---|---|
| `add_action`/`do_action`, `add_filter`/`apply_filters` (generic pub/sub) | Laravel's **events & listeners** (`Event::listen`, `event()`) for fire-and-forget actions; a small custom **pipeline** (`Illuminate\Pipeline\Pipeline`) for filter-style "thread a value through N callbacks" cases such as `spam_check`. |
| `plugin.json` manifest + `requires` checks | Composer package `composer.json` + a Laravel **package discovery** convention (each plugin ships a `ServiceProvider`); version/requirement checks become normal Composer constraint resolution instead of a hand-rolled checker. |
| `plugin_register_page/admin_page/ajax/api` | Each plugin's `ServiceProvider::boot()` calls `Route::get(...)` and registers routes under a `plugins/{slug}` prefix/middleware group; admin pages become routes behind an `admin` + `can:manage-plugins` middleware. |
| `plugin_table()` namespacing | Laravel migrations with a package-specific table prefix, or (cleaner) each plugin package owns its own migrations directory auto-discovered and run via `php artisan migrate`. |
| Plugin activate/deactivate/upgrade lifecycle | Service provider boot/register plus a package-level `Installable` contract; "upgrade" becomes ordinary versioned Laravel migrations scoped to that package, run through the same migrator with a `--path=`. |
| Zip upload & atomic folder swap installer | Composer/Packagist-based installation (`composer require vendor/plugin`) is the idiomatic Laravel path; if self-service zip upload is a hard requirement, model it as a queued job that validates the archive, extracts to a temp disk, and swaps via `Storage::move()`, exactly mirroring the safety checks already written here (path traversal, symlink, size caps). |
| Marketplace licensing/grants | A dedicated `LicenseService` backed by a signed-JWT or RSA-signed response (same approach already used here with `openssl_verify` + `public.pem`) — keep this as an app-level concern, not baked into the plugin loader. |
| `do_action_safe` fault isolation | Laravel's event dispatcher already isolates listener exceptions if you catch inside a listener, but the idiom is an **isolated listener decorator** (wrap each third-party listener's `handle()` in try/catch + `Log::error`) so one bad plugin package can't 500 a page load, matching Sngine's `do_action_safe` behavior. |

Overall sophistication: this is a **real, general-purpose hook system**, materially equivalent to
WordPress's in design (priority-bucketed callback registry, action vs. filter semantics), not a
token gesture. A Laravel port should not try to reproduce "hooks" literally — it should decompose
the three real needs above (events, extensible pipelines, and package-provided routes/pages) into
native Laravel primitives, which is both more idiomatic and gets dependency injection, testing, and
Composer-based distribution for free.
