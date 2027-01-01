# Sngine 5.1 — Request Routing

## Verified from
- `sngine/docker/nginx/conf.d/default.conf` (full rewrite map, lines 1-332)
- `sngine/admin.php` (lines 1-150 read directly; full `case`/`switch` structure enumerated via grep, 280 `case`
  labels across two switch levels — corrected 2026-12-29 from an earlier overstated ~450 after independent
  re-verification; see `sns-docs/research/sngine-documentation-verification-report.md`)
- `sngine/index.php`, `sngine/developers.php`, `sngine/api.php` (full files)
- `sngine/apis/php/index.php`, `sngine/apis/php/routes/core.php`, `sngine/apis/php/routes/modules.php`
- `sngine/apis/php/libs/Express.php` (Router class header, lines 1-150)
- `sngine/apis/php/modules/auth/router.php`, `sngine/apis/php/modules/auth/controller.php`

## 1. The web app: Nginx *is* the router

There is no PHP routing layer for the HTML site. `docker/nginx/conf.d/default.conf` contains one large
`location /` block (lines 87-330) of `rewrite ^/pattern$ /script.php?query last;` directives that translate clean
URLs into a target script + `$_GET` parameters. Examples:

```
rewrite ^/groups/([^/]+)/?$                      /group.php?username=$1 last;
rewrite ^/groups/([^/]+)/([^/]+)/?$              /group.php?username=$1&view=$2 last;
rewrite ^/groups/([^/]+)/([^/]+)/([^/]+)/?$      /group.php?username=$1&view=$2&id=$3 last;
rewrite ^/admincp/([^/]+)/([^/]+)/?$             /admin.php?view=$1&sub_view=$2 last;
rewrite ^/([^/]+)/?$                             /profile.php?username=$1 last;   # catch-all
```
(`default.conf:182-184`, `:319`, `:328`)

Important consequences:
- **The last rule is a catch-all**: any single path segment not matched by an earlier, more specific rule
  (`default.conf:328`) is treated as a username and routed to `profile.php`. This means route precedence is
  entirely order-dependent inside one Nginx file — a subtle, easy-to-break coupling between deployment config and
  application behavior.
- Adding a new "page" or changing its URL shape requires editing **both** the Nginx config and the PHP script that
  reads the resulting `$_GET` keys — there is no single source of truth for the URL schema.
- A few scripts are reached directly without a rewrite (e.g. `api.php` is still exposed at `/api/$1` via
  `rewrite ^/api/([^/]+)/?$ /api.php?do=$1 last;`, `default.conf:303`).
- Static-file protections are also encoded here, not in PHP: `content/uploads`, `content/backups`,
  `content/cache`, and `content/plugins` all have dedicated `location` blocks denying script execution or
  restricting to a safelist of static extensions (`default.conf:43-74`) — a defense-in-depth measure against
  uploaded-file RCE that a Laravel rewrite must reproduce (Laravel's `public/` + disk-based storage already does
  this by construction, since uploads aren't inside the webroot's executable PHP tree).

## 2. Page-script-level "sub-routing" via `$_GET['view']`

Once Nginx hands a request to e.g. `group.php?username=x&view=about`, the PHP script itself does the second
routing step with a plain `switch ($_GET['view'])`. This is the uniform pattern across all ~45 root-level page
scripts. `developers.php` is a representative, small example (full file read):

```php
switch ($_GET['view']) {
  case '':      /* index */ break;
  case 'apps':  /* my apps list */ break;
  case 'new':   /* create app form */ break;
  case 'edit':  /* edit app form, with an ownership check */ break;
  case 'share': /* share-plugin info page */ break;
  default: _error(404); break;
}
```
(`developers.php:21-121`)

Each `case` typically: (a) calls `user_access()` or checks a feature flag, (b) calls `_error(404)` if the feature
is disabled, (c) sets the page title via `page_header()`, (d) fetches data through `$user->*` trait methods, and
(e) assigns it to Smarty. The function always ends with `page_footer($templateBaseName)`.

## 3. `admin.php` — the control-panel dispatcher

`admin.php` (256 KB, one file) is the entire admin backend. Its dispatch shape is a **two-level nested switch**:

```php
switch ($_GET['view']) {       // top-level section, e.g. 'users', 'posts', 'settings', 'plugins', 'themes'
  case 'settings':
    switch ($_GET['sub_view']) {  // sub-section inside that admin area, e.g. 'ai', 'security', 'redis'
      case 'ai': /* ... */ break;
      ...
    }
    break;
  case 'users':
    switch ($_GET['sub_view']) {   // e.g. '', 'admins', 'moderators', 'online', 'banned', 'edit', 'add'
      ...
    }
    break;
  ...
}
```
(outer switch starts `admin.php:41`; confirmed section headers via grep include `settings`, `plugins`, `plugin`,
`themes`, `design`, `languages`, `countries`, `currencies`, `genders`, `users`, `users_groups`,
`permissions_groups`, `posts`, `pages`, `groups`, `events`, `blogs`, `offers`, `jobs`, `courses`, `forums`,
`movies`, `games`, `earnings`/`wallet`, and more beyond the first 150 matched lines — the file continues for
~5,400 lines total with the same nested pattern for every remaining module: dating, market, funding, support
tickets, reports, API/developer apps, system logs, etc.)

Access control is front-loaded, before the switch runs at all (`admin.php:16-36`):
1. `$override_shutdown = true` is set *before* requiring `bootloader.php`, so admins can reach the panel during
   maintenance mode.
2. `user_access()` — must be authenticated.
3. Must be `_is_admin` or `_is_moderator`, else `_error(...)`.
4. A moderator hitting `admin.php` directly (as opposed to the separate, much smaller `moderator.php` →
   `/modcp/...`) is also rejected unless a `$moderator_mode` flag is set — meaning `admin.php` is shared code with
   `moderator.php` gating moderator-only access to a subset of the same views (not independently verified beyond
   this guard; worth confirming in `moderator.php` directly during implementation).
5. If pending DB migrations exist and the current view isn't `updates`, redirect to the updates screen.
6. `licence_enforce_module(true)` re-checks monetization licensing before allowing admin access to
   payment-gated sections.

Per-row CRUD inside each section (`add`/`edit`/`find`/`categories`/`delete` sub-views) repeats the same shape:
validate input → run a mutation through a `$user->*`/free-function helper → re-render the list, or redirect back
to the list view on success.

## 4. `api.php` — legacy/alternate OAuth-style API (not the REST API)

`api.php` (102 lines, full file read) is **distinct** from `apis/php/`. It implements a minimal third-party
"Login with Sngine"-style flow for `developers_apps` (registered in `developers.php` → `/developers/new`):

```php
switch ($_GET['do']) {
  case 'oauth':        // browser-facing consent screen; requires the viewer to be logged in via user_access()
  case 'authorize':     // POST app_id + app_secret + auth_key -> returns an access_token
  case 'get_user_info': // GET access_token -> returns a fixed set of public profile columns
  default: return_json(['error' => true, ...]);
}
```
(`api.php:22-95`)

It talks to the `developers_apps` / `developers_apps_users` tables (via `$user->oauth_app()`, `authorize_app()`,
`access_app()` — trait methods, not read in full here) and returns raw `mysqli` rows reshaped by hand
(`api.php:63-86`), confirming this is a parallel, older integration surface with its own token model
(`access_token` opaque string) distinct from the `apis/php` REST layer's JWT/API-key model.

## 5. `apis/php` — the REST API micro-framework

See `api/rest-api-overview.md` for full detail; summarized here for the routing picture:

- `apis/php/index.php` is the single entry point for every API call (Nginx: `rewrite ^/apis/php/(.*)$
  /apis/php/index.php?$args last;`, `default.conf:94`).
- It instantiates a small bundled **Express.js-style micro-framework**, `apis/php/libs/Express.php`
  (an `Express` app object wrapping a `Router` class — MIT-licensed, adapted from "AltoRouter", per its header
  comment at `Express.php:1-16`), giving real `$app->get('/path', $handler)` / `$app->post(...)` registration with
  named regex parameter types (`Express.php` `Router::$matchTypes`, lines 40-47: `i` int, `a` alnum, `h` hex,
  `*`/`**` wildcards).
- Route registration is split by module under `apis/php/modules/{app,auth,chat,data,monetization,user}/`, each
  with its own `router.php` (maps HTTP verb + path → controller function) and `controller.php` (the handler
  functions). `routes/modules.php` simply `require`s all six module router files in sequence
  (`routes/modules.php:10-15`).
- `routes/core.php` registers infrastructure-only routes: `/ping` and the five canonical error routes
  `/400 /401 /403 /404 /500`, each just calling `apiError()` with the matching HTTP status.
- Plugins can add their own API routes via `plugins_api_routes($app)` and the `api_routes` action
  (`apis/php/index.php:171-172`), mirroring the web app's plugin hook pattern.

## What could be improved
- Splitting routing across Nginx config + per-script `$_GET['view']` switches + the separate Express-style API
  router means **three different routing mechanisms** exist in one product, each with its own conventions,
  making the full route surface hard to enumerate or test automatically.
- `admin.php`'s ~5,400-line, two-level switch has no per-section access-control abstraction beyond the one
  front-loaded `_is_admin`/`_is_moderator` check — a single compromised/forgotten `sub_view` case could skip a
  more specific permission check that similar cases apply (not independently confirmed for every case without a
  full-file read, flagged here as a risk to verify, not a confirmed finding).
- Nginx's catch-all `profile.php?username=$1` rule means *any* reserved word not already matched by an earlier,
  more specific rule silently becomes a possible username collision risk (e.g. a user named `admincp` would be
  unreachable as a profile but the system must already reserve such usernames somewhere — worth confirming
  during the Laravel rewrite's username-validation design).

## How this maps to a Laravel rewrite
- Nginx rewrite map → `routes/web.php` + `routes/api.php`, giving one version-controlled, testable source of
  truth for URLs, with Laravel's own route-caching replacing Nginx-level URL rewriting for performance.
- Per-script `$_GET['view']` switches → one Controller class per resource with one method per current `view`
  case, using route-model binding instead of manual `$_GET['username']` lookups.
- `admin.php`'s nested switch → an `Admin` route group (`Route::prefix('admincp')->middleware('can:admin')`)
  with one controller per top-level section (`AdminUserController`, `AdminPostController`, …) and Form Request
  classes replacing manual input validation currently inlined per case.
- `apis/php`'s Express-style micro-router/module/controller split → Laravel API routes (`routes/api.php`) +
  real Controllers + FormRequests + API Resources, which already gives named routes, middleware groups,
  versioned route prefixes, and automatic JSON shaping — removing the need for the bespoke `Express.php`/`Router`
  class entirely.
- `api.php`'s bespoke OAuth-ish flow + `developers_apps*` tables → Laravel Passport or a scoped Sanctum
  "personal access token"/OAuth client implementation, unifying it with the main API's auth mechanism instead of
  keeping two separate token systems.
