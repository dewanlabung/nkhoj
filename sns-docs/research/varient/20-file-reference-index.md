# Varient — File Reference Index

> **Path note (read this first):** all paths below are relative to `C:\Users\dewan\OneDrive\Desktop\sngine\varient\` — the actual populated application root used for this entire research pass. The directive that spawned this research named `varient_v2.4.3\Upload` as the source; that folder's `Upload/` subdirectory is empty, and `varient_v2.4.3/` itself holds only the vendor's raw zip contents (`documentation/` + the empty `Upload/`). `varient/` (no version suffix) is a separately-extracted, fully populated copy of the same v2.4.3 product (confirmed via `varient/version.txt`) and is what every citation in this `sns-docs/research/varient/` subtree actually points into. If you (human or agent) go to verify any citation in these 13 files, use `varient/`, not `varient_v2.4.3/Upload/`.

## Entry point / framework

- `index.php` — front controller, unmodified CI4 bootstrap (`03-application-lifecycle.md`).
- `system/Boot.php`, `system/CodeIgniter.php` — CI4 framework internals, not app-specific.
- `app/Config/Paths.php`, `app/Config/Autoload.php` — path/autoload config.
- `app/Config/Events.php` — the app-specific `DBQuery` cache-invalidation hook (`03-application-lifecycle.md`, `14-performance-analysis.md`).
- `app/Config/Routes.php` — all routes; the single `admin` route group with `'filter' => 'auth'` (`04-routing-and-middleware.md`).
- `app/Config/Filters.php` — filter aliases, the empty `$filters` config array, `$globals['before']` (csrf, forcehttps) (`04-routing-and-middleware.md`).
- `app/Config/Security.php` — CSRF cookie/token/header config (`04-routing-and-middleware.md`, `13-security-analysis.md`).
- `app/Config/Session.php` — DB-backed sessions, 7-day expiry, `matchIP = false` (`05-authentication-and-authorization.md`).
- `app/Config/Cache.php` — file-handler cache config (`14-performance-analysis.md`).
- `app/Config/AIWriter.php` — OpenAI-backed AI content generator config (`01-system-overview.md`).
- `app/Config/Globals.php` — static-class request-scoped state (`themes()`, `languages()`, `settings()` via `getOrSetStaticCache`) (`02-framework-architecture.md`, `14-performance-analysis.md`).

## Controllers (`app/Controllers/`, 17 files)

- `BaseController.php`, `BaseAdminController.php` — shared controller base; `initController()` is where auth/maintenance-mode/shared-state loading actually happens (`03-application-lifecycle.md`, `15-design-patterns.md`).
- `AdminController.php` — navigation/pages/widgets/polls/comment-and-contact moderation; 30+ `checkPermission()` call sites (`04-routing-and-middleware.md`, `16-code-quality-and-technical-debt.md`).
- `AuthController.php` — login/register/password-reset/social-login (`05-authentication-and-authorization.md`).
- `PostController.php` — 975 lines, 43 methods; the full post-format CRUD + quiz + bulk-CSV surface (`06-controller-service-model-flow.md`, `16-code-quality-and-technical-debt.md`).
- `CategoryController.php`, `GalleryController.php`, `ProfileController.php`, `HomeController.php`, `CommonController.php`, `AjaxController.php`, `CronController.php`, `EarningsController.php`, `FileController.php`, `LanguageController.php`, `RewardController.php`, `RssController.php` — surveyed by name/method listing, not deep-read beyond what's cited elsewhere.

## Models (`app/Models/`, 24 files)

- `BaseModel.php` — shared query-builder base (`02-framework-architecture.md`).
- `AuthModel.php` — login/register/password hashing (`password_hash`/`password_verify` at `:36,201,231,289`) (`05-authentication-and-authorization.md`).
- `PostModel.php` — public-facing post queries; `buildQuery()` (`:17-34`), `getLatestCategoryPosts()` (`:37-59`) (`06-...`, `08-...`, `14-...`, `15-...`).
- `PostAdminModel.php` — `addPost()` (`:54-82`), the base-row insert behind post creation (`06-controller-service-model-flow.md`).
- `PostItemModel.php`, `TagModel.php`, `QuizModel.php` — format-specific satellite-table writers, dispatched from `PostController` (`06-controller-service-model-flow.md`).
- `ReactionModel.php` — read in full (96 lines); cookie/session-based vote tracking, non-atomic increment (`13-security-analysis.md`).
- `UploadModel.php` — `upload()` (`:33`), `checkAllowedFileTypes()` (`:278-308`) — extension-only validation (`13-security-analysis.md`).
- `CategoryModel.php`, `CommonModel.php`, `EmailModel.php`, `FileModel.php`, `GalleryModel.php`, `LanguageModel.php`, `NewsletterModel.php`, `PageModel.php`, `PollModel.php`, `ProfileModel.php`, `RewardModel.php`, `RssModel.php`, `SettingsModel.php`, `SitemapModel.php` — surveyed by name, not individually deep-read.

## Filters

- `app/Filters/Auth.php` — read in full; `before()` controller-name-based redirect logic (`04-routing-and-middleware.md`).

## Shared helper layer

- `app/Common.php` — 2,569 lines, 165 global functions. Specifically read: `authCheck()`/`user()`/`getUserSessionkey()`/`getUserById()`/`isSuperAdmin()`/`checkSuperAdmin()` (`:260-320`), `hasPermission()`/`checkPermission()`/`checkPostOwnership()` (`:2435-2475`), `getOrSetStaticCache()`/`getOrSetStableCache()` (`:1528-1560`) (`02-...`, `03-...`, `05-...`, `14-...`).

## Database

- `install/sql/install_varient.sql` — 2,593 lines, 43 tables, zero `FOREIGN KEY`/`REFERENCES` (confirmed by direct grep), ~108 `ADD KEY` index statements (`07-database-schema.md`, `08-database-relationships.md`, `14-performance-analysis.md`).

## Libraries (`app/Libraries/`, surveyed by name only)

`GoogleIndexer.php` (Google Indexing API push — see `requestGoogleIndexing()` call in `06-controller-service-model-flow.md`), `QueryBuilder.php` (wraps CI4's own query builder, used by every Model's `$this->builder`), `reCAPTCHA.php` (`05-authentication-and-authorization.md`), `RssParser.php` (feeds the RSS-aggregator cron feature), `VideoURLParser.php` (parses pasted video URLs for the `video` post format).

## Not read / out of scope for this pass

- `app/ThirdParty/*` vendor library internals (AWS SDK, Google API client, OAuth2 client libraries) — explicitly out of scope per the directive that spawned this research; only their *usage sites* (OAuth login flow, AWS storage option) were noted, not their internal code.
- `varient_v2.4.3.zip`, `varient_v2.4.3/` (raw vendor zip contents) — out of scope per this workspace's blanket `.zip`/raw-archive exclusion rule.
- Full byte-for-byte reads of `app/Config/*` (39 files) beyond the ones cited above — surveyed by filename listing only where not otherwise cited.
- `app/Views/*` — not read; all behavior conclusions in this research come from Controller/Model code and the database schema, not template inspection.
