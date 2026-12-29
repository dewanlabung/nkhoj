# Sngine 5.1 — REST API Overview (`apis/php`)

## Verified from
- `sngine/apis/php/index.php` (full file, 173 lines)
- `sngine/apis/php/routes/core.php`, `sngine/apis/php/routes/modules.php` (full files)
- `sngine/apis/php/libs/Express.php` (Router class, lines 1-150)
- `sngine/apis/php/utils/functions.php` (full file read in parts: `checkAPIRequest`, `expressJSON`,
  `isUserAuthenticated`, `apiError`, `apiResponse`)
- `sngine/apis/php/modules/{app,auth,chat,data,monetization,user}/{router,controller}.php` (directory listing +
  `auth` module read in full)
- `sngine/includes/functions.php` (`valid_api_request()` L1364, `generate_api_key()` L1387,
  `generate_api_secret()` L1398, `generate_jwt_key()` L1409)
- `sngine/includes/class-user.php` (constructor JWT handling, L170-185)
- `sngine/includes/sys_ver.php` (`API_VER` constant, L10)
- `sngine/developers.php`, `sngine/api.php` (for the separate developer-app surface, contrasted below)
- `sngine/docker/nginx/conf.d/default.conf:94` (API URL rewrite)

## 1. Purpose and audience

`apis/php` is Sngine's REST API, intended for the official mobile apps (device-type codes `A`/Android, `M`/Mac,
`X`/Windows, `L`/Linux, default iOS are set in `auth` controller's `signUp()`, see
`apis/php/modules/auth/controller.php:16-22`) and any other JSON client. It is reached at `/apis/php/*` and Nginx
rewrites every path under that prefix to the single front controller:
`rewrite ^/apis/php/(.*)$ /apis/php/index.php?$args last;` (`default.conf:94`).

## 2. Versioning

A version constant exists — `define('API_VER', '1.0')` in `includes/sys_ver.php:10` — but it is **not used as a
URL path segment** anywhere in the routes inspected (`routes/core.php`, `routes/modules.php`, module routers all
register bare paths like `/ping`, `/auth/signin`, `/app/settings` with no `/v1/` prefix). `API_VER` therefore
currently functions as a reportable constant (e.g. for client compatibility checks or support diagnostics) rather
than an enforced routing version. A Laravel rewrite should decide deliberately whether to keep this
"unversioned path, reported version number" scheme or move to real versioned route prefixes.

## 3. Request pipeline (own kernel, parallel to the web app's)

`apis/php/index.php` does **not** reuse `bootstrap.php`+`bootloader.php` as-is for the web pages; it re-runs the
same core initialization steps inline (version/exceptions → autoload → function libraries → own
`utils/functions.php` → maintenance check → config → debug mode → datetime → DB → `$system` → session →
**`checkAPIRequest()`** → Smarty → `$user` → system-live/maintenance/banned-IP/banned-user checks → plugin
loading → **`isUserAuthenticated()`** → spam-restriction check → Express app instantiation → route files) —
see `index.php:21-173`. Two steps are API-specific and have no web-app equivalent:

- **`checkAPIRequest()`** (`utils/functions.php:15-20`) — calls `valid_api_request()`
  (`includes/functions.php:1364-1379`), which validates three custom headers against the `system` table's
  `system_api_key`/`system_api_secret`:
  - `x-api-key` must exactly equal `$system['system_api_key']`.
  - `x-timestamp` must be within 300 seconds of server time (replay-window control).
  - `x-signature` must equal `hash_hmac('sha256', $timestamp, $system['system_api_secret'])`, compared with
    `hash_equals()` (timing-safe).
  This is an **app-level** (not per-user) HMAC gate — it authenticates *the calling application/client build*,
  not an individual user, and must pass before any route (even `/ping`) is reachable for a non-excluded path.
- **`isUserAuthenticated()`** (`utils/functions.php:40-73`) — a **per-user** gate, run after plugin loading. It
  defines an explicit allow-list of endpoints that may be hit while logged out:
  `/ping`, `/400..500`, `/app/contact_us`, `/app/settings`, `/app/static_pages`, `/app/genders`,
  `/app/user_groups`, `/app/languages`, `/app/countries`, `/app/custom_fields`, `/auth/signup`, `/auth/signin`,
  `/auth/two_factor_authentication`, `/auth/forget_password(_confirm|_reset)` — extendable by plugins via the
  `api_public_endpoints` filter and `plugins_api_public_endpoints()`. Any other endpoint requires
  `$user->_logged_in`, else `apiError('You are not logged in', 401)`.

## 4. User authentication mechanism (per-request identity)

The `User` constructor (`class-user.php:170-185`) supports two credential channels, checked in this order:
1. **Cookie pair** `c_user` (user id) + `xs` (session token) — the same mechanism the web app uses — matched
   against `users_sessions.session_token` (`class-user.php:187`).
2. **JWT bearer header** `x-auth-token` — decoded with `Firebase\JWT\JWT::decode()` using
   `$system['system_jwt_key']` and the `HS256` algorithm (`class-user.php:178-181`); the JWT payload's `uid` and
   `token` claims are then matched against the **same** `users_sessions` table as the cookie path — i.e. the JWT
   is not itself a self-contained bearer credential, it's a signed pointer to a server-side session row, which
   still needs to exist and match. `generate_jwt_key()` (`functions.php:1409`) produces this per-install secret.

Mobile/API clients are therefore expected to sign in via `POST /auth/signin` (`auth` router,
`controller.php` — not fully read, but `signUp`/`accountActivation`/`forgetPassword*` confirm the shape), receive
a JWT, and send it as `x-auth-token` on every subsequent call, **in addition to** passing the app-level
`x-api-key`/`x-signature`/`x-timestamp` HMAC headers described above. This is a reasonable two-tier design
(app identity + user identity) but it means every client integration must implement **two** distinct crypto
schemes (HMAC request signing, and JWT storage/refresh).

## 5. Routing mechanism (Express-style micro-framework)

`apis/php/libs/Express.php` bundles a small MIT-licensed PHP port of an Express.js-like app/router (adapted from
"AltoRouter", confirmed by its header comment, `Express.php:1-16`). The app instance (`$app = new Express();`,
`index.php:151`) is configured with:
- `$app->use(expressJSON())` — a tiny custom body parser that overwrites `$_POST` with
  `json_decode(file_get_contents('php://input'), true)` for any request *not* targeting `data/upload`
  (`utils/functions.php:28-32`), i.e. JSON bodies are supported uniformly except for the raw multipart upload
  endpoint.
- `$app->set('basePath', API_BASE)` — `API_BASE` is computed from the request's own script path
  (`index.php:11-14`), making the API tolerant of being served from a sub-directory.
- A global exception handler (`set_exception_handler`, `index.php:163-165`) converts any uncaught `Exception`
  into a structured `apiError($e->getMessage(), $e->getCode())` JSON response — meaning the typed exception
  hierarchy from `includes/exceptions.php` (`BadRequestException` → 400, `AuthorizationException` → 403,
  `NoDataException` → 404, `SQLException` → 500, …) doubles as the de facto HTTP-status mechanism for the API:
  controller code can simply `throw new ValidationException("...")` and the framework maps it to the right status
  and JSON envelope automatically.

Route registration style (confirmed in `routes/core.php` and `modules/auth/router.php`):
```php
$app->get('/ping', function ($req, $res) { apiResponse($res, ['message' => 'pong']); });
$app->post('/auth/signin', function ($req, $res) { signIn($req, $res); });
```
Handlers receive Express-style `$req`/`$res` objects (`$req->body['field']` seen in
`modules/auth/controller.php:15-24`); the thin closures just delegate into named controller functions kept in
each module's `controller.php`, keeping route tables declarative and controller logic separately testable.

## 6. Response envelope

- **Success** — `apiResponse($res, $args)` (`utils/functions.php:125-146`) always emits
  `{"status":"success","message"?,"data"?,"has_more"?,"timestamp"}` with the given HTTP code (default 200).
- **Error** — `apiError($message, $code)` (`utils/functions.php:84-...`) maps `400/401/403/404` to the matching
  HTTP header, anything else to `500`, and always returns JSON — confirmed consistent with the `core.php` error
  routes that deliberately exercise each status.

## 7. Module organization

| Module (`apis/php/modules/<name>`) | Inferred scope (from router/controller presence; not all controllers fully read) |
|---|---|
| `app` | App-wide/public bootstrap data: settings, static pages, genders, user groups, languages, countries, custom fields, contact-us (these are exactly the endpoints the public allow-list in §3 names). |
| `auth` | Signup, activation (+resend/reset), getting-started flow, sign-in, 2FA, sign-out, forgot-password flow (full router read, §3 above). |
| `user` | Authenticated-user profile/account operations (not read in full; name and sibling structure strongly imply profile CRUD, connections, settings). |
| `data` | Generic data/content endpoints (likely feed/posts/comments-style resources, given the `data/upload` special-case in `expressJSON()`). |
| `chat` | Messaging/chat endpoints, backing the mobile chat UI (pairs with the `sockets/` real-time layer for live delivery). |
| `monetization` | Wallet/payments/packages endpoints — presumably only functional when the licensed monetization module is installed (see `licence_module_installed()` in `includes/functions.php`). |

Each module follows the same two-file convention: `router.php` (maps verb+path → named handler) and
`controller.php` (the handler function bodies), making the module boundary a strong, consistent convention worth
preserving conceptually in the rewrite even though the underlying router implementation will change.

## 8. Relationship to `developers.php` / third-party developer apps

`developers.php` (full file read) is a **separate** concern from `apis/php`: it is the web-UI CRUD surface
(`/developers`, `/developers/apps`, `/developers/new`, `/developers/edit`) for end users to register their own
`developers_apps` (gated by `$system['developers_apps_enabled']`) and to view the "Share Plugin" page
(`$system['developers_share_enabled']`). Registering an app here yields the `app_id`/`app_secret` consumed by the
**OAuth-ish flow in `api.php`** (not `apis/php`) — see `request-routing.md` §4. In other words:

- `apis/php` = the first-party mobile REST API, authenticated via API-key/HMAC + per-user JWT.
- `api.php` + `developers.php` + `developers_apps*` tables = a third-party "Login with Sngine"/limited-profile-read
  OAuth-style integration surface, authenticated via `app_id`/`app_secret`/`access_token`.

These are two genuinely different products that happen to share the `User` class and `users` table; a Laravel
rewrite should decide explicitly whether to keep them separate (e.g. Sanctum personal tokens for `apis/php`,
Passport OAuth clients for the `developers_apps` flow) or unify them, rather than inheriting the accidental split.

## What could be improved
- `API_VER` is defined but unused for actual route versioning — any breaking change to the mobile API currently
  has no structural place to live without breaking existing app builds.
- Two unrelated credential schemes (`apis/php`'s HMAC+JWT vs. `api.php`'s `app_id`/`app_secret`/`access_token`)
  increase the audit surface and onboarding complexity for integrators.
- `expressJSON()`'s blanket overwrite of `$_POST` with the parsed JSON body (`utils/functions.php:28-32`) means
  any file-upload endpoint must be special-cased by substring-matching the URL (`data/upload`) rather than by a
  content-type check — fragile if a second binary-upload endpoint is added without updating this substring list.
- The per-request HMAC window is fixed at 300 seconds server-side with no documented client clock-skew guidance
  visible in this codebase slice.

## How this maps to a Laravel rewrite
- `apis/php/index.php`'s manual kernel re-implementation → a dedicated `api` middleware group in Laravel's HTTP
  kernel, sharing the *same* underlying service bootstrapping as the web group (see `bootstrap-lifecycle.md`'s
  "How this maps" section) instead of a hand-duplicated copy.
- `checkAPIRequest()`'s HMAC check → a custom `VerifyApiSignature` middleware (or adopting a standard
  HMAC-auth package), applied to the whole `routes/api.php` group.
- `isUserAuthenticated()`'s manual allow-list → Laravel's native `auth:sanctum` middleware applied selectively
  per route, with public routes simply omitting the middleware — removing the hand-maintained exclusion array.
- JWT-pointing-to-a-DB-session model → Laravel Sanctum's personal access tokens (DB-backed, revocable, closer to
  the current semantics than a swap to stateless JWTs) or Passport if a true OAuth2 flow is wanted for the
  `developers_apps` use case.
- Express-style `$app->get/post(...)` + module `router.php`/`controller.php` pairs → `routes/api.php` route
  groups per module/prefix, each pointing at a real Controller class; FormRequest classes replace manual
  `$req->body['field']` destructuring; API Resource classes replace the hand-built `apiResponse()` envelope while
  preserving the same JSON shape for client compatibility during migration.
- The typed exception hierarchy already maps cleanly to Laravel: keep semantically equivalent custom exceptions
  and register them in the exception handler's `render()` to reproduce the same status-code-from-exception-type
  behavior apps currently rely on.
- `api.php` + `developers_apps*` → a Passport-backed OAuth client/scopes implementation, explicitly separated from
  the first-party API's auth guard.
