---
name: debugging-maintenance
description: Use when diagnosing a bug or planning ongoing maintenance for the independent SNS platform — follows the mission's troubleshooting protocol, with specific root-cause categories informed by the verified failure patterns found across the Sngine v5.1 research.
---

# Debugging & maintenance

## Purpose

Apply a disciplined root-cause process to any bug on the independent SNS platform, and recognize the specific recurring failure-pattern categories this research verified in a platform of this shape.

## When to activate

- Any reported bug or unexpected behavior.
- Any "why is this slow" investigation (pair with `performance-optimization` skill).
- Planning ongoing maintenance work or triaging technical debt.

## Troubleshooting protocol (project operating rule)

1. Reproduce the issue.
2. Collect relevant logs.
3. Identify the root cause.
4. Trace dependencies.
5. Determine whether the issue is architectural, database-related, security-related, or application-related.
6. Implement the smallest safe correction.
7. Run regression tests.
8. Document the cause and solution.

Never hide an error with a temporary workaround without explaining the underlying issue — this is a hard project rule, not a style preference.

## Recurring root-cause categories (verified from this research — check these first)

- **"Which layer owns this logic" confusion.** The most common root cause in a codebase with Sngine's shape (global state, god-object) is logic living in the wrong place — a validation check in a service, a business rule in a controller. Before debugging deeper, confirm each layer (Route → FormRequest → Controller → Service → Model/Event) is doing only its own job.
- **The same mistake repeated at multiple call sites.** Sngine's ffmpeg escaping inconsistency (2 of 4 call sites unescaped) and its monetization code's inconsistent error handling (`ads.php` fatals ungracefully while `wallet.php`/`packages.php` degrade to 404 when the module is missing) both show the same pattern: a fix applied at one call site but not propagated to its siblings. When a bug is found, always grep for the same pattern elsewhere before closing it.
- **Cost-scales-with-user-data bugs disguised as "it's slow for some users."** If a performance bug only affects specific users, check whether the cost scales with *their* data size (connection count, message count) rather than system load — this is the exact shape of the reference platform's #1 scaling risk.
- **Silent degraded/fake data.** A dashboard or feature showing plausible-looking but fake/sample data (Sngine's admin dashboard when the monetization module is absent) is a maintenance trap — always make a degraded/fallback state visibly distinguishable, and when debugging "the numbers look wrong," check whether you're looking at a fallback path first.
- **Missing composite index, not missing index.** A "why is this table slow now that it's big" bug is very often an index that exists but doesn't match the actual query's column order/predicates — check `EXPLAIN` before assuming a new index is needed from scratch.

## Implementation guidelines (maintenance)

- Treat the `engineering/technical-debt.md` list as a living document — update it as debt is paid down or new debt is identified, don't let it go stale.
- When fixing a bug, check whether it's listed in `engineering/security-audit.md` or `technical-debt.md` already (a known, tracked issue) before re-diagnosing from scratch.

## Database considerations

See `database-architecture` skill. Maintenance-specific: before altering a live table, check for the FK/constraint gaps this research found typical of hand-rolled integrity — don't assume the DB will catch an orphaned-row bug; verify with a query.

## Security requirements

- Any bug fix touching auth, authorization, money, or uploads gets the same review bar as new code in those areas (see `authentication-security`, `media-management` skills) — a "small fix" in a sensitive area is not exempt from review.

## Common failure patterns to avoid

- Patching the symptom at the one reported call site without checking for siblings (the recurring theme above).
- Hiding an error with a try/catch that swallows it instead of fixing or clearly logging the root cause.
- Debugging against production data/config instead of a reproducible local/staging case.

## Debugging procedures (this skill's core content — see protocol above)

## Testing requirements

- Every bug fix ships with a regression test reproducing the original failure.
- If the bug was a repeated-pattern mistake (see above), the regression test (or a static check) should cover the sibling call sites too, not just the one originally reported.

## Documentation requirements

- Document the root cause (not just the fix) in the PR/commit, and update `sns-docs/troubleshooting/` for any non-obvious class of bug likely to recur.

## Cross-system update (BeMusic, 2026-12-29)

Laravel BeMusic's research pass (`sns-docs/research/bemusic/`, compared in `sns-docs/architecture/cross-system-analysis/10-anti-patterns.md`) confirms the "same mistake repeated at multiple call sites" category isn't Sngine-specific — it's what happens whenever a correct pattern exists *somewhere* in a codebase without being structurally enforced everywhere it applies:

- **"The correct pattern is used elsewhere in this codebase" is not evidence a given call site is safe.** BeMusic allow-lists mass-assignable fields correctly in `TrackController`/`AlbumController` but not `PlaylistController`; it disables TLS verification in two independent, unrelated call sites (a download controller and a websocket-provider client). When investigating a bug in one of these shapes, always check every structurally-similar call site in the same codebase, not just the reported one — exactly the Sngine ffmpeg-escaping lesson already in this skill, now confirmed in a second, better-organized codebase.
- **A permission/config system with two overlapping representations is itself a bug-prone design, even before any specific bug is found.** BeMusic's foundation package has both an inline JSON `permissions` blob on roles and a normalized polymorphic grant table — two sources of truth for one concept. When debugging "why doesn't this permission check work," check whether the system you're debugging has more than one representation of the same fact before assuming the bug is in the logic rather than in a sync gap between representations.
- **A route-level "authenticate if possible" posture turns a missing per-action check into a silent security bug, not a loud one.** BeMusic's `optionalAuth:sanctum` pattern meant a broken auth check (`$this->middleware('auth')` called from inside an action, a documented no-op) produced no error, no 401 — just quietly-unauthenticated access. When debugging unexpected access-control behavior, check the route group's own default posture first, not just the specific Policy/Gate call that looks wrong.

## References

- `engineering/technical-debt.md`, `engineering/security-audit.md`, `engineering/performance-analysis.md` — the known-issue trackers this skill cross-references.
- Root `.claude/CLAUDE.md` — the full troubleshooting protocol as a project-wide rule.
- `sns-docs/research/bemusic/13-security-analysis.md`, `16-code-quality-and-technical-debt.md` — BeMusic's independently verified findings.
- `sns-docs/architecture/cross-system-analysis/10-anti-patterns.md` — the direct comparison this update summarizes.
