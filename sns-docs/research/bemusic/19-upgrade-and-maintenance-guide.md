# BeMusic — Upgrade and Maintenance Posture (as built, from reverse-engineering)

Labels: VERIFIED / ASSUMPTION / RECOMMENDATION / UNRESOLVED.

## 1. Composer version-constraint discipline — mostly loose caret ranges, one exact pin

`composer.json` `require` block: 66 of 67 non-PHP dependencies use caret (`^`) ranges (e.g. `"laravel/framework": "^12.0"`, `"stripe/stripe-php": "^16.6"`, `"laravel/scout": "^10.6"`) — the conventional, reasonable Laravel-ecosystem default (accept non-breaking minor/patch updates automatically, block major-version jumps). One dependency is exact-pinned with no range operator at all: `"league/color-extractor": "0.4"`. VERIFIED by direct read of `composer.json`.

`"minimum-stability": "dev"` with `"prefer-stable": true` is set at the project level — this is itself the standard Laravel skeleton default (allows resolving to a dev/beta/RC release *only* if no stable version satisfies a constraint, but `prefer-stable` means it will always pick the stable one when available). Checked `composer.lock` for any package actually resolved to a `-dev`/`alpha`/`beta`/`RC` version string: **none found**. So this setting is currently inert/safe in practice, not a live risk — but RECOMMENDATION: re-verify this on every `composer update`, since the project-level setting would silently permit an unstable resolution if a dependency's maintainers ever stopped publishing stable tags that satisfy the constraint.

**Overall assessment:** reasonable, ecosystem-standard constraint hygiene. Not "pinned tightly" in the sense of exact versions everywhere, but not recklessly loose either (no un-prefixed `*` or `dev-master` constraints found). RECOMMENDATION for the new SNS platform: match this convention (caret ranges, `prefer-stable: true`), it is proportionate risk management.

## 2. Migration rollback discipline — `down()` present, but not universal

`grep -L "function down"` across `database/migrations/*.php` (105 files) found **11 migrations with no `down()` method at all** — these migrations are forward-only:
```
2025_07_17_114145_add_disabled_column_to_artists_table.php
2026_01_01_134917_rename_user_profiles_table_to_profile_details.php
2026_01_02_144233_sync_file_entry_models_from_previous_versions.php
2026_01_14_133648_delete_invalid_custom_seo_views.php
2026_01_22_114904_add_performance_index_to_track_plays_table.php
2026_03_02_144351_migrate_{albums,artists,genres,playlists,tracks}_table_to_support_multiple_providers.php (5 files)
2026_03_15_120000_convert_album_record_type_to_tinyint.php
```
The remaining 94 of 105 migrations do have a `down()` method (VERIFIED by the inverse of the same grep). Note the specific files missing `down()` skew toward **data-migration** migrations (renaming columns with data transformation, converting column types, deduplicating/deleting invalid rows, multi-step provider-migration scripts) rather than simple `create_table` migrations — which is the pattern you'd expect: a `down()` for "rename column back" is easy and cheap to omit accidentally, while a `down()` that correctly reverses a lossy data transformation (e.g. "convert record_type to tinyint", "migrate tracks to support multiple providers") is genuinely hard to write correctly and these teams chose not to attempt a fake one. Not independently verified whether any of the 94 present `down()` methods are *correct* (i.e., actually restore the prior schema/data losslessly) — that would require migration-by-migration data-flow tracing, out of scope for this pass. ASSUMPTION: presence of a `down()` method is not proof of correctness, only of intent.

RECOMMENDATION for the new SNS platform: follow `.claude/CLAUDE.md` rule 9 ("test rollback") literally rather than by the BeMusic sampling-based assumption above — every migration in the new platform should have its `down()` actually executed in a disposable environment as part of migration review, not merely present syntactically.

## 3. Framework/PHP version currency — current, actively maintained

- `laravel/framework`: `^12.0` — current major version as of this research (Laravel 12 released early 2026 per public release cadence; this is not a stale/EOL version).
- `php`: `>=8.2` — current supported PHP baseline, not an outdated floor.
- Laravel ecosystem packages (`fortify ^1.25`, `sanctum ^4.0`, `scout ^10.6`, `horizon ^5.3`, `pulse ^1.4`, `reverb ^1.4`, `socialite ^5.18`) are all current major versions for Laravel 12 compatibility, consistent with an actively maintained product, not a codebase frozen on an old stack. VERIFIED by reading `composer.json` version constraints; not independently verified against each package's actual latest-release numbers at time of writing (ASSUMPTION based on constraint shape being "current major, recent minor" rather than "ancient major").

## 4. Tooling configuration is out of sync with the actual stack — WEAKNESS, VERIFIED

`rector.php` (automated refactoring/upgrade tool config, read in full):
```php
$rectorConfig->sets([LevelSetList::UP_TO_PHP_80, LaravelSetList::LARAVEL_90]);
```
This targets **PHP 8.0** upgrade rules and **Laravel 9.0** rules, while `composer.json` requires **PHP ≥8.2** and **Laravel ^12.0** — the Rector config is at least two PHP minor versions and three Laravel major versions behind the actual stack it's configured to run against (and scoped only to `common/` — `$rectorConfig->paths([__DIR__ . '/common'])` — so `app/` isn't covered by Rector at all). This is a concrete, low-risk-to-fix but real signal of **maintenance drift**: a code-modernization tool was configured once and not kept in step with subsequent framework upgrades, meaning it is not currently doing useful work toward the project's actual target (Laravel 12/PHP 8.2+ idioms) — running it today would at best be a no-op and at worst suggest "improvements" based on an obsolete baseline.

RECOMMENDATION: for the new SNS platform, if Rector (or any static-analysis/refactoring tool) is adopted, add a lightweight recurring check (e.g. a line in the upgrade checklist, or a CI assertion comparing the tool's configured target version against `composer.json`'s constraint) so this specific drift doesn't recur.

`.oxlintrc.json` (JS/TS linter config, 33KB) and `.prettierrc.yaml`/`.prettierignore` indicate a modern frontend tooling setup (oxlint is a fast Rust-based ESLint alternative) — consistent with the Vite/TypeScript frontend stack seen in `package.json`/`vite.config.ts`/`tsconfig.json`. Not deeply audited rule-by-rule; flagged only as evidence of an actively maintained frontend toolchain, parallel to the backend's Composer currency. ASSUMPTION of "current" based on oxlint's existence as a tool choice (a project frozen in the past would more likely still be on plain ESLint).

## 5. Upgrade/update mechanism for end users — self-contained updater pipeline (VERIFIED, product concern not platform concern)

`common/foundation/src/Core/Install/Updater/Steps/{Prepare,DownloadUpdate,ExtractUpdate,MoveNewFiles,Finalize}Step.php` plus `UpdateApp.php`, `UpdateController.php`, `Commands/{CheckIfUpdateAvailableCommand,RunUpdateActionsCommand,UpdateAppCommand}.php` implement a full update pipeline: check for a new version against the vendor's license/update server, download the new release zip, extract it, move new files into place, run `UpdateActions` (presumably per-version data/schema fixups), finalize. This is a **CodeCanyon-script-specific concern** (self-hosted customers who bought a license and need an in-app "Update" button) — not something the new SNS platform, which this project owns and deploys itself, needs to replicate. Noted here only so it's not mistaken for a generic "Laravel app deployment/CI" pattern worth reusing; the new platform's own deployment path is covered by the `deployment-devops` skill and `engineering/implementation-roadmap.md`, and should follow normal CI/CD + `php artisan migrate` conventions instead.

## 6. Breaking-change risk areas if BeMusic itself were upgraded further (not applicable to the new SNS directly, but documents the reference system's own debt)

- The `rector.php` drift (§4) means any future Laravel major-version upgrade of BeMusic itself would not get automated-refactoring help calibrated to the actual jump required.
- `SPOTIFY_USE_DEPRECATED_API` (file 16 §2) represents an external-API breaking change BeMusic is mid-migration on, with no committed removal date — a live example of exactly the kind of flag `.claude/CLAUDE.md`'s "legacy weak-hash password fallback" warning generalizes from (temporary compatibility shims need a removal date, not just a toggle).

## Summary for the new SNS platform

Nothing here suggests BeMusic's *current* dependency/version posture is unsafe to use as an architectural reference (Laravel 12/PHP 8.2+ is current, no unstable package resolutions, reasonable caret constraints). The two actionable lessons are procedural, not about BeMusic's present state: (1) keep static-analysis/refactoring tool configs (Rector or equivalent) in step with the real framework/PHP target as the new platform upgrades over time, and (2) require every migration's `down()` to be both present and actually tested, not merely present — BeMusic shows both omissions can creep in even in an otherwise current, well-dependency-managed codebase.
