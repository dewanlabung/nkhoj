---
name: testing-quality
description: Use when writing or reviewing tests for the independent SNS platform, or deciding what level of test coverage a feature needs — grounded in the mission's operating rule that no feature is complete without tests, and in the specific risk classes verified in the Sngine v5.1 research (auth, money/ledger, authorization, feed scale).
---

# Testing & quality

## Purpose

Ensure every feature on the independent SNS platform has the right kind and level of test coverage before being considered complete, with priority given to the specific risk classes this research verified as high-consequence in a platform of this shape.

## When to activate

- Before marking any feature "done."
- Writing a new Service, Policy, Controller, or Model with non-trivial logic.
- Reviewing a PR for test coverage.
- After a bug is found (regression test requirement).

## Architectural principles

1. **Never claim a test passed unless it was actually executed.** This is a hard project rule (see root `CLAUDE.md`), not a suggestion — report only verified results.
2. **Match test type to risk, not to convenience.** Unit tests for isolated logic (ranking functions, privacy-resolution functions); feature tests for full HTTP request/response cycles; integration tests for anything crossing a real boundary (payment gateway, AI provider, storage); security/authorization tests for every Policy; load/performance tests specifically for feed, messaging, and realtime (the three areas `engineering/performance-analysis.md` flags as unmeasured risk).
3. **Every important feature needs tests before being considered complete** — this is explicit in the mission's testing requirements, not optional for "small" features either, though the depth should match the risk.

## Priority test classes (derived from this research's verified findings)

- **Auth/authorization negative cases.** Every login/session/2FA flow and every Policy needs a test proving the *wrong* actor is rejected — this is where Sngine's one real gap (the MD5 fallback) and its generally-sound-but-scattered authorization pattern both live.
- **Money/ledger concurrency.** Any wallet/balance mutation needs a test simulating concurrent writes to the same balance, given this is identified as the single biggest architectural risk class found in the reference platform's monetization design.
- **Social-graph state transitions.** Every friend-request/follow/block transition and its side effects (or deliberate lack of side effects) needs a unit test — this is where ambiguity (e.g., "does unfriending also unfollow?") causes silent behavior drift if untested.
- **Feed/privacy filtering.** A post fanned out (or cached) before a block/privacy change takes effect must still be correctly filtered at read time — test this explicitly, don't assume fan-out-time filtering is sufficient.
- **Upload content validation.** Every accepted media type needs a test with a deliberately mismatched extension/content pair, not just the happy path — this is the concrete fix for the one real validation gap found in the reference platform.
- **Rate limiting.** Every short-code verification endpoint and every public write/search endpoint needs a test confirming the limit actually triggers.

## Implementation guidelines

- Use `RefreshDatabase` (or a fast equivalent) for feature tests touching the DB; don't test against a shared/mutating dev database.
- Factory-based test data, not hand-written fixtures, for anything beyond a handful of rows.
- Mock external services (payment gateways, AI providers, push providers) in unit/feature tests; reserve real sandbox/test-mode calls for a small number of explicit integration tests.

## Database considerations

- Every migration gets a rollback tested in CI, not just forward-migrate.

## Security requirements

- A security review (not just automated tests) is required before any auth-adjacent or payment-adjacent PR merges, per the mission's operating rules — automated tests catch regressions, they don't substitute for a human threat-model pass on new logic.

## Common failure patterns to avoid

- Testing only the happy path for a feature whose risk is entirely in the edge cases (auth, money, privacy).
- Treating "the feature works when I clicked through it" as equivalent to "it has tests" — manual verification and automated regression protection are both needed, they're not substitutes for each other.
- Skipping a negative-case test because "that path obviously can't happen" — several of the reference platform's real findings (MD5 fallback, missing rate limits) are exactly the kind of thing that "obviously can't happen" until it does.

## Debugging procedures

When a bug is found: reproduce it with a failing test first, fix the code, confirm the test now passes, then check whether the same class of bug exists elsewhere in the codebase (the reference research repeatedly found the *same* mistake pattern at multiple call sites — e.g., 2 of 4 ffmpeg calls unescaped while 2 were fine).

## Testing requirements (meta)

- CI must run the full test suite plus static analysis (PHPStan/Larastan) plus a migration-rollback check on every PR.
- No PR merges with reduced test coverage on a security- or money-adjacent file without an explicit justification in the PR description.

## Documentation requirements

- Document *why* a given test exists if it's guarding against a specific historical bug class (e.g., "this test exists because Sngine's reference research found X failure mode") — this keeps the test's intent legible to future maintainers.

## Cross-system update (BeMusic, 2026-12-29)

Laravel BeMusic (`sns-docs/research/bemusic/16-code-quality-and-technical-debt.md`) is the starkest confirmation yet of this skill's core premise: it's a modern, well-organized Laravel 12 app with a genuinely testable architecture (thin controllers, single-action services, contract-based infrastructure) — and its `tests/` directory contains **only the unmodified Laravel skeleton stubs**. Essentially zero real coverage for auth, billing, uploads, or any domain logic, despite having none of Sngine's excuses (no framework, no global state) for why testing would be hard.

7. **A good architecture does not write its own tests.** Don't let "this codebase is clean/testable" become a reason to defer writing tests — BeMusic proves the two are unrelated. Budget test-writing time into every module's definition of done, regardless of how clean the surrounding code looks.
8. **A bug found in one reference system by evidence, not assumption, is still a priority test class.** This pass found several BeMusic-specific issues by direct code reading that neither prior audit predicted (an SSRF via unvalidated server-side URL fetch, a mass-assignment gap isolated to one controller, a webhook check that fails open) — add "server-side fetch of a user-supplied URL" and "every mass-assignable model, individually" to the priority list above; don't assume a security audit from one pass generalizes to every endpoint without a dedicated test.

## References

- `engineering/security-audit.md`, `engineering/technical-debt.md`, `engineering/performance-analysis.md` — the source of every priority test class above.
- Root `.claude/CLAUDE.md` — the project-wide testing operating rules.
- `sns-docs/research/bemusic/16-code-quality-and-technical-debt.md`, `13-security-analysis.md` — BeMusic's independently verified test-coverage and security findings.
- `sns-docs/architecture/cross-system-analysis/10-anti-patterns.md` — the direct comparison this update summarizes.
