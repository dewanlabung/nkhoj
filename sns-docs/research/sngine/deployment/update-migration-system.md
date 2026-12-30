# Self-Update Mechanism, DB Migration Pattern, and Cron Job System

Source: `includes/functions-updates.php` (2207 lines), `includes/functions-cronjob.php` (449 lines),
`cronjob.php` (180 lines), `Updates/` (17 legacy version-upgrade folders), `install.php` (schema).

## 1. Cron job system

### 1.1 Trigger mechanism — **externally hit URL, not a system crontab entry inside the app**

`cronjob.php` is a plain PHP script meant to be hit by an **external** scheduler (a real OS
crontab/hosting-panel cron calling `curl` against the URL, or an uptime-style pinger) — Sngine
itself does not register anything with the OS. Request flow (`cronjob.php:1-43`):

1. `require('bootloader.php')` — full app bootstrap runs on every cron hit (same cost as a normal
   page load).
2. **Auth**: `cronjob_key_valid(cronjob_key_request())` (`functions-cronjob.php:44`) — a
   `hash_equals()` comparison against `$system['cronjob_hash']`, read from either `?hash=` or an
   `X-Sngine-Cron-Key` header (`cronjob_key_request`, line 56). Unauthorized hits are logged via
   `cronjob_refused()` (line 175) rather than silently ignored — supports abuse detection.
   `cronjob_key_default()` (line 67) flags installs still using the factory-default hash, presumably
   surfaced as an admin warning.
3. A `?test=1` query param runs `cronjob_test()` (line 150) — a lightweight connectivity check for
   the admin UI, separate from actually running tasks.
4. `$system['cronjob_enabled']` kill switch — admin can disable the whole cron pipeline.
5. **Distributed lock**: `cronjob_lock()`/`cronjob_unlock()` (`functions-cronjob.php:19,31`) use
   MySQL's `GET_LOCK(CONCAT('sngine_cronjob_', MD5(DATABASE())), 0)` — i.e. a **database-level**
   mutex, not a file lock, so it is safe even across multiple web server processes/hosts sharing one
   DB. A non-blocking `0` timeout means an overlapping hit simply exits immediately rather than
   queuing.
6. `ignore_user_abort(true)` + `set_time_limit(0)` so a slow cron run keeps executing even if the
   HTTP client (the external pinger) disconnects.
7. `cronjob_start()` records the run; `cronjob_daily_due()`/`cronjob_hourly_due($last_run)`
   (lines 282, 302) gate which blocks of tasks run on this particular hit, so the *same* endpoint
   is hit frequently (e.g. every few minutes) but internally self-throttles daily/hourly work.

### 1.2 What tasks exist (from `cronjob.php`, annotated `[1]`-`[12]` in source)

**Daily** (`cronjob_daily_due()`): deliver undelivered marketplace orders, reset Pro package
cycles, clean stale push-notification device tokens, clear abandoned pending uploads, send merits
reminders, clean up expired post-view counters.

**Every run**: sync Authorize.net auto-renewals (throttled to every 6h internally), send
announcement notifications, flush Redis-buffered post-view counters to the DB, incrementally
rebuild the posts search index (time-boxed to 15s per hit via a `$deadline`), refresh sitemaps
(same time-boxing pattern), expire Stories, purge idle sessions (`session_idle_timeout`), run the
spam subsystem's `spam_promote_users()`/`spam_purge()` (also time-boxed), sync PayPal payouts.

**Hourly** (`cronjob_hourly_due()`): check for a new core/theme/plugin version
(`updates_check_due()` + `updates_check()`), retry failed cloud (S3-style) uploads, release
videos stuck mid-ffmpeg-transcode.

**Plugins**: `do_action_safe('cron', ...)` (last step, line 177) — the plugin system's cron
extension point (fault-isolated per §"Plugin System" doc).

Every task is wrapped in `cronjob_task($name, $callback)` (line 316) — almost certainly timing +
error-isolating each block (consistent with the `do_action_safe` fault-isolation pattern used
elsewhere), so one failing task (e.g. a Redis outage) doesn't prevent the rest from running.

### 1.3 Design properties worth preserving
- **Idempotent, frequent, self-throttling**: safe to hit far more often than the coarsest task
  needs; the endpoint itself decides what's due.
- **Time-boxed long-running subtasks** (search index rebuild, sitemap refresh, spam purge) via a
  `time() + N` deadline passed into the task, so a single hit can't run forever and block the lock
  for other scheduled hits.
- **DB-level mutex**, correct for any number of web/app server replicas.
- **Secret-token auth** over a public URL, with abuse logging — appropriate for an externally-poked
  endpoint that can't rely on OS-level trust the way a real crontab entry can.

## 2. Self-update mechanism (core/theme/plugin version updates)

There are **two separate update mechanisms** in this codebase, from different eras of the product:

### 2.1 Legacy manual updater — `Updates/Update X to Y/` (17 folders, X.Y sequential)

Each folder (`Update 4.0 to 4.0.1`, ... , `Update 5.0 to 5.1`) is a **self-contained, standalone
upgrade package** distributed to self-hosted customers, per `Updates/Update 5.0 to 5.1/How to update.txt`:
1. Admin puts the site in maintenance ("Shutdown from the admin panel").
2. Customer manually FTPs/uploads the folder's `Script/` contents over the existing install,
   explicitly preserving `content/backups`, `content/uploads`, `includes/config.php`.
3. Customer uploads and visits `update.php` (2311 lines in the 5.0→5.1 package) directly — this is
   a **self-contained wizard** (defines its own `ABSPATH`, loads `config.php`, checks
   PHP/extension/`.htaccess`/writability requirements, verifies the license key via a dedicated
   `verify_licence` AJAX step) that runs the DB structure changes for that one version step and
   then must be deleted by the customer.
4. Admin takes the site live again; delete `update.php`.

This is a **manual, file-replacement + single-script DB migration** model — no automatic
discovery, no rollback beyond the admin's own backups, one version hop per package. It predates
(or coexists as a fallback for) the in-app updater below. Treat this as **legacy/compat**, not the
system to emulate in a Laravel rebuild.

### 2.2 In-app "Update Center" — `functions-updates.php` (the real system to study)

This is a full staged-deployment pipeline, callable from the admin panel, that talks to a **vendor
API** (`updates_api_url()`, line 380 → `https://zamblek.com/api/v1/...`) using the site's license
key + domain for auth.

**Detection** (`updates_check()`, line 529, run hourly from cron):
1. Requires `licence_host_trusted()` (domain-bound license check elsewhere).
2. POSTs installed core version, PHP version, DB server type/version, monetization-module
   presence, and every installed theme/plugin version to `updates/check`.
3. **Response signature verification** (`updates_validate_signature()`, line 436) — the response
   JSON (minus its own `signature` field) is canonicalized (`licence_ksort_recursive` +
   `JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE`) and checked with
   `openssl_verify(..., licence_public_key(), OPENSSL_ALGO_SHA256)` against an embedded public key
   (`includes/public.pem`). **The update server's response is cryptographically signed and
   verified before any of it is trusted** — a materially important security property: a MITM or
   compromised DNS cannot forge "you're up to date" or inject a malicious package URL without also
   forging an RSA-SHA256 signature.
4. Result cached to `content/backups/updates/available.json` with a `checked_at` timestamp;
   `updates_check_due()` re-checks only every 12h (43200s) unless forced.

**Staged install, resumable across requests** — `updates_start()` (line 923) creates a `job`
(persisted as JSON at `content/backups/updates/job.json` — **file-based job state, not a DB row**
during the run) and steps through named phases, each one checking `updates_time_left($start)`
(an 8-second budget) and persisting its cursor so a slow shared-hosting PHP timeout simply resumes
the same step on the next poll instead of restarting:

```
download → stage → verify → backup → before → swap → after → finish
                                          ↑
                              (failure at any step ≤ 'before' is cancel-safe;
                               failure after backup is taken is restore-safe)
```

- **download** (`updates_step_download`, line 1194): fetches the signed package URL(s) to
  `content/backups/updates/{job}/downloads/`.
- **stage** (`updates_step_stage`, line 1323 → `updates_stage_core`/`updates_stage_folder`):
  extracts into a `staging/` subdirectory first — **nothing touches the live site yet**. Entry
  names are filtered through `updates_core_entry_allowed()` (line 1298), the same
  traversal/symlink-safety family of checks used by the plugin/theme zip installers.
- **verify** (`updates_step_verify`, line 1558): checks target paths are writable
  (`updates_path_writable`, line 1538) before committing to a swap that could otherwise half-fail.
- **backup** (`updates_step_backup`/`updates_backup_database`, lines 1614, 1678): optional —
  gated by the `backup_db` flag passed to `updates_start()` — copies changed folders/files and
  can dump the DB first, into `content/backups/updates/{job}/backup/`. This is what makes
  `updates_restore()` (line 2000) possible afterward.
- **before**: last cancelable step.
- **swap** (`updates_step_swap`, line 1778) — the only irreversible-without-the-backup step:
  flips `updates_maintenance_on()` (writes `content/backups/updates/.maintenance`, which
  `updates_maintenance_check()` in the normal request path turns into a site-wide 503 "Briefly
  unavailable for scheduled maintenance" response, line 237), then does the actual
  move-old-aside/rename-new-into-place dance per theme folder, per core file (from a `files.txt`
  manifest, falling back to copy+rename if staging is on a different filesystem/disk than the
  live tree — correct cross-device-rename handling), deletes files listed in `deleted.json`
  (explicit removal list shipped in the package, not inferred), installs any bundled plugin
  updates via the **same** `plugin_install_zip()` used for manual plugin uploads, then invalidates
  OPcache and clears all theme `templates_compiled/` caches.
- **after** (`updates_step_after`, line 1888): applies new settings/DB changes (see §3) while
  still in maintenance mode.
- **finish** (`updates_finish`, line 1929): turns maintenance mode off, writes a permanent row to
  the `system_updates` DB table (see below), prunes old job directories (`updates_prune`, line 2199).

**Failure & rollback**: `updates_job_fail()` (line 1165) marks the job `failed` and records which
step failed (`failed_step`); `updates_job_status()` (line 858) tells the admin UI whether the job
is `restorable` (a `backup/` dir exists) and/or `cancelable` (failed at an early-enough step).
`updates_restore()`/`updates_step_restore()`/`updates_restore_database()` (lines 2000, 2022, 2109)
replay the backup directory and DB dump back into place — i.e. **this update system has a real,
tested rollback path**, not just a "hope the swap worked" model.

**`.maintenance` crash-safety**: `updates_maintenance_active()` (line 193) treats a maintenance
flag older than 900 seconds with `hold` not explicitly set as **stale and ignores it** — so a
crashed/killed update process can't permanently brick the site in maintenance mode; the site comes
back live automatically after 15 minutes unless the job explicitly set `hold = true` for a step
that must not be interrupted.

### Permanent audit table

```sql
CREATE TABLE system_updates (
  update_id, job_id, type ENUM('core','theme','plugin'),
  slug, version_from, version_to,
  status ENUM('done','failed','restored','canceled'),
  message, user_id, started_at, finished_at
)
```
This is the durable history (`updates_history()`/`updates_history_list()`, lines 2143, 2179);
the `job.json` file is only live/transient state for the *currently running* job. There is **no**
DB table tracking an in-progress job — by design, since the job must survive the DB connection
being briefly unavailable during a DB backup/restore step.

## 3. DB migration pattern during an update

Two complementary mechanisms, both schema-diffing rather than fixed "up/down migration files":

1. **`update_structure($sql, $from, $to)`** (line 41) — takes a raw multi-statement SQL dump
   (shipped inside the downloaded core package) and applies each statement, specially handling
   `CREATE TABLE` (forced to `IF NOT EXISTS`) and `DROP TABLE` (forced to `IF EXISTS`), and routing
   any `ALTER TABLE` through:
2. **`update_alter_table($table, $clauses)`** (line 74) — **introspects the live schema first**
   (`SHOW COLUMNS`, `SHOW INDEX`) and **drops any individual `ADD COLUMN`/`ADD INDEX`/`DROP COLUMN`/
   etc. clause that's already been applied** before running the `ALTER TABLE`. This makes the
   migration **idempotent/re-runnable** — critical because a resumed/retried update job might
   re-execute the same SQL block after a partial failure, and a naive `ALTER TABLE ADD COLUMN x`
   would fatal on the second attempt. It tries the whole clause list as one statement first, and
   only falls back to applying clauses one-by-one (continuing past ones already satisfied) if the
   batched version fails.
3. **Versioned script hooks**: `updates_scripts($dir, $from, $to)` (line 327) globs
   `includes/updates/*.php` for filenames that are bare version numbers (e.g. `5.0.1.php`) between
   `$from` (exclusive) and `$to` (inclusive), sorted via `version_compare`. Each matched file
   (`updates_run_script()`, line 351) is expected to `return` an array keyed by stage name
   (e.g. `['before' => fn() => ..., 'after' => fn() => ...]`) — **in this installation
   `includes/updates/` is currently empty** (only `index.html`), meaning no custom PHP migration
   logic is pending for the current version; the mechanism exists but has nothing queued right now.
   `updates_db_pending()` (line 303) is the gate: if `SYS_VER` > the DB-recorded version *and*
   there are matching scripts to run, a migration is pending; if the version differs but no scripts
   match, it just silently bumps the recorded DB version (no-op migration).

So the "migration" model is: ship a full SQL diff for structural changes (idempotent via live
introspection) **plus** optional versioned PHP callbacks for data migrations that SQL alone can't
express — conceptually close to Laravel's own migration files, just discovered by filename-version
instead of timestamp-prefix, and diffed against live `SHOW COLUMNS`/`SHOW INDEX` instead of tracked
in a `migrations` table.

## 4. Does maintenance mode relate to error display? (per brief, cross-check with functions-errors.php)

`updates_maintenance_check()` (line 223) is called early in the normal request bootstrap path (not
re-traced in `functions-errors.php` itself, which was covered by another agent) and, when a
maintenance flag is active, **short-circuits the entire request** before normal routing/error
handling would even run — returning a static 503 HTML page or a JSON error for AJAX/API requests
(`updates_maintenance_page()`, line 237), with `Retry-After: 15` and `Cache-Control: no-store`
headers so clients/CDNs don't cache the outage page. This is deliberately **separate from** the
app's normal exception/error-page rendering (`functions-errors.php`) — maintenance mode is a
pre-bootstrap gate, not an error condition being caught and rendered. `defined('SNGINE_UPDATING')`
is the escape hatch the updater itself uses to keep working while every *other* request sees the
503 page.

## 5. Laravel equivalent

| Sngine mechanism | Laravel equivalent |
|---|---|
| `cronjob.php` hit by an external pinger, DB `GET_LOCK` mutex, self-throttling daily/hourly blocks | **`php artisan schedule:run`** invoked by a single real OS/cron minutely entry (the standard Laravel pattern), with each task as a `Schedule::call(...)->withoutOverlapping()` (uses a cache-based lock, same purpose as the MySQL `GET_LOCK`) and `->daily()`/`->hourly()` instead of hand-rolled "due" checks. Drop the hash-auth-over-HTTP model entirely — Artisan's scheduler runs server-side, not via a public URL, removing that whole attack surface. |
| Time-boxed sub-tasks (`time() + N` deadlines) inside one cron tick | Split into **queued jobs** (`SearchIndexRebuildJob`, `SitemapRefreshJob`) dispatched by the scheduler instead of time-boxed inline loops — a queue worker has no 8-second shared-hosting-style constraint, so this entire "resume via deadline" pattern becomes unnecessary complexity in Laravel. |
| `do_action_safe('cron', ...)` plugin hook | Package service providers register their own `Schedule::` entries in their own `boot()` — no central "cron plugin hook" needed; this is a case where Laravel's package model is strictly better than the hook approach. |
| Signed update-check response (RSA/OpenSSL) | Keep this pattern as-is if a commercial self-update channel is in scope — implement with Laravel's own `Crypt`/`openssl_verify` equivalent, or a JWT (`firebase/php-jwt`) signed by the vendor's private key; don't weaken it. |
| File-based resumable `job.json` + step cursor | A `UpdateJob` **Eloquent model** with a `status`/`step`/`cursor` JSON column, driving a **queued, chained job pipeline** (`Bus::chain([Download::class, Stage::class, Verify::class, Backup::class, Swap::class, After::class])`) — Laravel's native retry/backoff/failed-job table replaces the hand-rolled resume-by-deadline logic, and gives you a UI-friendly `failed_jobs` audit trail for free. |
| Atomic folder swap with pre-swap backup-by-rename | Same pattern is still correct in PHP-on-a-filesystem terms — implement via Laravel's `Storage` facade against a local disk, same rename-old-aside/rename-new-into-place/restore-on-failure sequence. |
| `.maintenance` flag + crash-safe staleness timeout | Laravel ships **`php artisan down`/`up`** (writes `storage/framework/down`) which already supports a `--retry=` header and `allow` IP list; add the same "ignore if stale and not explicitly held" staleness check Sngine has, since vanilla `artisan down` does *not* auto-expire. |
| `update_alter_table()` introspect-then-diff idempotent ALTER | Laravel's own **migrations + migrations table** already solve "did this run yet" properly (one row per migration file) — this is one area where the Laravel-native approach (tracked migrations, `php artisan migrate`) is simply better engineering than Sngine's live-schema-introspection approach, which exists only because Sngine has no migrations table of its own. Carry over the *idempotency intent*, not the introspection mechanism. |
| `includes/updates/{version}.php` version-named data-migration scripts | Ordinary **timestamped Laravel migration files** (`database/migrations/2026_01_01_...php`) with `up()`callbacks for data transforms — same concept, standard tooling. |
| `system_updates` permanent audit table | Keep essentially as-is: an `updates` table logging `type, slug, version_from, version_to, status, message, user_id, started_at, finished_at` — good schema, portable as-is to Eloquent. |
| Legacy manual `Updates/Update X to Y/update.php` wizard | Not worth reproducing — Laravel deployments use real release artifacts (CI/CD, `php artisan migrate --force` during deploy) instead of a customer-run upload wizard. Document it as historical/legacy only. |

**Summary for the roadmap**: the in-app Update Center (§2.2) is the one subsystem in this whole
research pass that is already close to production-grade distributed-systems thinking (signed
responses, resumable staged jobs, crash-safe maintenance mode, tested restore path) — it is a good
reference for how carefully the Laravel deploy/migration tooling for this project should be
designed, even though the concrete mechanism (file-based job state, polling-based cron) should be
replaced with native Laravel queue/scheduler primitives rather than ported literally.
