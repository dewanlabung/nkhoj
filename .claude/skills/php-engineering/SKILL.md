---
name: php-engineering
description: Use for general PHP code quality, modern-PHP idioms, and avoiding the procedural/global-state patterns found in Sngine v5.1 when writing any PHP code for the independent platform (Laravel or supporting tooling/plugins).
---

# PHP engineering

## Purpose

Keep PHP code written for the independent platform idiomatic, modern, and testable — using Sngine v5.1's codebase (verified PHP ^8.2+/8.4, procedural core) as a concrete study in both what to avoid and a few things it does well.

## When to activate

- Writing any PHP file outside of generated framework boilerplate.
- Reviewing a PR for PHP code quality.
- Writing a Composer package, Artisan command, or standalone script.
- Evaluating whether to reuse a third-party PHP library Sngine already depends on (see dependency list in `engineering/system-inventory.md`).

## Architectural principles

- **Procedural-with-globals is the pattern to avoid.** Sngine's `includes/functions.php` (4,438 lines) and the trait-pile `User` class both lean on global mutable state. Modern PHP (8.2+) has typed properties, enums, readonly properties, first-class callable syntax — use them; don't write 2015-era procedural PHP in a 2026 codebase.
- **Strict types.** `declare(strict_types=1);` at the top of every new file is non-negotiable for a from-scratch codebase — Sngine's legacy core predates this convention.
- **Exceptions, not error codes/globals.** Sngine has a real `exceptions.php` and uses try/catch in bootstrap — follow that pattern (it does this one well), not ad-hoc `$error` globals.

## Implementation guidelines

- Prefer typed value objects/enums over magic string discriminators. Sngine's `posts.post_type` is a free-text string with no DB-level or PHP-level enum — exactly the pattern to avoid; use a native PHP `enum` backed by a DB string/int column with a cast.
- Prefer Laravel's `Collection`/Eloquent query builder over hand-rolled SQL string concatenation — Sngine's `newsfeed_sources_clause()` builds a literal `IN(...)` SQL fragment from PHP arrays, which is both a maintenance and (if not parameterized correctly everywhere) an injection risk pattern to never reproduce.
- When writing any file-system/shell interaction (image/video processing, backups), always use `symfony/process` or Laravel's `Process` facade with explicit, escaped arguments — never raw `shell_exec()`/`exec()` with interpolated strings. Sngine's `functions-ffmpeg.php` has two call sites that correctly escape and two that don't (`security-audit.md`) — that inconsistency is exactly the class of bug to design out structurally by never allowing the unescaped form to exist.

## Database considerations

- Use Eloquent/query builder parameter binding exclusively; never string-interpolate user input into SQL, even for "trusted" internal IDs.
- Money: always `decimal` columns + a dedicated money value object (or `brick/money`), never float or `varchar`. Sngine has both float balance columns on `users` and `varchar(32)` amount columns in payment tables — both are mistakes this platform should not repeat.

## Security requirements

- Every uploaded file validated by content-sniffing (`finfo`/magic bytes), not extension alone — Sngine validates photos correctly (via GD/Imagick decode) but videos/audio/generic files by extension allow-list only (`sns-docs/modules/media-engine.md`).
- Never pass unescaped user-influenced strings to `shell_exec`/`exec`/`proc_open`.
- Use `password_hash`/`password_verify` exclusively; never retain a legacy hash fallback (Sngine's MD5 fallback, `security-audit.md`, is the top finding in the whole audit — a direct lesson for any migration/legacy-account-import code this platform writes).

## Common failure patterns to avoid

- "Just one more global" — the path by which Sngine's codebase arrived at a 4,438-line function file and a 6,326-line class.
- Silent `@`-suppressed errors or blanket `error_reporting(0)` in production without structured logging to replace it.
- Copy-pasting a near-identical table/class for each new "type" instead of using a polymorphic/enum pattern (the 14 near-identical category tables finding in `engineering/database-analysis.md`).

## Debugging procedures

- Reproduce with `strict_types` and full error reporting on locally; never debug against a production-mode (suppressed-error) environment.
- For any shell-exec-adjacent bug, first check whether arguments are escaped — this is a recurring class of bug per the ffmpeg finding above.

## Testing requirements

- PHPUnit/Pest feature + unit tests for all non-trivial logic.
- Static analysis (PHPStan/Larastan at a meaningful level) as a CI gate, not optional.

## Documentation requirements

- PHPDoc on any method whose purpose isn't obvious from its name/types; skip boilerplate docblocks that just restate the signature.

## Cross-system update (BeMusic, 2026-12-29)

BeMusic (Laravel 12, `sns-docs/research/bemusic/`) is modern PHP throughout — no equivalent of Sngine's procedural/global-state core — which confirms the baseline above is achievable in practice, not just in theory. Its own gaps are narrower but real:

- **Raw SQL string interpolation still shows up even in otherwise-modern code**, just at smaller scale than Sngine's `newsfeed_sources_clause()`: `UserLibraryTracksController::removeFromLibrary` and a comment-loading query both interpolate values into SQL directly rather than binding them (currently safe only because inputs happen to be pre-validated elsewhere — treat that as fragile, not safe, and bind parameters unconditionally).
- **Never disable TLS certificate verification**, even for "just this one outbound integration." BeMusic disables `verify_peer` in two independent places (a remote-file-download controller and its websocket-provider API client) — the inconsistency is the lesson: a convenience shortcut taken once tends to get taken again elsewhere in the same codebase.
- **A `$guarded = []` model is only as safe as every controller that touches it.** BeMusic correctly allow-lists fields in most controllers but not all (see `laravel-architecture` skill's cross-system update) — prefer `$fillable` with an explicit field list, or validated-fields-only assignment, as the default, not `$guarded = []` plus hoped-for controller discipline.
- **Testing is not a given just because the framework supports it well.** BeMusic's `tests/` directory contains only Laravel's unmodified skeleton stubs — essentially zero real coverage despite a mature, testable architecture. A good architecture doesn't write its own tests; budget for them explicitly per the `testing-quality` skill.

## References

- `engineering/system-inventory.md` — full Composer dependency list with one-line purpose for each (useful before adding a new library — check if an equivalent is already a project dependency).
- `engineering/security-audit.md`, `engineering/technical-debt.md` — concrete anti-patterns this skill exists to prevent.
- `sns-docs/research/bemusic/13-security-analysis.md`, `16-code-quality-and-technical-debt.md` — BeMusic's independently verified findings.
- `sns-docs/architecture/cross-system-analysis/07-security-comparison.md`, `10-anti-patterns.md` — the direct comparison this update summarizes.
