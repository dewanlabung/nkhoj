---
name: technical-documentation
description: Use when writing or updating documentation, ADRs, or the engineering knowledge base for the independent SNS platform — defines where new findings/decisions belong across .claude/skills, sns-docs/, and engineering/, keeping the knowledge base accurate as the project evolves.
---

# Technical documentation

## Purpose

Keep the engineering knowledge base (`.claude/skills/`, `sns-docs/`, `engineering/`) accurate, non-duplicated, and useful for future sessions as the independent SNS platform is built — this is explicitly a long-term responsibility, not a one-time deliverable.

## When to activate

- After any significant architectural or feature change.
- When a new finding (bug, security issue, performance bottleneck) is confirmed.
- When a design decision is made that future contributors would otherwise have to re-derive.
- Periodically, to check the knowledge base hasn't drifted from the actual codebase.

## Where things belong (the knowledge base's own structure)

- **`.claude/skills/<topic>/SKILL.md`** — durable, reusable guidance: architectural principles, implementation patterns, security/testing requirements for a topic area. Update when a principle changes or a new recurring pattern is identified; don't put one-off findings here.
- **`sns-docs/architecture/`, `database/`, `security/`, `api/`, `modules/`, `deployment/`** — the detailed, file:line-cited reverse-engineering record of the reference platforms (Sngine and, as of 2026-12-29, Laravel BeMusic) and, going forward, the record of this platform's *own* architecture as it's built. Update a module doc when that module's actual implementation is built, so it stops being "what the reference system does" and becomes "what this platform does, and why it differs."
- **`sns-docs/research/bemusic/`** — the numbered BeMusic deep-dive (framework, lifecycle, routing, auth, database, frontend, API, media, security, performance, patterns, tech debt, extension/upgrade guides) — same role as `sns-docs/modules/`/`architecture/` etc. but kept as its own subtree since it was produced as one coherent research pass across a second reference system, per the directory structure the mission specified.
- **`sns-docs/architecture/cross-system-analysis/`** — the direct Sngine-vs-BeMusic comparison (architecture, framework, auth, database, business logic, features, security, performance, reusable patterns, anti-patterns, unified-architecture proposal). This is where a "which of the two reference systems got X right" question gets answered — don't re-derive a comparison that already lives here.
- **`sns-docs/decisions/`** — Architecture Decision Records for significant design choices (per the mission's ADR requirement) — one file per decision, stating the context, the decision, and the alternatives considered.
- **`sns-docs/research/`** (top-level, not `research/bemusic/`) — exploratory findings and verification reports that haven't yet become a settled decision, e.g. `sns-docs/research/sngine-documentation-verification-report.md`.
- **`sns-docs/troubleshooting/`** — non-obvious bug classes and their root causes, for future debugging (see `debugging-maintenance` skill).
- **`engineering/*.md`** — the cross-cutting executive-level documents: `system-inventory.md`, `feature-mapping.md`, `database-analysis.md`, `algorithm-patterns.md`, `security-audit.md`, `performance-analysis.md`, `technical-debt.md`, `implementation-roadmap.md`. These are living documents — update them as modules are actually built, marking roadmap items done and noting any deviation from the original plan (with rationale), rather than letting them freeze at the initial-research snapshot.
- **`.claude/CLAUDE.md`** — concise, project-wide operating instructions only. Detailed technical knowledge belongs in skills/docs, not here — keep it short enough that it's actually read.

## Implementation guidelines

- Never create fictional knowledge or claim to have learned something without inspecting the relevant source — every claim in this knowledge base should trace to an actual file:line reference or a verified test/measurement.
- When documenting a finding from Sngine's source, describe architecture/algorithms in your own words with citations; never reproduce large verbatim code blocks (Sngine is licensed commercial software — see `sns-docs/architecture/overview.md`'s licensing note).
- When a roadmap item (`engineering/implementation-roadmap.md`) is completed, update its status and link to the actual implementation, rather than leaving the roadmap as a static plan disconnected from reality.

## Database considerations

N/A directly, but: any database design decision significant enough to deviate from the `database-architecture` skill's defaults gets an ADR entry.

## Security requirements

- Documentation must never include real credentials, API keys, or tokens, even as "examples" — use obviously-fake placeholders.
- A security finding (like the ones in `engineering/security-audit.md`) stays in the audit doc until verifiably fixed, then gets marked resolved with the fixing commit/PR referenced — never silently deleted, so the audit remains a true historical record.

## Common failure patterns to avoid

- Letting `engineering/implementation-roadmap.md` or `technical-debt.md` go stale while the actual codebase moves on, so the knowledge base misleads rather than helps.
- Duplicating the same finding across multiple files with no cross-reference, so an update to one is missed in the others.
- Writing a SKILL.md or doc that restates obvious framework behavior instead of capturing the non-obvious, project-specific lesson.

## Debugging procedures

If a future session finds the knowledge base disagrees with the actual code (e.g., a doc says a module works one way but the shipped code works differently), treat the code as authoritative, and correct the doc — don't assume the doc is right because it's older.

## Testing requirements

N/A directly — documentation isn't unit-tested, but a doc describing a security/performance finding should be re-verified against current code before being cited in a new decision, since code changes over time.

## Documentation requirements (this skill's own content, see "Where things belong" above)

## Cross-system update (BeMusic, 2026-12-29)

When a second (or later, third+) reference system is researched, its findings get their own `sns-docs/research/<system>/` subtree (don't interleave a new system's findings into the first system's numbered docs) plus a `sns-docs/architecture/cross-system-analysis/` (or equivalently-named) comparison set once more than one system has been researched — this keeps each system's own citations unambiguous while still producing a single synthesized recommendation. When a prior finding turns out to need correction in light of new evidence (e.g., this pass corrected `sns-docs/architecture/request-routing.md`'s admin.php case-count from an overstated ~450 to a verified 280, per `sns-docs/research/sngine-documentation-verification-report.md`), edit the original doc in place with a brief inline note of when/why it was corrected — don't leave the old, wrong number standing alongside a separate "actually it's X" note elsewhere.

## References

- `engineering/system-inventory.md` — the baseline inventory this knowledge base started from.
- All `sns-docs/` and `engineering/` files — the corpus this skill governs the maintenance of.
- `sns-docs/research/sngine-documentation-verification-report.md` — an example of this skill's "verify, don't just trust" principle applied to the knowledge base's own prior output.
