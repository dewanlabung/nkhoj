# Sngine Theme System

Source: `includes/functions-system.php` (theme selection), `includes/functions-plugins.php`
(theme marketplace/install, lines ~1724-2120), `content/themes/nova/`.

## 1. What is actually installed

**Only one theme folder exists in this workspace: `content/themes/nova/`.** The brief expected
`nova`, `caelus` and `terminal` per a `package.json` reference, but on disk there is just `nova`
(plus `content/themes/index.html`, an empty directory-listing blocker). Treat "caelus"/"terminal"
as **unverified** — they may be marketplace themes sold separately and simply not present in this
copy of the script, or front-end build artifact names unrelated to Smarty theme folders. This
should be confirmed with the user/vendor before assuming they exist; do not design around themes
that aren't in the inspected codebase.

`content/themes/nova/theme.json`:
```json
{
  "name": "nova", "title": "Nova", "version": "5.1",
  "author": "Zamblek", "author_url": "https://zamblek.com",
  "product": "sngine-theme-nova",
  "requires": { "sngine": "5.1", "php": "8.4" }
}
```

## 2. Theme folder structure (Smarty)

```
content/themes/nova/
  theme.json              manifest: name, title, version, requires
  templates/               Smarty .tpl source files (one per page/partial), e.g.
                            404.tpl, activation.tpl, admin.dashboard.tpl,
                            admin.settings.ai.tpl, admin.plugins.tpl, ... (100+ files,
                            `admin.*.tpl` for every admin-panel screen, the rest for
                            the public site)
  templates_compiled/      Smarty's compiled-PHP cache for this theme (regenerated;
                            must be writable; cleared on update/theme-swap)
  css/                     embed.css etc. (hand-written CSS, not all theme styling —
                            most styling is compiled into dist/ by a JS build)
  dist/                    Vite build output (dist/.vite + dist/assets) — the theme has
                            its own front-end build pipeline (bundled JS/CSS), separate
                            from the legacy css/ and js/ folders
  fonts/                   self-hosted webfonts (Inter, RobotoMono, Vazirmatn) + fonts.css
  images/                  apps/, blank/, landing/, plugins/, screenshots/, stories/,
                            svg/, favicon.png, og-image.jpg
  js/                      admin-dashboard.js, admin-layout.js, media.js, site-header.js
                            (hand-written JS not bundled through Vite)
  icon.webp, thumbnail.webp, thumbnail-dark.webp   theme picker thumbnails (light/dark)
  sys_verif.php            integrity/licence check (mirrors the plugin `sys_verif.php` pattern)
```

Naming convention observed: admin templates are `admin.<feature>.tpl`
(`admin.settings.ai.tpl`, `admin.plugins.tpl`, `admin.reports.tpl`, `admin.forums.tpl`, ...),
public templates are bare feature names (`404.tpl`, `activation.tpl`). Plugins add their own
templates into an **isolated namespace** rather than this directory: `plugin_include()`
(`functions-plugins.php:714`) calls `$smarty->addTemplateDir(plugin_path($slug, 'templates'), $slug)`,
so a plugin template is referenced as `display('[slug]template.tpl')` — it cannot collide with or
silently override a core theme template of the same bare name.

## 3. How a theme is selected (site-wide, not per-user)

There is exactly one active theme at a time, chosen by an admin:

1. `system_themes` DB table holds one row per installed theme (`name`, `title`, `version`,
   `default`, `enabled`, plus a large block of CSS customization columns:
   `css_background`, `css_header`, `css_btn_primary`, `css_header_night`, etc. — i.e. Nova supports
   admin-driven color/branding overrides stored in the DB, not just static CSS).
2. On every request, `functions-system.php:674-688` loads all rows into `$system['themes']`
   (enabled ones only) and sets `$system['theme']` to whichever row has `default = 1`.
3. `init_smarty()` (`functions-system.php:909`, called once per request) then does:
   ```php
   $smarty->setTemplateDir(ABSPATH . 'content/themes/' . $system['theme'] . '/templates');
   $smarty->setCompileDir(ABSPATH . 'content/themes/' . $system['theme'] . '/templates_compiled');
   ```
   This is the entire "theme switch" mechanism — it's a global site setting, resolved fresh per
   request from the DB, not cached per-session and not user-selectable (Sngine does have a
   light/dark **mode** toggle — `system_theme_mode_select`, `theme_mode_night` — but that is a CSS
   variant within the one active theme, not a different theme).
4. Several other request paths read `content/themes/{theme}/...` directly: the favicon
   (`functions.php:1546`), the OG image (`functions.php:3059`), and — importantly — Monetization
   add-on templates/JS are layered on top of a theme via a separate file-existence allowlist
   (`licence_theme_module_paths()`, `functions.php:1088`, scanning every `content/themes/*/theme.json`)
   so premium feature templates can ship without touching the open theme files.

## 4. Theme lifecycle (install / update / delete) — same machinery as plugins

Lives in `functions-plugins.php` alongside the plugin marketplace code:
- `themes_admin_rows()` (line 1724) — admin listing; also discovers "coming soon" theme folders
  that have a thumbnail but no `templates/` dir yet (a theme can be present-but-inactive/incomplete).
- `theme_marketplace_install()` / `theme_install_zip()` (lines 1894, 2027) — same zip-validation,
  temp-extract, atomic-rename pattern as `plugin_install_zip()`, with deletion of
  `templates_compiled` so stale compiled Smarty output never survives a swap.
- `theme_monetization_sync()` / `theme_install_monetization_zip()` (lines 1946, 1976) — a *second*,
  separate zip channel specifically for the paid Monetization module's theme templates, kept apart
  from the base theme package so the open-source base theme and the commercial add-on ship/update
  independently.
- `theme_delete_files()` (line 1919) — moves the theme folder to `content/backups/` (not a hard
  delete) and calls `extension_license_deactivate('theme', $name)`.
- `theme_licensed()` (line 2485) — like plugins, a non-bundled theme can be gated by a signed
  marketplace entitlement separate from the simple `enabled` DB flag.
- During a **core version** update, `updates_step_swap()` (`functions-updates.php:1778`) replaces
  each theme folder wholesale (old one moved to a per-job backup dir, new one renamed into place)
  and explicitly re-copies any monetization-only files the new package doesn't carry, then
  recreates an empty `templates_compiled/index.html` so Smarty finds a writable, non-empty-looking
  compile directory on first render after the swap.

## 5. Laravel equivalent

| Sngine mechanism | Laravel equivalent |
|---|---|
| Smarty `.tpl` files, `setTemplateDir`/`setCompileDir` per active theme | Laravel **Blade** views, with a view-namespace-per-theme (`View::addNamespace('theme', $path)`) resolved from the active theme setting; Blade's own compiled-view cache replaces `templates_compiled/`. |
| `system_themes.default = 1` resolved every request | A single cached config value (`config('app.theme')` sourced from a settings table, cached) consumed by a view composer/service provider that sets the active namespace once per request — avoid re-querying the DB every request the way Nova currently does (consider caching `$system` as Sngine already does via `system_cache_remember`, but this is still a per-request DB round trip worth optimizing in the rebuild). |
| DB-stored per-theme CSS variables (`css_header`, `css_btn_primary`, ...) | A small `ThemeSetting` model/JSON column feeding CSS custom properties injected into a `<style>` block, or compiled into a per-tenant CSS file and cached — same idea, cleaner storage. |
| Plugin templates in an isolated Smarty namespace | Each plugin package registers its own Blade namespace (`view()->addNamespace('plugin-slug', ...)`) in its service provider — same collision-avoidance property. |
| Zip-based theme install/swap | Prefer Composer-distributed theme packages; if self-service upload must stay, reuse the same archive-validation + atomic-swap pattern already proven here, implemented as a queued job writing to a `Storage` disk. |
| Separate "monetization" template overlay zip | A cleanly separated **theme-extension** package namespace (e.g. a `nova-pro` package publishing views that only load if installed), rather than file-existence sniffing. |
| `theme_delete_files()` moves to backups instead of hard delete | Keep this pattern — soft-delete at the filesystem level (move, don't `rm -rf`) before any destructive theme/plugin removal, mirroring the project's own safe-deletion convention. |

Open question to confirm with the vendor/user before scaffolding a multi-theme Laravel view layer:
whether "caelus" and "terminal" are real, currently-sold Sngine themes (in which case the rebuild
should plan for a theme marketplace) or stale references — nothing in this installation's
filesystem confirms their existence.
