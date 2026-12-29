---
name: social-graph
description: Use when designing or implementing friends, followers, blocking, groups, pages, or events membership models for the independent SNS platform — grounded in a verified trace of Sngine v5.1's social-graph and community-membership data models.
---

# Social graph

## Purpose

Implement friend/follow/block relationships and community (groups/pages/events) membership with semantics that are deliberately chosen, not accidentally inconsistent — using the verified Sngine v5.1 model as a reference for both reusable patterns and specific gaps to fix.

## When to activate

- Designing friend/follow/block data models or APIs.
- Designing groups/pages/events membership, privacy, or admin-role logic.
- Reviewing a PR touching any of the above.
- Debugging a "why can/can't this user see that" privacy question.

## Architectural principles (verified from Sngine)

1. **Friendship and follow are different relations; decide the semantics explicitly.** Sngine models friendship as one symmetric `friends` row per pair with a `status` (pending/accepted/declined) requiring mutual accept, and follow as a fully independent, one-directional `followings` table. The two are auto-toggled alongside friend-request send/accept/decline/cancel, but *not* on unfriend (`sns-docs/modules/social-graph.md`) — an inconsistency worth deciding deliberately for this platform rather than inheriting by accident. Document the chosen rule (e.g., "unfriending also unfollows" or "unfriending does not affect follow state") and enforce it in one place.
2. **Blocking should be asymmetric at write time, symmetric at read time.** Sngine stores blocks one-directional but reads them as mutual (both sides hidden from each other) — a sound pattern: a block record only needs to exist on the blocker's side, but every visibility check (feed, profile, search, messaging) must treat it as bidirectional.
3. **"Friends-only" visibility should resolve through one function.** Sngine's `check_privacy()` for friends-only content falls back to one-directional follow membership when the friends feature is disabled (`includes/class-user.php:3128-3138`) — a deliberate, documented fallback, not an accident. Whatever this platform's privacy rule is, it must be a single, named function every feature calls, never reimplemented per-feature.
4. **Groups, Pages, and Events share a *pattern*, not a table.** All three route membership/admin mutations through one generic dispatcher in Sngine (`connect_run()`), and both Groups and Pages share a `*_admins` flat join table + single immutable "super admin" column — but their membership semantics diverge sharply: Pages have no privacy column at all (always public, instant "like"), Groups gate joining behind approval + optional screening questions, and Events use three independent combinable booleans (`is_invited`/`is_interested`/`is_going`) rather than one state. **Do not force these into one polymorphic membership table** — the semantics are genuinely different; instead share a `HasAdmins` trait/interface and keep distinct membership models per community type.
5. **Enforce structural invariants in the database, not in scattered `if` guards.** Sngine's "super admin can never be demoted" rule for Groups/Events is enforced only by `if` checks scattered across the codebase, not a DB constraint (`sns-docs/modules/groups.md`). Enforce single-owner invariants with a unique constraint + a model event that rejects the mutation, not hope.

## Implementation guidelines

- `friends` pivot: `user_id`, `friend_id`, `status` enum, unique on the pair (store canonically, e.g. lower id first, to avoid duplicate reverse rows).
- `followings`: simple one-directional pivot, no status needed (a follow is binary).
- `blocks`: one-directional storage, a global query scope (or a `BlockedPolicy`) applied everywhere visibility is checked, not re-implemented per query.
- Groups/Pages/Events: separate membership models sharing a `HasAdmins` trait; Groups gets a `groups_questions`/`group_member_answers`-equivalent screening table if the product needs join-gating; Events gets three boolean/enum RSVP columns on the membership pivot, not a single state column (Sngine's model here is actually the right call — simpler and correct for self-service RSVP).
- Forums should stay structurally independent of Groups/Pages/Events (confirmed zero cross-references in Sngine) unless the product explicitly wants forum-per-group — don't force a relationship that doesn't serve a real feature.

## Database considerations

See `database-architecture` skill. Social-graph-specific: index `friends`/`followings`/`blocks` on both directions of the pair; the `friends` table in Sngine is missing the composite index pattern its own sibling table (`dating_matches`) uses correctly — don't repeat that inconsistency.

## Security requirements

- Every "can user A see user B's content" check must route through the one privacy-resolution function (principle 3) — this is the most common source of IDOR-style visibility bugs when reimplemented ad-hoc per feature.
- Blocked-user checks must be applied before any query returns data, not filtered client-side.

## Common failure patterns to avoid

- Reimplementing "is this friends-only post visible to this viewer" logic separately in the feed query, the single-post page, and the search index — exactly the kind of duplication that makes a privacy rule drift out of sync.
- Forcing Groups/Pages/Events into one shared membership table because they "look similar" — their actual semantics (verified above) are different enough that this creates more special-casing than it saves.
- Enforcing an ownership/admin invariant only in application code with no DB backstop.

## Debugging procedures

- "User sees content they shouldn't" → check which of the (ideally one) privacy functions was actually called at that code path, and whether a block was checked.
- "Group/Page/Event admin state looks wrong" → check whether the mutation went through the shared dispatcher/service, or bypassed it with a direct model update that skipped the invariant check.

## Testing requirements

- Unit test every friend-request state transition (send/accept/decline/cancel) and its effect (or lack of effect) on follow state, matching whatever rule this platform documents.
- Test that a block is correctly bidirectional in every visibility surface (feed, search, profile, messaging), not just the one it was built for.
- Test the single-owner invariant: attempt to demote/remove the sole Group/Event admin and confirm rejection.

## Cross-system update (BeMusic, 2026-12-29)

Laravel BeMusic (`sns-docs/research/bemusic/`) has no friends/followers graph and no Groups/Pages/Events — it offers no alternative reference for the state-machine design above, which remains Sngine-sourced (`sns-docs/architecture/cross-system-analysis/05-business-logic-comparison.md`). It does contribute two adjacent, genuinely reusable pieces:

6. **Model reactions/attachments as per-behavior polymorphic pivots, not a bolt-on column or a single shared table.** BeMusic's `likeable`/`commentable`/`repostable`/`taggable` pivots (each with a composite UNIQUE index) are the pattern to use for this platform's own likes/reactions/saves once the social graph itself is designed — cleaner than retrofitting reaction columns onto whatever table a feature happens to touch.
7. **A generic "attach to any model" comment system is a solved problem worth reusing the shape of.** BeMusic's `morphTo('commentable')` + a `modelTypeToNamespace()` string→model resolver lets one controller serve comments on any content type — directly relevant once this platform's posts/groups/pages/events all need comments without each reimplementing its own comment table.

Note: BeMusic's one-directional "artist follow" is a much simpler case than this platform's bidirectional-friendship problem and should not be treated as informing principle 1 above — it's closer in shape to a plain one-way subscribe, already covered by the `followings` pattern.

## References

- `sns-docs/modules/social-graph.md` — friends/follow/block data model and algorithms.
- `sns-docs/modules/groups.md`, `sns-docs/modules/pages.md`, `sns-docs/modules/events.md`, `sns-docs/modules/forums.md` — community membership models.
- `engineering/feature-mapping.md` — rows 5-7, 13-16.
- `sns-docs/research/bemusic/08-database-relationships.md`, `12b-search-notifications-comments-votes.md` — the polymorphic-pivot and comment-system patterns.
- `sns-docs/architecture/cross-system-analysis/05-business-logic-comparison.md`, `09-reusable-patterns.md` — the direct comparison this update summarizes.
