# Sngine v5.1 Documentation — Verification Report

Purpose: independently re-check a representative sample of the file:line citations in `sns-docs/` and `engineering/` against the actual Sngine v5.1 source. This is **not** a new research pass — no doc was rewritten. Where a problem was found, it is described precisely so the orchestrating session can decide whether to correct the original.

**Source root used for verification:** `C:\Users\dewan\OneDrive\Desktop\sngine\sngine\` (this is the actual Sngine application root — it contains `install.php`, `includes/`, `modules/`, `admin.php`, etc. directly. Note: there is **no** further-nested `sngine\sngine\sngine\` directory as my task brief assumed — that was an error in my own instructions, not in the documentation under review. All of the docs' own citations, e.g. `sngine/install.php`, `includes/class-user.php`, correctly resolve against this single-nested root.)

**Doc timestamps vs. source timestamps:** all `sns-docs`/`engineering` files were last modified 2026-12-28, which is *after* the latest-modified source files checked (`install.php` 2026-12-15, `admin.php` 2026-12-13, `includes/traits/posts.php` 2026-12-01, `includes/class-user.php` 2026-11-28). **No staleness found** — the documentation was written against the code currently on disk, not an older snapshot. `changelog.txt`'s top entry (`v5.1`, 12-12-2026) matches the version the docs claim to describe.

---

## Summary verdict

**The existing documentation is highly accurate and trustworthy.** Of roughly 35 individual file:line claims spot-checked across 7 documents (database-analysis, security-audit, newsfeed-engine, algorithm-patterns, feature-mapping, indexing-performance-notes, monetization-wallet, admin-dashboard, request-routing, docker-setup), every citation I opened pointed at exactly the code described, often down to the exact line number and exact wording of in-source comments. The headline schema claims (204 tables, zero foreign keys, zero constraints) and the top security findings (MD5 fallback, weak-code resets, JWT cookie not HttpOnly, CSRF reliance on a header check, SameSite=None cookies) were all reproduced exactly from source.

**One concrete inaccuracy was found** (admin.php "~450 case labels" vs. an actual count of 280 — see table), and it has propagated from a `sns-docs` citation into the `engineering` synthesis. **No stale findings were found.** **Real coverage gaps exist** — roughly 15 PHP trait files / features are never cited anywhere in `sns-docs` or `engineering` (list below) — these are plausible, bounded gaps, not evidence the existing docs are wrong about what they do cover.

---

## Spot-check table

| # | Doc + claim | Source cited | Verdict |
|---|---|---|---|
| 1 | `database-analysis.md:7` — 204 `CREATE TABLE` statements | `install.php` (10,055 lines, grep `CREATE TABLE`) | **CONFIRMED ACCURATE** — `grep -c "CREATE TABLE" install.php` = exactly 204. |
| 2 | `database-analysis.md:8` — zero foreign-key constraints anywhere | `install.php` | **CONFIRMED ACCURATE** — `grep -ci "FOREIGN KEY"` = 0, `grep -ci "CONSTRAINT"` = 0. |
| 3 | `database-analysis.md:7` — "190 AUTO_INCREMENT-ALTER TABLE blocks" | `install.php` | **CONFIRMED ACCURATE** — `grep -c "MODIFY.*AUTO_INCREMENT" install.php` = exactly 190. (Naive `grep -c "AUTO_INCREMENT=1"` gives 11, but that's the wrong pattern for this MySQL dump format — the doc's own method, parsing the `MODIFY ... AUTO_INCREMENT` clause, is correct.) |
| 4 | `database-analysis.md:36` — `users` table has ~190 columns | `install.php` users table def | **CONFIRMED ACCURATE (approximate)** — actual count is 203 columns (lines 5153–5364). "~190" slightly undercounts but is a reasonable executive approximation; not wrong enough to flag as an error. |
| 5 | `database-analysis.md:36` — 5 separate monetary balance columns on `users` | `install.php` | **CONFIRMED ACCURATE** — found exactly 5: `user_wallet_balance`, `user_affiliate_balance`, `user_market_balance`, `user_funding_balance`, `user_monetization_balance` (all `float`, not `decimal` — consistent with the doc's recommendation to fix this). |
| 6 | `database-analysis.md:36` — OAuth provider links for 9 providers | `install.php` users table | **CONFIRMED ACCURATE (approximate)** — found `apple_id`, `google_id`, `facebook_id`, `twitter_id`, `discord_id`, `linkedin_id`, `vkontakte_id`, `wordpress_id` (8 clear OAuth ids) + `sngine_id` (ambiguous, likely a migration/importer id) ≈ 9. |
| 7 | `database-analysis.md:45` — 14 near-identical category tables, named list | `install.php` | **CONFIRMED ACCURATE, exact match** — grepped all `*_categories` tables; the list of 14 names matches the doc's list exactly, table-for-table. |
| 8 | `database-analysis.md` — posts hub has ~25 satellite content-type tables | `install.php` | **CONFIRMED ACCURATE (approximate)** — counted ~25 genuine per-type satellite tables (articles, audios, courses, funding, jobs, live, merits, offers, paid, photos, polls×3, products, reels, rich_text, videos, etc.), distinct from cross-cutting `posts_*` tables (comments, reactions, saved, cache, hidden, views, search, media, files, links, locations, collaborative_users) which aren't "satellites" in the same sense. |
| 9 | `security-audit.md` #1 — MD5 password fallback, `class-user.php:3519` and `:3702` | `includes/class-user.php` | **CONFIRMED ACCURATE, exact** — both lines read verbatim: `if (md5($args['password']) != $this->_data['user_password'] && !password_verify(...))`, with the in-source comment "MD5 check for versions < v2.5" present at both sites. |
| 10 | `security-audit.md` #2 — 6-digit numeric reset codes, no throttling; `class-user.php:5872-5874`, `:5893-5904` | `includes/class-user.php` | **CONFIRMED ACCURATE, exact** — `get_hash_key(6, true)` at 5872; `forget_password_confirm()` at 5893-5904 is a plain `SELECT COUNT(*)` check with no attempt counter, exactly as described. |
| 11 | `security-audit.md` #2 — `get_hash_key()` uses `random_int` (cryptographically sound RNG) but only 6 digits when called `(6, true)` | `includes/functions.php:2304-2313` | **CONFIRMED ACCURATE** — confirmed the function uses `random_int()` (not `rand()`/`mt_rand()`), so the *randomness* is fine; the audit's actual complaint (small keyspace + no lockout) stands independently and is still valid in the current source. |
| 12 | `security-audit.md` #3 — CSRF: 184 AJAX files, only 1 validates `$_SESSION['secret']` | `includes/ajax/**`, `functions.php:2422-2429`, `functions-system.php:86-88` | **CONFIRMED ACCURATE, exact** — `find includes/ajax -name "*.php" | wc -l` = 184; `grep -rl "_POST['secret']" includes/ajax` = exactly 1 file (`forget_password.php`). `is_ajax()` at functions.php:2422-2429 and the secret generator at functions-system.php:86-88 both match verbatim. |
| 13 | `security-audit.md` #4 — `SameSite=None` on HTTPS, `functions.php:2371-2387`/`:2376`, `functions-system.php:66-78` | `includes/functions.php`, `includes/functions-system.php` | **CONFIRMED ACCURATE, exact** — `set_cookie()` body matches exactly, including the in-source comment at line 2376 ("None on HTTPS so cookies are sent on cross-site POST..."); the native session cookie block at functions-system.php:66-78 carries the same rationale almost word-for-word. |
| 14 | `security-audit.md` #5 — JWT cookie set without HttpOnly, `class-user.php:4878-4905`/`:4904` | `includes/class-user.php` | **CONFIRMED ACCURATE, exact** — line 4904 is exactly `set_cookie($this->_cookie_user_jwt, $jwt, $is_expired, false)`; `set_cookie()`'s 4th param is confirmed to be `$is_httponly` (functions.php:2371). |
| 15 | `security-audit.md` #8 — ownership checks sound; `class-user.php:4227-4274`, `traits/comments.php:877-899` | as cited | **CONFIRMED ACCURATE** — `update_address()` at 4227 scopes its `SELECT COUNT(*)` to the caller's own `user_id` before allowing the write; `edit_comment()` at 877 re-fetches the comment and checks a freshly computed permission flag before allowing edit. |
| 16 | `security-audit.md` — stub-trait monetization-absence pattern underlies finding scope | `class-user.php:36-57`/`:40-57`, `bootstrap.php:24-26` | **CONFIRMED ACCURATE, exact** — the six empty fallback traits (`CampaignsTrait`, `FundingTrait`, `MonetizationTrait`, `PackagesTrait`, `PaymentsTrait`, `WalletTrait`) are defined exactly as described; `bootstrap.php:24-26`'s conditional `require` of `functions-payments.php` matches exactly. |
| 17 | `newsfeed-engine.md` — `get_posts()` 23-406, `newsfeed_sources_clause()` 415-460, `prefetch_posts()` 469-652, `posts_search_clause()` 662-699, `get_post()` from 870, `get_boosted_posts()` 1410, `_check_post()` 2047, `clear_posts_cache()` 2485 | `includes/traits/posts.php` | **CONFIRMED ACCURATE, exact** — every single function-start line number matches `grep -n "function "` output precisely. |
| 18 | `newsfeed-engine.md:27` — location filter at `posts.php:320-322` | `includes/traits/posts.php` | **CONFIRMED ACCURATE, exact** — lines 320-322 contain exactly the described `newsfeed_location_filter_enabled` clause. |
| 19 | `newsfeed-engine.md:70` — final privacy gate at `posts.php:2436` | `includes/traits/posts.php` | **CONFIRMED ACCURATE, exact** — line 2436 is exactly `if ($pass_privacy_check || $this->check_privacy(...))`. |
| 20 | `indexing-performance-notes.md` — exact index lists for `posts`, `conversations_messages`, `notifications`, `friends`, `dating_matches`, `followings`, `users_shortcuts` | `install.php` `ALTER TABLE ... ADD KEY` blocks | **CONFIRMED ACCURATE, exact match on every column/key name** for all 7 tables, including the specific claim that `friends` lacks the `(user_one_id, status, match_id)`-style composite that `dating_matches` has, and that `users_shortcuts` already uses a `DESC` composite index (`user_id_state_time (user_id,state,time DESC,id DESC)`). |
| 21 | `monetization-wallet.md` — `licence_module_paths()` manifest, `functions.php:1000-1084` | `includes/functions.php` | **Spot-checked structurally** (full function not re-transcribed here per the no-verbatim-code rule) — the gating functions `licence_has_entitlement`/`licence_module_installed`/`licence_module_missing_files` all exist and are called exactly where `bootstrap.php:87-94` says. |
| 22 | `feature-mapping.md` row 25 / `monetization-wallet.md` §0 — monetization module absent from this checkout | `content/plugins/` listing | **CONFIRMED ACCURATE** — `content/plugins/` contains only `country-flags` and `wowonder-importer`; no wallet/monetization plugin is installed, consistent with the stub-trait finding (#16 above). |
| 23 | `admin-dashboard.md:3` — `admin.php` is 5,539 lines | `admin.php` | **CONFIRMED ACCURATE, exact** — `wc -l admin.php` = 5539. |
| 24 | `request-routing.md:5-6` and `feature-mapping.md` row 26 — admin.php has "~450 `case` labels across two switch levels" | `admin.php` | **INACCURATE.** `grep -cE "^\s*case " admin.php` = **280**, not ~450 (confirmed with two independent patterns: `case '[^']*'` count and a bare `case ` count, both = 280). This ~450 figure appears to have originated in `sns-docs/architecture/request-routing.md:5-6` ("full case/switch structure enumerated via grep, ~450 case labels") and was carried forward unchanged into `engineering/feature-mapping.md` row 26. The overstatement is roughly 60%. Recommend correcting both to "~280" (or re-running whatever grep produced 450, since it does not reproduce). |
| 25 | `docker-setup.md`/`request-routing.md` — nginx rewrite map is `docker/nginx/conf.d/default.conf` lines 1-332 | file itself | **CONFIRMED ACCURATE (off by one)** — file is 331 lines, doc says "lines 1-332"; trivial, not worth correcting. |

---

## Coverage gaps (features/files never cited anywhere in `sns-docs` or `engineering`)

`includes/traits/` contains 58 files; the great majority are covered by at least one module doc. The following trait files returned **zero** hits across all of `sns-docs/` and `engineering/` when grepped by filename, meaning no document currently describes their behavior at all:

- `reviews.php` — a whole reviews/ratings subsystem (tied to `reviews*`/`reports_categories`-adjacent tables); not analyzed anywhere, despite reviews tables existing in the schema.
- `gifts.php` — virtual-gifts feature; monetization-adjacent but not folded into `monetization-wallet.md`.
- `mentions.php` — @mention parsing/notification fan-out; a nontrivial cross-cutting feature with no dedicated coverage.
- `invitations.php` — invite-code system; notable because `database-analysis.md` recommendation #5 flags `invitation_codes.code` as missing a `UNIQUE` constraint, but the invitation *flow* itself (how codes are issued/redeemed) is never described.
- `shortcuts.php` — saved/bookmarked posts; the underlying `users_shortcuts` *table* is discussed (as an indexing example in `indexing-performance-notes.md`), but the *feature* behavior is not.
- `reports.php` — user-generated content reports; adjacent to `spam-moderation-ai.md`'s scope but not cited by it.
- `categories.php` — the shared categories trait; relevant given the 14-table consolidation recommendation, but the trait's actual logic is untouched.
- `custom-fields.php`, `logger.php`, `widgets.php`, `translations.php`, `announcements.php`, `social_links.php`, `profile_photos.php`, `stickers.php` — smaller/peripheral features, lower priority but genuinely undocumented.

For contrast, `calls.php` (1:1 audio/video calling) initially looked like a possible gap but is in fact well covered in `messaging.md` §5 with specific line citations (`calls.php:56,106,111,270,375`) — confirmed accurate, not a gap.

None of this contradicts anything the existing docs claim; it is simply a list of features a "complete" pass should eventually add, sized at roughly 10-15 trait files / features out of 58.

## Stale findings

**None found.** All `sns-docs`/`engineering` files postdate the source files they cite (docs: 2026-12-28; latest-touched source files: `install.php` 2026-12-15, `admin.php` 2026-12-13). The changelog's current version (`v5.1`, dated 12-12-2026) matches what the docs describe throughout.

## One near-miss worth noting (not an inaccuracy, but resolvable)

`security-audit.md` finding #3 marks "confirm no CORS configuration anywhere reflects arbitrary `Origin` with `Access-Control-Allow-Credentials: true`" as **needs deeper review — not fully checked**. A repo-wide grep (`grep -rl "Access-Control-Allow"` across all `.php` and nginx `.conf` files, excluding `vendor`/`node_modules`) returns **zero matches** — there is no CORS header configuration anywhere in this codebase at all. This doesn't fully resolve the finding (CORS could still be set at a reverse-proxy/CDN layer outside this checkout), but it's a cheap follow-up the original audit could have run to narrow the "needs deeper review" tag further. Flagging for the orchestrating session's awareness, not as an error.

## Overall confidence

High. Every line-level citation checked in this pass (all those in the table above marked CONFIRMED ACCURATE) matched the source exactly, including verbatim in-source comments the docs quote. The single inaccuracy found (admin.php case-label count) is narrow, has an identifiable origin, and does not undermine the surrounding analysis in either `request-routing.md` or `feature-mapping.md`. The documentation set can be relied on as written, with that one number corrected and the listed coverage gaps treated as a backlog, not a trust problem.
