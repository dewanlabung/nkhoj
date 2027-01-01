# Sngine Admin Control Panel — Reverse-Engineering Notes

Scope: `admin.php` (5,539 lines, single-file hand-rolled admin panel), `includes/functions-dashboard.php` (dashboard statistics/widgets, read in full), and the licensing gate it enforces. Source: Sngine v5.1, commercial closed-source PHP script. Logic described in my own words with `file:line` citations; no vendor code reproduced verbatim; no files modified.

## 1. Request lifecycle & routing model

`admin.php` is reached through the normal front-controller/route-to-file convention used across this codebase (same `bootloader.php` → `page_header`/`page_footer` Smarty pattern as every other top-level `.php` file). It is a **flat, hand-written `$_GET['view']` switch with nested `$_GET['sub_view']` switches** — there is no router object, no controller classes, no middleware pipeline; every access check, query, and Smarty assignment for every admin screen lives inline in one giant `switch` (`admin.php:41` → `case '' ... case 'license':`, line 5332+ is the last top-level case).

Request guards, in order (`admin.php:10-37`):
1. `$override_shutdown = true` — admin panel stays reachable even when the site is in maintenance/shutdown mode.
2. `user_access()` — must be authenticated.
3. `!$user->_is_admin && !$user->_is_moderator` → hard error — only admins/moderators get past this file at all.
4. Moderator-specific: `$user->_is_moderator && !$moderator_mode` → hard error (a moderator must be in an explicit "moderator mode," set elsewhere, to use this panel — i.e. the same `admin.php` file serves **both** the admin control panel and a restricted moderator control panel; `$control_panel['title']`/`$control_panel['url']` are set in `bootstrap.php:148-154` to `"Admin"/"admincp"` or `"Moderator"/"modcp"` depending on which role is active, and every page header/URL in `admin.php` is built from these two variables rather than hardcoding `admincp`).
5. Pending DB migration check: `$user->_is_admin && $_GET['view'] != 'updates' && updates_db_pending()` → force-redirect to `/updates` — the system refuses to serve any other admin screen until a pending schema update has been applied, a safety rail worth keeping in the rebuild.
6. `licence_enforce_module(true)` (`admin.php:36`) — re-validates/refreshes the monetization license on every single admin request (see `monetization-wallet.md` §0 for the full licensing mechanism).

Per-section authorization is **not centralized** — nearly every top-level `case` repeats its own `if ($user->_is_moderator && !$system['mods_{x}_permission']) { _error(...) }` check inline (e.g. `admin.php:3121` for dating, `:3405` for ads, `:3474` for affiliates, `:3504` for points, `:3534` for market). This means moderator permissions are a flat set of ~20+ boolean `mods_*_permission` system settings, checked ad hoc per section rather than through a permission/policy layer — a maintainability risk flagged in §4.

## 2. Full route map (verified via static grep of every `case` in `admin.php`)

Top-level sections (`$_GET['view']`), in file order:

| Section | Sub-views (where nested) | Notes |
|---|---|---|
| `` (dashboard, default) | — | `admin_dashboard()`; see §3 |
| `settings` | posts, ai, registration, accounts, email, sms, notifications, chat, live, uploads, **payments**, security, limits, analytics, socket, redis | One monolithic tabbed settings form; `payments` tab (`:197-200`) renders a template that is itself part of the licensed monetization module (`admin.settings.payments.tpl` is in `licence_module_paths()` — see `monetization-wallet.md` §0), so on an unlicensed install this tab is present in the nav but effectively empty |
| `plugins` / `plugin` | browse | Plugin marketplace browsing + single-plugin management |
| `themes` | browse, edit, add | Theme management |
| `design` | — | Site-wide design/branding settings |
| `languages` | edit, add | i18n |
| `countries` | edit, add | Reference data |
| `currencies` | edit, add | Reference data — multi-currency support confirmed (ties to `salary_minimum_currency` etc. in jobs, `system_currency_symbol`/`system_currency_dir` used in dashboard JSON) |
| `genders` | edit, add | Reference data |
| `users` | admins, moderators, online, banned, not_activated, pending, stats, find, edit (with day/week/month/year sub-ranges), add, import | The largest user-management surface; `stats` and the dated `edit` sub-cases suggest per-user growth/activity charts |
| `users_groups` | edit, add | User group CRUD (distinct from `permissions_groups`) |
| `permissions_groups` | edit, add | The ~45-flag permission-tier table described in `monetization-wallet.md` §2 |
| `posts` | find, pending, videos_categories (+edit/add), live_categories (+edit/add) | Content moderation queue (`pending`) plus category taxonomy for two post sub-types |
| `pages` | find, edit_page, categories (+edit/add) | |
| `groups` | find, edit_group, categories (+edit/add) | |
| `events` | find, edit_event, categories (+edit/add) | |
| `blogs` | find, categories (+edit/add) | |
| `offers` | find, categories (+edit/add) | |
| `jobs` | find, categories (+edit/add) | |
| `courses` | find, categories (+edit/add) | |
| `forums` | edit_forum, add_forum, threads (+find_threads), replies (+find_replies) | |
| `movies` | edit_movie, add_movie, genres (+edit/add) | |
| `games` | find, edit, add, genres (+edit/add) | |
| `earnings`, `wallet`, `pro`, `paid_modules`, `funding`, `monetization`, `tips`, `coinpayments`, `bank`, `payouts` | — | **All ten cases share one block** (`admin.php:3087-3117`): if licensed, delegate to `admin_monetization_view()` (undefined in this checkout); else render a locked placeholder keyed by a `$licence_pages` title map. This is the single clearest piece of evidence that the entire monetization back-office is one externally-delivered module, not ten separate features. |
| `dating` | '' (insights), settings, photos (pending-photo moderation queue), members (search/filter/paginate), edit_member, interests (+add/edit) | Full moderation tooling for dating: photo approval queue and per-member profile editing with like/match/report counts inline in the list query (`admin.php:3193`) |
| `stories` | list, music (+add/edit) | |
| `ads` | '' (settings), users_ads (licensed — `admin_monetization_users_ads()`), system_ads (free CRUD over `ads_system`), edit, add | Split exactly along the free/licensed line described in `monetization-wallet.md` §5 |
| `affiliates` | '' , payments (`get_withdrawal_requests('affiliates')`) | Core/free — reviewing requests, not paying them out |
| `points` | '' , payments (`get_withdrawal_requests('points')`) | Core/free, same pattern |
| `market` | products (+find), orders (+find_orders), categories (+edit/add), payments | Full marketplace back office; `payments` here is core (reviewing `market_payments` requests) |
| `developers` | apps, categories (+edit/add) | Third-party app/API client registry — see `developers.php` at the project root for the developer-facing half |
| `reports` | categories (+edit/add) | Content-report reason taxonomy plus (implicitly, above line 3875) the moderation report queue itself |
| `spam` | reported, held, spammers, marked, rules, guide, log, settings | A full anti-spam subsystem: rule engine (`rules`), an explainer screen (`guide`), and an action log (`log`) — the most elaborate single feature area after monetization and dating |
| `blacklist` | add | IP/email/username blacklist (`blacklist` table: `node_type` enum('ip','email','username')) |
| `verification` | users, pages | Blue-check verification request queues, separately for personal accounts and Pages |
| `profile_photos` | reasons (+edit/add) | Profile-photo rejection-reason taxonomy (implies a profile-photo moderation queue above it) |
| `tools` | faker, backups, cronjob, reset | `faker` ties to the `fakerphp/faker` composer dependency — likely a demo-data generator for fresh installs; `cronjob` surfaces `cronjob_status()`/`cronjob_status_message()` (also shown on the main dashboard, §3) |
| `custom_fields` | edit, add | Custom profile fields |
| `static` | edit, add | Static pages (About/Terms/etc.) |
| `colored_posts` | edit, add | Background-color presets for text posts |
| `widgets` | edit, add | Sidebar/footer widget CRUD (`widgets` table, `place`/`place_order`/`target_audience` enum('all','members','visitors')) |
| `reactions` | edit | Custom reaction emoji set |
| `stickers` | edit, add | |
| `gifts` | edit, add | Virtual-gift catalog (ties to `users_gifts` table and the points `gift` node_type) |
| `announcements` | edit, add | Site-wide banners targeted by `audience` enum('everyone','visitors','members','pro','not_pro','groups') — note `pro`/`not_pro` as first-class audience segments, i.e. announcements can specifically target subscribers vs. non-subscribers |
| `notifications` | — | Push/admin notification broadcast tool |
| `newsletter` | — | Bulk email tool |
| `merits` | categories (+edit/add) | Free/core, per `monetization-wallet.md` §4 |
| `sitemap` | — | Sitemap regeneration controls (ties to `sitemaps` table) |
| `pwa` | — | Progressive Web App manifest/icon settings |
| `apis` | — | API key management |
| `apps` | — | Mobile app build/config settings |
| `updates` | — | The self-update system; also the forced-redirect target when `updates_db_pending()` is true |
| `license` | — | License status screen; see §5 |

## 3. Dashboard (`includes/functions-dashboard.php`, read in full)

`admin_dashboard($refresh)` (`:20-178`) is the entry point rendered at `admin.php` view `''`.

- **Moderators get a reduced dashboard**: `admin_dashboard_moderator()` (`:431-443`) — just post/comment/page/group/event counts, no revenue data, no widgets — gated by `!$user->_is_admin` at the very top of `admin_dashboard()` (`:24-33`).
- **Admin dashboard composition**: `admin_dashboard_core()` (12-month users/posts growth series + totals, `:402-423`), `admin_dashboard_live()` (real-time counters: total/pending/not-activated/banned/online users + pending-posts count, computed fresh on every load, not cached — `:380-393`), `admin_dashboard_audience()` (gender/country/session-platform breakdowns, `:451-505`), four **premium widgets** (`revenue`, `packages`, `ads`, `orders`) and a **modules** panel (one tile per optional vertical: blogs, market, offers, jobs, courses, forums, movies, games, stories, dating, funding).
- **Caching**: `admin_dashboard_cache()` (`:217-239`) uses Redis if available (`cache_remember`, 600s TTL, keyed by a signature that includes the latest month + current language) else falls back to a file-based cache (`system_cache_remember`) — i.e. the dashboard is designed to tolerate Redis being absent, a useful resilience pattern. A `refresh=` query param (only honored for admins, verified via `hash_equals()` against the session secret, `admin.php:50`) force-invalidates the cache and self-redirects to drop the query param afterward.
- **The licence gate reaches into the dashboard too**: `admin_dashboard_gate()` (`:250-285`) is the shared helper behind every premium widget/module tile. It returns one of three states: `locked` (no monetization entitlement at all), `missing` (entitled but the module files aren't installed — same `licence_module_installed()` check as everywhere else), or `disabled` (licensed and installed, but the specific `$system['{x}_enabled']` toggle is off — links straight to the relevant settings tab via a `?goto=` query param). Only when state is `ok` does the widget call its real data builder; otherwise `admin_dashboard_sample()` (`:594-645`) fabricates plausible-looking placeholder numbers so the UI never looks broken on an unlicensed/disabled install — revenue ~$38k/year, 248 package subscribers, 24 active ad campaigns, 1,340 orders, etc. **These numbers are hardcoded fixtures, not real data** — worth flagging prominently in any sales/demo context and definitely not something to carry into the Laravel rebuild as-is (prefer an explicit "Sample data" watermark if a similar locked-preview UX is wanted).
- **`admin_dashboard_widget()`** (`:299-313`) adds one more layer: even if the licence gate says `ok`, it re-checks `function_exists($builder)` — because the actual data-builder functions (`admin_dashboard_revenue`, `admin_dashboard_packages`, `admin_dashboard_ads`) are **also** part of the licensed module and not defined in this checkout (only `admin_dashboard_orders()` is core-defined here, since it queries the free/core `orders` table — confirmed at `:514-527`). So even with a valid license *file*, if the module *files* haven't been downloaded yet, the widget still falls back to sample data via the `missing` state.
- **Charts**: the function assembles ~9 ApexCharts-shaped series (`admin-chart-spark-users/posts/earnings`, `admin-chart-growth`, `admin-chart-revenue`, `admin-chart-gender`, `admin-chart-platforms`, `admin-chart-orders`, `admin-chart-packages`, `admin-chart-campaigns`) into one array, then `admin_dashboard_json()` (`:654-664`) serializes just the chart data (plus currency symbol/direction) to a dedicated JSON blob for the frontend JS to render — i.e. Smarty renders the page shell server-side, then a JS chart library re-hydrates from this JSON rather than Smarty building chart markup directly.
- **Cronjob health**: shown inline on the dashboard (`admin.php:56-61`, admins only) via `cronjob_status()`/`cronjob_status_message()` from `includes/functions-cronjob.php` (not read in this pass) — surfaces whether the system cron (`cronjob.php` at the project root) has run recently, important operationally since background jobs (points reset, sitemap generation, subscription renewal checks) likely depend on it.

## 4. Licensing/entitlement system as it touches the admin panel

See `monetization-wallet.md` §0 for the full mechanism (`licence_load_payload()`, `licence_has_entitlement()`, `licence_module_installed()`, `licence_module_paths()`). Admin-panel-specific pieces:

- `license` view (`admin.php:5332-5410+`) is the self-service license screen: shows masked key (`licence_mask_key()`), live-revalidates against the licensing API on every load for non-demo installs (`get_licence_key(LICENCE_KEY, 'admin')`), distinguishes `missing`/`valid`/`expired`/`invalid`/`unreachable` states, and **degrades gracefully on an unreachable license server** by keeping the last verified payload rather than locking the admin out (`:3378-3384` equivalent logic — "License server unreachable; showing last verified payload").
- The payload itself (once fetched) carries `source`, `license_type`, `domain` (domain-locking), `issued_at`/`expires_at`/`support_expires_at`, `billing_cycle`, an `entitlements` map (currently just `monetization`), and a `modules` list (each with `slug`/`version`/`available`) — i.e. the license server is designed to support **more entitlements/modules than just monetization** in the future, even though monetization is the only one wired up today.
- `licence_admin_lock()` (referenced throughout, not read line-by-line in this pass) is the shared helper that produces the `{title, text, url}` triple shown wherever a feature is locked — used consistently across the dashboard gate and the `admin.php:3100-3116` monetization placeholder, so at least the *locked-state UX* is centralized even though the *permission-check* code is not.

## 5. Laravel equivalent

1. **Replace the monolithic `$_GET['view']` switch with real resource routing.** Every top-level section above maps cleanly to a Laravel resource controller (`UsersController`, `PagesController`, `SpamController`, …) with route-model binding replacing the repeated `if (!isset($_GET['id']) || !is_numeric($_GET['id'])) _error(404)` guards seen throughout (e.g. `admin.php:3443-3445`). A **Filament** (or Nova) admin panel would give this for free: resource CRUD, nested relation managers (for the `categories`/`edit_category`/`add_category` pattern repeated ~15 times verbatim across blogs/offers/jobs/courses/forums/movies/games/market/developers/reports), and policy-based authorization out of the box — directly solving the "every case re-checks `mods_{x}_permission` inline" problem in §1 by centralizing it in Laravel policies/gates instead.
2. **Centralize moderator permissions as policies**, not ~20 flat `mods_*_permission` system settings checked ad hoc. Define one `ModeratorPolicy` (or per-resource policies) consulted by middleware, so adding a new admin section can never forget the check the way a hand-written switch can.
3. **Dashboard**: keep the two-tier cache idea (Redis-first, file fallback) — it's a genuinely good resilience pattern — but implement via Laravel's own `Cache` facade with a tagged-cache strategy, and replace the hand-assembled chart-JSON blob with a dedicated API endpoint/Livewire component per widget so each chart can refresh independently instead of one monolithic dashboard payload.
4. **Never ship fabricated "sample" numbers indistinguishable from real data** (§3's `admin_dashboard_sample()`). If a similar "preview the Pro dashboard" UX is wanted, render it behind an explicit `Locked`/`Upgrade` overlay component with a visible "sample data" label, not plausible-looking fake totals.
5. **Licensing**: if a similar core/paid-module split is desired for a multi-tenant SaaS, use Laravel's own package discovery + a signed license payload (JWT, verified server-side, cached with a short-lived "last known good" fallback exactly like Sngine's unreachable-server handling) rather than a filesystem-presence check (`licence_module_missing_files()`) — the file-manifest approach is fragile (a partially-downloaded or partially-deleted module silently degrades features one file at a time) and should become an explicit module-registry table instead.
6. **Forced-migration gate** (`updates_db_pending()` redirect, §1 step 5) is a good idea worth keeping: block the admin panel (except the migration-runner screen itself) whenever `php artisan migrate:status` reports pending migrations, surfaced via middleware rather than a repeated inline check.
