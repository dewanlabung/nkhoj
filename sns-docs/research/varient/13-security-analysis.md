# Varient — Security Analysis

## Positives (verified, not assumed)

- **Password hashing is modern.** `password_hash(..., PASSWORD_DEFAULT)` / `password_verify()` at every call site in `AuthModel.php` (`:36, 201, 231, 289`) — no MD5/SHA1 fallback found anywhere in the file. Direct contrast with Sngine, which this workspace already flagged for a legacy MD5 fallback.
- **CSRF is genuinely global**, not just claimed: `app/Config/Filters.php:74` registers `csrf` as a `$globals['before']` filter, applied to every request. Cookie-based double-submit token (`app/Config/Security.php:18-45`).
- **Clickjacking protection**: `BaseAdminController` sets a `Content-Security-Policy: frame-ancestors 'none'` header on every admin response (confirmed via full read of `BaseAdminController.php`).
- **Query-shape-matched indexes** exist for the exact filter patterns the app actually runs (`idx_posts_optimized`, `idx_comments_optimized`, `idx_latest_category_posts` — `08-database-relationships.md`'s sibling doc, `14-performance-analysis.md`) — this is the one area where Varient is a positive example worth imitating, not just a cautionary one.

## Confirmed gaps

### 1. File upload validation is extension-only, not content-based
`UploadModel::checkAllowedFileTypes()` (`app/Models/UploadModel.php:278-308`) derives the file type from `pathinfo($_FILES[$fileName]['name'], PATHINFO_EXTENSION)` — i.e., the **client-supplied filename string** — and checks membership in an allow-list (either a hardcoded `['jpg','jpeg','webp','png','gif']` for one path, or an admin-configurable CSV from `general_settings.allowed_file_extensions` for general downloadable files). No MIME-type inspection (`getClientMimeType()`/`finfo`) and no magic-byte/content verification were found anywhere in the grepped validation logic. This is the exact "extension-only upload validation" mistake class this workspace's `engineering/security-audit.md` already documented for Sngine/BeMusic — now confirmed a third time. A renamed/double-extension file could pass this check depending on web-server configuration.

### 2. Reaction voting has no server-side per-user record — and a race condition
`ReactionModel.php` (96 lines, read in full): "has this browser already reacted to this post" is tracked **only** via a cookie (`reaction_<type>_<postId>`, 1-year expiry) and a PHP session value — never a database row. Clearing cookies, switching browsers, using incognito mode, or using another device lets the same person vote again with no limit. On top of that, `increaseReactionVote()`/`decreaseReactionVote()` do a **non-atomic read-then-write**: `$row = $this->getReaction($postId); ...->update(['re_' . $reaction => $row->$re + 1])` — two concurrent requests reading the same starting count both compute `old + 1` and the second write clobbers the first, silently losing a vote under real concurrency (classic lost-update). This is a genuine engagement/vote-integrity bug, not a style nit — it's weaker than even a simple per-IP duplicate check would be.

### 3. Authorization is open-by-default, not closed-by-default
As detailed in `04-routing-and-middleware.md` / `05-authentication-and-authorization.md`: the only route-level gate on `/admin/*` is "is anyone logged in" (the `auth` filter). Role/permission differentiation is a `checkPermission('xxx')` call manually placed as the first line of each of 30+ individual controller methods. A new or edited method that omits this call is reachable by any authenticated account, including the default zero-permission "Member" role — there is no structural fallback (no route attribute, no policy map, no deny-by-default middleware) that would catch the omission.

### 4. Weak login posture
- Password minimum length is **4 characters** (`AuthController.php:253`).
- **No login throttling**: no failed-attempt counter, delay, or lockout in `AuthModel::login()`.
- **reCAPTCHA is applied to registration only** (`AuthController.php:262`), not to the login form — so the weak minimum password length is paired with an unthrottled login endpoint, a realistic brute-force/credential-stuffing exposure.

### 5. Money stored as `double`, not `decimal`
`users.balance`, `post_pageviews_month.reward_amount`, and `payouts.amount` are all `double` (floating point) rather than `decimal`/`numeric` (`install_varient.sql:1930, 1670, 1451`). Floating-point binary representation cannot exactly represent most base-10 currency amounts, so repeated accrual/payout arithmetic can drift by fractions of a cent over time. This is the same "`decimal` for money" rule this workspace's `CLAUDE.md` operating rule #5 already states, and the money-handling/ledger-integrity risk theme `engineering/security-audit.md` already tracks for Sngine/BeMusic — Varient's version is a simpler, more basic instance of the same category (wrong column type, in addition to having no ledger table linking accrual rows to the balance at all).

### 6. Stale cache-invalidation table list (minor, not exploitable)
The `DBQuery` event handler that drives static-cache invalidation (`app/Config/Events.php:74`) lists `roles_permissions` and `routes` as tables whose writes should bust the cache — **neither table exists** in the current 43-table schema (verified by grep). Not a vulnerability by itself, but it demonstrates this invalidation mechanism can silently drift out of sync with schema changes, which is the kind of gap that *could* eventually cause a real table's writes to stop invalidating cached config. See `03-application-lifecycle.md` and `14-performance-analysis.md`.

### 7. Unconditional third-party API call on every post creation
`PostController::addPostPost()` calls `requestGoogleIndexing($post)` (`:145`) without re-checking whether the post is actually published — a draft or scheduled post can get submitted to Google's Indexing API prematurely. Low severity (an indexing suggestion, not a data exposure), but worth noting as an example of "side effect fires on the happy path without checking the state it should depend on."

## Takeaway for nkhoj

None of Varient's gaps are things to port — they're confirmation of exactly the mistake classes this workspace's `authentication-security` and `media-management` skills already warn against. The one thing worth actively copying is the query-shape-matched indexing discipline (#positives above); everything else here is a "don't repeat this" list.
