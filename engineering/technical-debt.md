# Technical debt inventory: Sngine v5.1 (as studied)

This is not a judgment of Sngine as a commercial product — it ships, is maintained, and clearly works at scale for its customers. It is a deliberate list of design choices that an **independent** Laravel platform should make differently from day one, each sourced from a specific finding in `sns-docs/`.

## Architectural debt

| Item | Evidence | Why it matters | What to do instead |
|---|---|---|---|
| Global state everywhere (`$db`, `$system`, `$user`, `$smarty`) | `sns-docs/architecture/overview.md`, `bootstrap-lifecycle.md` | Untestable without bootstrapping the whole app; any function can mutate shared state | Dependency injection, Laravel's container, scoped service classes |
| 55+ traits mixed into one `User` god-object | `sns-docs/architecture/overview.md` | One 6,000+ line class is a merge-conflict magnet and impossible to reason about in isolation | Domain-scoped service classes (`FriendshipService`, `FeedService`, ...) per `engineering/feature-mapping.md` |
| No MVC, no router — Nginx rewrite map *is* the router | `sns-docs/architecture/request-routing.md` | Routing logic lives outside the application layer, invisible to the PHP codebase/tests | Laravel's router, framework-native and testable |
| Two parallel, inconsistent API surfaces (`apis/php` vs. `api.php`/`developers.php`) with different auth schemes | `sns-docs/api/rest-api-overview.md` | Two auth models to secure and maintain; `API_VER` exists but is never used for real versioning | One versioned API (`routes/api.php` + `Route::prefix('v1')`), one auth scheme (Sanctum) |
| 14 near-identical category tables that never cross-reference | `sns-docs/database/relationships.md`, `engineering/database-analysis.md` | Pure duplication; any cross-vertical feature (e.g. "browse all categories") needs 14 queries | One polymorphic `categories` table |
| 25-satellite polymorphic `posts` design has no DB-level type constraint | `sns-docs/database/schema-inventory.md` | `post_type` is a free string column; typos/bad data are possible | Laravel enum cast + a DB check constraint |

## Data integrity debt

| Item | Evidence | Why it matters |
|---|---|---|
| **Zero foreign keys in the entire 204-table schema** | `sns-docs/database/relationships.md` | All referential integrity is PHP-enforced; a direct DB write or a missed check can orphan rows silently |
| 5 separate float balance columns on `users` with no transactional link to the ledger tables | `sns-docs/modules/monetization-wallet.md` | Balance can desync from the ledger; classic double-spend/drift risk in a billing system |
| Several `amount` columns typed `varchar(32)` instead of `decimal` | `sns-docs/database/schema-inventory.md` | Loses type safety and arithmetic correctness on money values |
| Missing composite indexes on hot tables (`notifications`, `conversations_messages`, `friends`) | `sns-docs/database/indexing-performance-notes.md` | Query plans degrade as these tables grow; `dating_swipes`/`dating_matches` show the platform *can* index well, just inconsistently |

## Security debt (full detail in `sns-docs/security/*` and `engineering/security-audit.md`)

| Item | Severity | Evidence |
|---|---|---|
| Legacy MD5 password-verification fallback still accepted on 2 code paths | High | `class-user.php:3519`, `:3702` |
| Non-escaped `shell_exec()` args in 2 of 4 ffmpeg call sites (inconsistent with the other 2, which do escape) | Medium | `functions-ffmpeg.php:141`, `:149` |
| Video/audio/generic file uploads validated by extension allow-list only, no content/magic-byte check | Medium | `functions-storage.php` ~892-977 |
| 6-digit numeric 2FA/reset/activation codes with no rate limit on verify endpoints | Medium | `security-audit.md` |
| Mobile JWT cookie set non-HttpOnly | Medium | `class-user.php:4904` |
| CSRF nonce is a cache-buster, not a real token check (real defense is an `X-Requested-With` header, which depends on CORS being locked down — unverified) | Needs deeper review | `security-audit.md` |

## Scale debt

| Item | Evidence |
|---|---|
| Feed query rebuilds a literal SQL `IN(...)` clause from the full friends/follows/pages/groups/events id lists on every request — unbounded cost growth with graph size | `sns-docs/modules/newsfeed-engine.md`, `engineering/algorithm-patterns.md` |
| `posts_cache` ("seen posts") grows without bound per active user, no TTL | same |
| Realtime layer is a shell-spawned daemon (PHP Workerman or Node, admin picks one), not container-orchestrated — no documented horizontal scaling story | `sns-docs/modules/notifications-realtime.md` |
| Dashboard shows hardcoded fake revenue/package/ad numbers when the monetization module is absent — indistinguishable from real data at a glance | `sns-docs/modules/admin-dashboard.md` |

## Product/business debt

| Item | Evidence |
|---|---|
| Entire monetization layer is a separately-licensed module, dynamically downloaded from Sngine's own license server and **revocable** — not present at all in this checkout | `sns-docs/modules/monetization-wallet.md` |
| AI features send user prompt text verbatim to whichever third-party provider is configured, with no persisted audit trail | `sns-docs/modules/spam-moderation-ai.md` |
| Spam detection has an unused extensibility hook (`apply_filters('spam_check', ...)`) — a ready slot for a smarter classifier that nothing currently fills | same |

## What Sngine does well (keep these patterns)

- Password hashing for current accounts: `password_hash`/`password_verify` (bcrypt), correct by default.
- Social login matched by provider ID, not email — avoids account-takeover via unverified OAuth email.
- Stories' stored-expiry + scheduled-cleanup design (compute `expires_at` at write time, sweep with a locked cron job) is sound and worth keeping conceptually.
- The self-update system (RSA-signed manifests, resumable staged pipeline, crash-safe maintenance mode) is genuinely mature engineering.
- The plugin hook registry (`add_filter`/`add_action`/`do_action_safe`) is a real, well-built extensibility system.
- `forums_likes` — despite its name — is a correctly-designed generic polymorphic reaction table; it's the template other reaction tables should have followed.
- Storage backend code, while not a formal interface, consistently uses one relative-path convention across all 12 providers, which is exactly what makes Laravel's `Storage` facade a drop-in replacement.
