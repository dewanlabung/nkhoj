# Varient — Reusable Patterns for a Laravel SNS Platform

This doc reframes Varient's *ideas* (not implementations — CI4-to-Laravel is not a porting exercise) for nkhoj. Each entry says what's worth taking, what's a cautionary contrast, and why.

## Worth adopting (the idea, built properly in Laravel)

**1. Rich, named post formats — but as a format registry, not a widening `posts` table.** Varient's user-facing idea (Article/Gallery/Sorted-List/Table-of-Contents/Trivia-Quiz/Personality-Quiz/Recipe/Audio/Video/Poll as distinct, purpose-built authoring experiences) is genuinely good and is the feature nkhoj's owner specifically admires. The *implementation* to avoid is the single wide `posts` table + `post_type` string + repeated `if/elseif` dispatch at every touch point (`06-controller-service-model-flow.md`, `15-design-patterns.md`). In Laravel, this is a natural fit for **one base `posts` table with only truly-shared columns, each format as its own related model/table (nkhoj's own established "dedicated table per content type" convention already does this), plus a small format-registry/strategy interface** (e.g. `PostFormat::for($post->type)->validate()/render()/satelliteModel()`) so adding a new format means adding one class, not editing N existing switch statements. This gets the same user-visible richness with none of Varient's "which touch point did I forget to update" risk.

**2. Query-shape-matched composite indexes, designed alongside the query.** Varient's `idx_posts_optimized`/`idx_latest_category_posts`/`idx_comments_optimized` (`14-performance-analysis.md`) are a concrete, working example of this workspace's own database-discipline rule in action. Worth using as a literal template when designing nkhoj's own feed/listing indexes: write the query first, then build the composite index to match its exact `WHERE`+`ORDER BY` column set, not a generic per-column index on each filtered field separately.

**3. Pre-generated media size variants at upload time.** `images` storing `big/default/slider/mid/small` paths (`07-database-schema.md`) avoids on-request image resizing. nkhoj's `media-management` skill area should default to this (standard practice — Laravel + an image-processing job on upload producing a fixed set of named derivatives) rather than resizing on read.

**4. Sidebar widget system scoped by category + manual order.** `widgets(type, widget_order, visibility, is_custom, display_category_id)` (`07-database-schema.md`) is a small, clean, config-table-driven feature — closer to a plugin-slot system than Varient's post-format sprawl. This is directly comparable to nkhoj's own existing `Widget` model from this workspace's earlier work; Varient's `display_category_id` scoping (sitewide vs. one-category) is a concrete detail worth checking nkhoj's widget model already supports.

**5. In-content ad placement by paragraph number.** `ad_spaces.paragraph_number` (`07-database-schema.md`) — if nkhoj ever wants in-article ad/content injection, "inject after paragraph N" (computed from the rendered content, not a fixed pixel position) is a simple, resilient-to-reflow approach worth remembering.

**6. Reward/payout *concept* — with the ledger this workspace already insists on.** Per-pageview creator payout (`post_pageviews_month` → `users.balance` → `payouts`) is a reasonable monetization idea *if nkhoj ever wants one*, but only with: `decimal` columns (not `double` — Varient gets this wrong on all three money columns, `13-security-analysis.md`), and an actual ledger table recording every balance-changing event with a foreign key back to its source row — exactly the gap this workspace's `engineering/security-audit.md` already requires closing for Sngine/BeMusic-style monetization, and exactly what Varient itself is missing.

## Worth noting as contrast, not adopting

**7. Binary on/off privacy toggles vs. nkhoj's three-tier model.** Varient's `users.show_email_on_profile`/`show_rss_feeds` (`07-database-schema.md`) are plain booleans — on or off, no "friends only" middle tier. nkhoj already has a richer `public`/`friends`/`only_me` `AudienceVisibility` pattern from this workspace's own recent work; Varient is a useful "here's the simpler alternative we deliberately didn't choose" reference point, not something to downgrade to.

**8. One OAuth-provider-id column per provider vs. a polymorphic social-accounts table.** `users.facebook_id`/`.google_id`/`.vk_id` (`05-authentication-and-authorization.md`) is simple for 3 providers but doesn't scale cleanly to a 4th without a migration. If nkhoj's social-login surface is expected to grow, a `social_accounts(user_id, provider, provider_user_id)` table is the more extensible shape — worth deciding explicitly rather than drifting into Varient's per-provider-column approach by accretion.

**9. Format-specific free-text catch-all columns (`recipe_info`, `post_data`).** Convenient to ship quickly, but it moves validation out of the schema and into application code that has to agree, forever, on an undocumented JSON shape inside a `text` column. If nkhoj needs "one more field, format-specific, rarely queried," prefer a real `json`/`jsonb` column with an explicit, versioned shape documented alongside the model — not a bare `text` column with an implicit, undocumented contract.

## Explicitly do not adopt

- Global-function-dump architecture (`Common.php`, `15-design-patterns.md` #3) — nkhoj's existing service-class convention (e.g. `AudienceVisibility`) is already the better pattern; this is validation of nkhoj's current direction, not a new idea.
- Per-method `checkPermission()` guard clauses as the entire authorization boundary (`04-routing-and-middleware.md`, `05-authentication-and-authorization.md`) — use route/policy-level enforcement that fails closed, not open.
- Cookie/session-only engagement tracking for anything that needs real integrity (reactions, votes) — needs a real per-user DB row with a unique constraint, plus an atomic increment, not a read-then-write.
- `double` for any money column, ever (`13-security-analysis.md`, `16-code-quality-and-technical-debt.md`) — this workspace's rule already says `decimal`; Varient is further confirmation of why.
