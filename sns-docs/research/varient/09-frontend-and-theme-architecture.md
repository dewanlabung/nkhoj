# Varient — Frontend & Theme Architecture

Scope: `app/Views` structure, the theme system, admin-vs-public view separation, and the widget rendering model. Varient is licensed commercial software (CodeCanyon #21035226) — described in prose with short illustrative snippets only, never reproduced verbatim at length.

Note on path: the product's own folder in this workspace is at `varient/` (app/, assets/, documentation/ directly under it) — the originally-expected `varient_v2.4.3/Upload/` path no longer exists on disk; all citations below are relative to `varient/`.

---

## A. View tree shape

**VERIFIED.** `app/Views` splits three ways: `admin/` (one subfolder per admin feature area — `post/`, `category/`, `gallery/`, `poll/`, `tag/`, `widget/`, `rss/`, `newsletter/`, `reward/`, `author-earnings/`, `page/`, `font/`, `language/`, `navigation/`, `users/`, `settings/`, `file-manager/`), `themes/` (public-facing, one subfolder per installed theme — `magazine/`, `news/`, `classic/`), and `common/`/`email/`/`errors/` for shared partials, transactional email templates, and CI4's default error pages. This is plain CodeIgniter 4 view convention — no Blade-equivalent component system, no view composers; each `.php` view is included directly via `$this->load->view(...)`-style CI4 helpers and receives its data as an associative array passed from the controller.

## B. The theme system

**VERIFIED.** `themes` is a real DB table (`install/sql/install_varient.sql:1886-1904`) seeded with three rows: `magazine` (theme_folder `magazine`, active by default), `news` (theme_folder `magazine` — i.e. the "News" theme *reuses* the Magazine theme's view folder with different `theme_color`/`block_color`/`mega_menu_color` values, not its own view tree), and `classic` (its own `classic/` folder). So "theme" in Varient is only partly a view-tree swap — for two of the three shipped themes it's actually a **color/branding preset layered on one shared view tree**, and only `classic/` is a genuinely distinct template set. `assets/themes/` holds the matching CSS/JS per theme folder. Switching a theme at runtime is an admin-settings write (`is_active` flag on the `themes` row) read once per request to decide which `themes/<folder>/` view subtree the controller loads from.

- REUSABLE ENGINEERING CONCEPT worth separating from the above: *visual* theming (colors) and *structural* theming (actual template differences) are different axes. Varient conflates them by giving "News" its own `themes` row despite no distinct view folder. For nkhoj, if a similar "pick a look" admin setting is ever wanted, it's cleaner to keep color/brand presets (CSS custom properties, already how nkhoj's own Tailwind setup works) entirely separate from any actual alternate Blade layout, rather than implying every preset is a structural theme.
- Light/dark mode (`general_settings.theme_mode`, `install/sql/install_varient.sql:265-398` column list) is a separate, simpler boolean-ish setting independent of the three `themes` rows — i.e. dark mode is a CSS class toggle on top of whichever theme is active, not a fourth theme.

## C. Admin vs. public separation

**VERIFIED.** `BaseController.php` and `BaseAdminController.php` are two separate base controllers (not one controller with a role check) — every admin-area controller extends `BaseAdminController`, which centralizes the role/permission gate (via a `hasPermission()`-style helper referenced throughout `AdminController.php`/`PostAdminModel.php`, e.g. `app/Models/CommonModel.php:94`'s `hasPermission('comments_contact')` check) rather than each admin method repeating an inline role check. This mirrors nkhoj's own `BaseAdminController`-style convention — a reasonable, independently-arrived-at pattern on both sides, not something unique to copy.

## D. Widgets

**VERIFIED.** `widgets` (`install/sql/install_varient.sql:1960-1978`) is a single flat table: `title`, `content` (nullable — populated only for `is_custom = 1` free-text/HTML widgets), `type` (a string key like `popular-posts`, `follow-us` for the handful of *built-in* widget renderers), `widget_order`, `visibility`, and `display_category_id` (nullable — lets a widget be scoped to one category's pages instead of sitewide). The seed data (lines 1977+) ships `follow-us` and `popular-posts` as the first two rows; the vendor docs additionally list Recommended Posts, Random Posts Slider, Tags, and Voting Poll as other built-in `type` values. Rendering is presumably a `switch`/lookup on `type` inside a shared widget-rendering partial (not traced line-by-line here, out of this file's budget) that calls the matching query (e.g. "popular posts" → `posts` ordered by `pageviews`) for built-in types, or just echoes `content` for custom ones.

- This is a materially simpler model than nkhoj's `Widget.php` (`app/Models/Core/Widget.php`), which already has typed widgets (`types()`), position slots (`positions()`), color presets, cached trending calculation with a time-decay window (`resolveTrendingNow()`, `topicTrendingScores()` — both `Cache::remember`-backed, `app/Models/Core/Widget.php:126,270`), and category-grid-tile resolution. **nkhoj's widget system is already more capable than Varient's** — nothing to port in this direction; the gap, if any, is on the *admin UI* for arranging/configuring widgets, not the underlying model.

## E. Post list/card partials

**VERIFIED.** Each theme ships multiple sizes of the same post-card partial: `_post_item.php`, `_post_item_mid.php`, `_post_item_small.php`, `_post_item_horizontal.php` (classic theme only). This is a plain "pick the right partial for the slot" convention, not a reusable Blade component with size props — every size variant is its own file with duplicated markup. nkhoj's `resources/views/blog/_post-card.blade.php` is a single parameterized Blade component instead, which is the better pattern already; no change indicated here.
