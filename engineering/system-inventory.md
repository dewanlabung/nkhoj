# Sngine — System Inventory

## Verified from
- `sngine/includes/sys_ver.php` (product name/version/API version)
- `sngine/composer.json` (full file, 43 lines)
- `sngine/package.json` (full file, 48 lines)
- `sngine/includes/config-example.php` (config surface)
- `sngine/docker/php/dockerfile` (PHP runtime target)
- Top-level directory listing of `sngine/sngine` (`ls -la`) plus targeted listings of `includes/`, `apis/php/`,
  `content/`, `modules/`, `sockets/`, `docker/`

## 1. Product identity

| Field | Value | Source |
|---|---|---|
| Product name | Sngine | `includes/sys_ver.php:4` (`SYS_NAME`) |
| Product version | 5.1 | `includes/sys_ver.php:7` (`SYS_VER`) |
| API version constant | 1.0 | `includes/sys_ver.php:10` (`API_VER`) — not used as a URL path version, see `sns-docs/api/rest-api-overview.md` |
| Architecture | Procedural, flat-file PHP; no MVC framework; Smarty templating; trait-composed `User` god object | `sns-docs/architecture/overview.md` |
| Declared PHP runtime (Docker reference deploy) | `php:8.5-fpm` base image | `docker/php/dockerfile:1` |
| Composer-declared PHP floor (observed in lockfile) | `^8.1` on multiple packages (e.g. `composer.lock:81`, `:129`) | `composer.lock` |
| Config surface | `DB_NAME/DB_USER/DB_PASSWORD/DB_HOST/DB_PORT`, `SYS_URL`, `URL_CHECK`, `DEFAULT_LOCALE`, `DEBUGGING`, `LICENCE_KEY` | `includes/config-example.php:1-54` |
| Licensing model | Per-domain signed licence payload + per-module entitlements (e.g. `monetization`) verified at every boot via `licence_load_payload()`/`licence_has_entitlement()` | `includes/functions.php:145-1360`, `bootstrap.php:88-94` |

## 2. Composer dependencies (`composer.json`)

| Package | Constraint | One-line purpose |
|---|---|---|
| `smarty/smarty` | `^5.5` | Template engine rendering every page/theme. |
| `gettext/gettext` | `^5.7` | i18n/translation file (PO/MO-style) handling. |
| `ezyang/htmlpurifier` | `^4.18` | Sanitizes user-submitted HTML (rich text posts/comments) against XSS. |
| `mobiledetect/mobiledetectlib` | `^4.8` | Detects mobile/tablet devices server-side to adjust UI (e.g. sidebar friends list). |
| `hybridauth/hybridauth` | `^3.12` | Social login (OAuth) abstraction — Facebook/Google/etc. "Connect" accounts. |
| `google/recaptcha` | `^1.3` | Google reCAPTCHA server-side verification for forms. |
| `phpmailer/phpmailer` | `^7.4` | Outbound transactional email (activation, notifications, password reset). |
| `sonata-project/google-authenticator` | `^2.3` | TOTP two-factor authentication codes. |
| `twilio/sdk` | `^8.7` | SMS delivery (phone activation, SMS-based 2FA/notifications). |
| `taylanunutmaz/agora-token-builder` | `^1.1` | Token generation for Agora (live audio/video streaming). |
| `claviska/simpleimage` | `^4.2` | Image manipulation (resize/crop/watermark) for uploads. |
| `stripe/stripe-php` | `^17.5` | Stripe payment gateway integration (monetization module). |
| `aws/aws-sdk-php` | `^3.356` | AWS integration — S3 object storage (and potentially SES/other AWS services). |
| `nicolab/php-ftp-client` | `^2.0` | FTP-based remote storage/backup option. |
| `google/cloud-storage` | `^1.48` | Google Cloud Storage object-storage backend option. |
| `2checkout/2checkout-php` | `^0.4.0` | 2Checkout payment gateway integration. |
| `embed/embed` | `^4.4` | Rich link/oEmbed preview extraction for shared URLs. |
| `authorizenet/authorizenet` | `^2.0` | Authorize.Net payment gateway integration. |
| `verotel/flexpay-php-client` | `^5.1` | Verotel/FlexPay payment gateway (adult/subscription billing). |
| `symfony/yaml` | `^7.3` | YAML parsing (likely config/manifest files, e.g. plugin or theme metadata). |
| `fakerphp/faker` | `^1.24` | Fake data generation — seeding/demo content, dev/test tooling. |
| `agence104/livekit-server-sdk` | `^1.3` | LiveKit server SDK — WebRTC live streaming/video rooms. |
| `workerman/phpsocket.io` | `^2.2` | PHP-based Socket.IO-compatible realtime server (alternative to the Node realtime server under `sockets/node`). |
| `shift4/shift4-php` | `^4.0` | Shift4 payment gateway integration. |
| `cashfree/cashfree-pg` | `4.3.10` | Cashfree payment gateway integration (India-focused). |
| `openai-php/client` | `^0.19.1` | OpenAI API client — AI content/image generation features (`functions-ai.php`). |
| `firebase/php-jwt` | `^7.0` | JWT encode/decode — used by the API's `x-auth-token` mechanism (`class-user.php:179`). |
| `phpseclib/phpseclib` | `^3.0` | Pure-PHP cryptography (SSH/crypto primitives) — likely supports licence signature verification or secure transport fallbacks. |
| `iyzico/iyzipay-php` | `^2.0` | Iyzico payment gateway integration (Turkey-focused). |
| `predis/predis` | `^3.6` | Redis client — caching layer (`functions-cache.php`) and possibly session/queue backing. |
| `chillerlan/php-qrcode` | `^5` | QR code generation engine, wrapped by `includes/class-qrcode.php` for app-download/share QR codes. |
| `composer/ca-bundle` | `^1.5` | CA certificate bundle for outbound HTTPS/cURL calls (`curl_set_ca_bundle()`, `functions.php:116`). |
| `anthropic-ai/sdk` | `^1.14` | Anthropic (Claude) API client — AI content generation features alongside OpenAI. |

Composer `config.allow-plugins.php-http/discovery: true` (`composer.json:38-40`) permits the HTTPlug discovery
plugin to auto-select an HTTP client implementation for packages that need one (several payment SDKs pull this in
transitively).

## 3. NPM dependencies (`package.json`)

Build tooling: Vite 8 + Tailwind CSS 4, building three themes (`nova`, `caelus`, `terminal`) from a `.dev/themes/`
source tree and syncing compiled output into `content/themes/<name>/` via `rsync` (`package.json:11-12`,
excluding `src/`, `sys_verif.php`, and `templates_compiled/*` from the sync — i.e. the licence-grant file and
Smarty's compiled-template cache are per-deployment, not part of the build artifact). A custom `build:emojis`
script (`build.emojis.mjs`) runs before every dev/build command, generating an emoji asset set from
`emojibase-data`.

| Dependency | Version | One-line purpose |
|---|---|---|
| `@heroui/styles` | `^3.2.5` | HeroUI design-system base styles used by the current theme(s). |
| `@yaireo/tagify` | `^4.33.2` | Tag-input UI widget (e.g. hashtags, categories, mentions). |
| `apexcharts` | `^7.1.0` | Charting library for admin dashboard analytics/insights. |
| `autosize` | `^6.0.1` | Auto-growing `<textarea>` behavior for post/comment composers. |
| `datatables.net` | `^3.1.2` | Admin-panel data tables (sorting/paging/search) for list views (users, posts, etc.). |
| `flyonui` | `^2.4.1` | Tailwind-based UI component library backing the theme's interactive components. |
| `hls.js` | `^1.7.3` | HLS adaptive video streaming playback (live/VOD video). |
| `jquery` | `^4.0.0` | Legacy/ongoing DOM manipulation and AJAX library underpinning most front-end interactivity. |
| `moment` | `^2.30.1` | Date/time formatting and manipulation on the client. |
| `mustache` | `^4.2.0` | Lightweight client-side templating (likely for dynamically rendered partials, e.g. live comment/notification inserts). |
| `plyr` | `^3.8.4` | Accessible HTML5 media player UI for video/audio posts. |
| `quill` | `^2.0.3` | Rich-text editor (post/comment composer). |
| `quill-mention` | `^6.1.1` | `@mention` autocomplete plugin for the Quill editor. |
| `rcrop` | `github:zamblek/rcrop` | Image cropping widget (profile/cover photo upload) — first-party fork by the vendor's own GitHub handle. |
| `sortablejs` | `^1.15.7` | Drag-and-drop list reordering (e.g. photo albums, admin ordering). |
| `tinymce` | `^7.6.1` | Full WYSIWYG rich-text editor (likely blogs/pages long-form content). |
| `tinymce-i18n` | `^25.2.3` | Localized language packs for TinyMCE. |
| `vanilla-cookieconsent` | `^3.1.0` | Cookie-consent banner (GDPR/privacy compliance UI). |
| `web-audio-recorder-js` | `^0.0.2` | Client-side audio recording (voice messages/posts). |

Dev dependencies:

| Dependency | Version | One-line purpose |
|---|---|---|
| `@iconify-json/simple-icons`, `@iconify-json/solar`, `@iconify-json/tabler` | various | Icon set data consumed at build time by the Tailwind Iconify plugin. |
| `@iconify/tailwind4` | `^1.2.3` | Tailwind 4 plugin exposing Iconify icon sets as utility classes. |
| `@tailwindcss/vite` | `^4.3.3` | Official Vite integration for Tailwind CSS 4. |
| `emojibase-data` | `17.0.0` | Source emoji dataset consumed by the custom `build:emojis` script. |
| `postcss-prefix-selector` | `^2.2.1` | PostCSS plugin to namespace/prefix CSS selectors (likely to isolate theme or plugin styles). |
| `tailwindcss` | `^4.3.3` | Utility-first CSS framework powering the theme styling. |
| `vite` | `^8.2.2` | Front-end build tool/dev server for all three themes. |

## 4. Directory map (`sngine/sngine`, top level)

| Path | Description |
|---|---|
| `.htaccess` | Apache rewrite/security rules (parallel to the Nginx config under `docker/`, for non-Docker/Apache hosting). |
| `Apps`, `Docs`, `Extras`, `Script`, `Updates` | Sibling folders at the *workspace* level (outside `sngine/sngine` proper) holding mobile app source, documentation, extras and update packages for the product — not part of the running web app tree. |
| `admin.php` | Monolithic admin-panel controller (~5,400 lines); see `sns-docs/architecture/request-routing.md`. |
| `ads.php` | User-facing ad-campaign management page. |
| `api.php` | Legacy/alternate OAuth-style third-party developer-app API; see `sns-docs/api/rest-api-overview.md` §8. |
| `apis/` | The REST API (`apis/php/`) used by mobile apps; see `sns-docs/api/rest-api-overview.md`. |
| `birthdays.php`, `blogs.php`, `courses.php`, `dating.php`, `downloads.php`, `events.php`, `forums.php`, `funding.php`, `games.php`, `group.php`, `groups.php`, `jobs.php`, `live.php`, `market.php`, `merits.php`, `messages.php`, `movies.php`, `offers.php`, `page.php`, `pages.php`, `people.php`, `photo.php`, `post.php`, `profile.php`, `reels.php`, `search.php`, `wallet.php`, `watch.php`, etc. | One root-level "controller" script per feature module (social graph, content types, commerce modules) — each self-contained, each following the bootstrap→view-switch→render pattern described in `sns-docs/architecture/bootstrap-lifecycle.md`. |
| `bootloader.php` | Web-page-only session/UX bootstrap layer, built on top of `bootstrap.php`. |
| `bootstrap.php` | The application kernel: config, DB, settings, session, licence, Smarty, user, plugins, access gates. |
| `ccbill_status.php`, `payment_status.php` | Payment-provider callback/status landing pages. |
| `changelog.txt` | Vendor-maintained version history. |
| `composer.json` / `composer.lock` | PHP dependency manifest/lockfile (§2 above). |
| `content/` | Mutable runtime data: `themes/` (Smarty templates + compiled cache + built assets), `plugins/` (installed plugins, each gated by a signed per-domain `sys_verif.php`), `uploads/`, `cache/`, `backups/`, `languages/`. |
| `countries.php`, `country-flags-admin.php` | Country reference data page / admin hook for the bundled Country Flags plugin. |
| `cronjob.php` | Scheduled-task entry point (periodic maintenance, notifications, licence refresh, etc.), run via server cron. |
| `developers.php` | Third-party developer-app registration UI; see `sns-docs/api/rest-api-overview.md` §8. |
| `directory.php`, `sitemap.php` | SEO/discovery pages: user/content directory listing, XML sitemap + robots.txt + llms.txt generation. |
| `docker/` | Reference Docker Compose deployment (Nginx, PHP-FPM, MySQL, Redis, phpMyAdmin); see `sns-docs/deployment/docker-setup.md`. |
| `embed.php`, `files.php`, `share.php` | Small utility endpoints: oEmbed-style post embedding, file serving, social share landing. |
| `get_app.php` | App-store redirect / QR landing page for mobile app downloads. |
| `includes/` | Core PHP library: function modules, OOP helpers, config, traits, DB-update scripts, legacy AJAX endpoints, module-name i18n map (§5 below). |
| `index.php` | Newsfeed home page controller (public landing or authenticated feed depending on login state). |
| `install.php` | One-shot installation wizard (writes `includes/config.php`, provisions schema). |
| `manifest.php` | Web app manifest (PWA) endpoint. |
| `moderator.php` | Moderator-only control panel (smaller, shares permission plumbing with `admin.php`). |
| `modules/` | Auxiliary root-level controllers reached via Nginx rewrite: `sign.php`, `connect.php`, `activation.php`, `started.php`, `static.php`, `contact.php`. |
| `node_modules/` | Installed NPM packages for the front-end build (not part of the deployed PHP runtime). |
| `notifications.php` | Notifications list page. |
| `package.json` / `package-lock.json` | Front-end build dependency manifest/lockfile (§3 above). |
| `packages.php` | Subscription-package purchase/upgrade page (monetization module). |
| `plugins.php` | Public-facing router for plugin-contributed pages (`/plugins/<slug>/...`). |
| `settings.php` | End-user account settings (large nested-view controller, same pattern as `admin.php` but user-scoped). |
| `sockets/` | Real-time servers: `node/` and `php/` implementations backing chat/notifications/live (see `sns-docs/deployment/docker-setup.md` §3). |
| `support.php` | Help-desk / support-ticket pages. |
| `sw.js`, `OneSignalSDKWorker.js`, `OneSignalSDKUpdaterWorker.js` | Service workers: PWA offline support and OneSignal web-push notification delivery. |
| `vendor/` | Composer-installed PHP dependencies (§2 above). |

## 5. `includes/` subdirectory map

| Path | Description |
|---|---|
| `functions.php` | Core free-function library (~4,400 lines): security/escaping, licensing, QR codes, app-store links, pagination helpers, geo/distance, auth gates (`user_access`, `admin_access`), censorship filter, i18n `__()`, IP/user-agent parsing, URL/media parsing, misc formatting. |
| `functions-ai.php` | AI provider integration helpers (OpenAI/Anthropic-backed content/image generation, per `admin.php`'s `ai_providers()`/`ai_provider()` usage). |
| `functions-cache.php` | Caching layer helpers (Redis-backed, per `predis/predis` dependency). |
| `functions-cronjob.php` | Scheduled-task status/orchestration helpers consumed by `cronjob.php` and the admin dashboard's cronjob-health widget. |
| `functions-dashboard.php` | Admin dashboard data aggregation (`admin_dashboard()`, `admin_dashboard_json()`). |
| `functions-design.php` | Theme/design customization helpers. |
| `functions-errors.php` | The `_error()` family rendering user-facing error pages. |
| `functions-ffmpeg.php` | Video/audio transcoding helpers via FFmpeg. |
| `functions-images.php` | Image-processing helpers (layout presets, thumbnailing) beyond the `Image` class. |
| `functions-messaging.php` | Private messaging/chat support functions. |
| `functions-payments.php` | **Licensed add-on**: payment-gateway glue (optional file — loaded only `if is_file()`, confirming it ships as part of the paid monetization module). |
| `functions-plugins.php` | The entire plugin system: hook registry (`add_action`/`add_filter`/`do_action`/`apply_filters`), plugin discovery/boot/upgrade/licensing (`plugins_load`, `plugin_boot`, `plugin_include`, `plugin_licensed`). |
| `functions-push.php` | Push-notification delivery (OneSignal web push, mobile push). |
| `functions-sockets.php` | Realtime/Socket.IO server integration helpers. |
| `functions-spam.php` | Spam/rate-limit detection and restriction logic. |
| `functions-storage.php` | Pluggable storage backend abstraction (local disk / S3 / GCS / FTP, matching the AWS/Google Cloud/FTP Composer dependencies). |
| `functions-system.php` | System bootstrapping helpers: `init_system()`, `init_db_connection()`, `init_system_session()`, `init_system_datetime()`, `init_smarty()`. |
| `functions-updates.php` | Self-update / DB-migration maintenance-mode logic (`updates_maintenance_check`, `updates_db_pending`, `updates_maintenance_page`). |
| `class-user.php` | The `User` god object — composes ~60 traits from `includes/traits/`; see `sns-docs/architecture/overview.md` §1. |
| `class-pager.php` | Pagination UI/SQL-limit helper class, including viewer-selectable page sizes and cookie persistence. |
| `class-image.php` | Image loading/validation/normalization (GD + Imagick, HEIC/HEIF conversion, remote-URL fetch with SSRF-conscious `curl_public_url()` checks). |
| `class-qrcode.php` | Custom-styled QR code renderers (SVG/PNG) built on `chillerlan/php-qrcode`. |
| `config-example.php` / `config.php` | Installation configuration template / actual generated config (DB, URL, licence key, debug flag). |
| `exceptions.php` | Typed exception hierarchy mapped to HTTP status codes, used across traits and the REST API's global exception handler. |
| `sys_ver.php` | Product/version/API-version constants. |
| `traits/` | ~60 individual feature-domain trait files composed into `User` (posts, groups, pages, events, dating, wallet, chat, forums, courses, jobs, market, etc.) — see `sns-docs/architecture/overview.md` §1 for the full list. |
| `updates/` | Container for versioned DB-migration scripts run by the self-update system (empty but for `index.html` in this checkout — migrations are presumably delivered via downloaded update packages, not committed to this tree). |
| `ajax/` | Legacy synchronous AJAX endpoint scripts (including the plugin AJAX dispatcher referenced in `content/plugins/_dev/SYSTEM-FLOW.md`). |
| `assets/` | Shared static assets used by `includes/`-level pages. |
| `module-names.json` | Per-install feature-naming/i18n override map (lets an operator rename "Pages"→something else sitewide) plus a curated string list feeding the translation-extraction tooling. |
| `php.ini` | Bundled PHP runtime settings reference. |
| `public.pem` | Public key used to verify the signed licence payload (`licence_validate_integrity()`) and plugin `sys_verif.php` grants. |

## What could be improved
- No `engine`/`php` constraint is declared directly in `composer.json` itself (only transitively via dependency
  constraints in the lockfile) — a rewrite's `composer.json` should pin an explicit PHP version floor rather than
  relying on transitive inference.
- The product mixes three different payment-SDK integration styles (Stripe, 2Checkout, Authorize.Net, Verotel,
  Shift4, Cashfree, Iyzico — seven gateways) directly as Composer dependencies with presumably seven
  largely-duplicated glue-code paths in `functions-payments.php`; consolidating behind one payment abstraction
  is a clear rewrite opportunity.
- `includes/updates/` being empty in this checkout (only `index.html`) means the actual migration history for
  already-deployed installs is **not visible in this codebase slice** — flagged as an open question for Phase 6
  (see the coordinator's required report) rather than a confirmed finding.

## How this maps to a Laravel rewrite
- Composer payment SDKs → kept as-is where a Laravel package doesn't already wrap them better, but unified behind
  one internal `PaymentGatewayInterface` with one implementation per provider, resolved via config instead of
  scattered `$system['<gateway>_enabled']` flags.
- `predis/predis` → Laravel's native Redis integration (`REDIS_CLIENT=predis` or `phpredis`), reusing the same
  underlying extension/library without custom glue.
- `firebase/php-jwt` → superseded by Laravel Sanctum/Passport's own token issuance, unless a stateless JWT mode
  is specifically wanted.
- `chillerlan/php-qrcode`, `claviska/simpleimage`, `embed/embed`, `phpmailer/phpmailer`, `twilio/sdk`,
  `hybridauth/hybridauth`, `aws/aws-sdk-php`, `google/cloud-storage`, `openai-php/client`, `anthropic-ai/sdk` are
  all framework-agnostic and can be reused directly in the Laravel app (Laravel's own `Mail`/`Notification`/
  `Storage` facades can wrap several of them — e.g. `Storage` disks for AWS S3/GCS instead of calling the SDKs
  directly).
- Front-end stack (Vite + Tailwind 4 + jQuery/Quill/TinyMCE/etc.) is largely framework-agnostic and can be
  ported into Laravel's own Vite integration (`laravel-vite-plugin`) with minimal change to the asset libraries
  themselves; the theme-switching mechanism becomes a Laravel view-namespace or multi-theme package instead of
  the current `rsync`-to-`content/themes/<name>` build step.
