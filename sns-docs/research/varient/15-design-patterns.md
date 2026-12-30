# Varient — Design Patterns

## 1. Single wide table + discriminator + satellite tables (the post-format system)

One `posts` table carries columns for nearly every format at once (`title`, `video_url`, `image_url`, `recipe_info`, `is_poll_public`, `link_list_style`, ...) plus a `post_type` string discriminator, and each format's *extra* structured data lives in its own satellite table (`post_audios`, `post_gallery_items`, `post_list_items`, `quiz_questions`/`quiz_answers`/`quiz_results`) joined only by an unenforced `post_id` (`07-database-schema.md`, `08-database-relationships.md`). The dispatch logic is a plain `if/elseif` chain on `$postType`, repeated with slight variations at every touch point — create (`06-controller-service-model-flow.md`), edit, list, and render each re-implement their own version of "what does this format need." There is no format registry, no interface/strategy class per format, no single source of truth for "what are the valid formats and what does each one need."

## 2. God base controller

`BaseAdminController::initController()` unconditionally loads, on **every** admin request regardless of what that request actually needs: general settings, per-language settings, full language list, active theme, category tree, and (implied by `AIWriter.php` existing as a config) AI-writer configuration. Every admin controller inherits all of this whether its action uses any of it or not — a classic "fat base class" pattern that couples every admin page to every cross-cutting concern the app has.

## 3. Global-function-dump instead of services

`app/Common.php` — 165 global functions in one 2,569-line file, each `function_exists()`-guarded (`02-framework-architecture.md`). Auth, permissions, caching, string/number sanitizing, URL building, and more all live here as bare functions reading from static `Globals::$x` state, rather than as injected, testable service classes. This is architecturally the same category the root workspace's `CLAUDE.md` names as the thing to *not* carry forward from Sngine ("procedural/global-state/trait-pile design").

## 4. Per-method authorization guard clause, not centralized policy

`checkPermission('xxx')` as the literal first line of 30+ individual controller methods (`04-routing-and-middleware.md`, `05-authentication-and-authorization.md`) — a repeated, hand-maintained guard clause instead of a declared, centrally-enforced permission map. Functionally works as long as every method remembers to include it; structurally fragile because nothing enforces that it must.

## 5. Two independent poll/quiz systems, never unified

The standalone sidebar "Voting Poll" widget (`polls`/`poll_votes`, ten fixed `option1`..`option10` columns) and the in-post trivia/personality quiz system (`quiz_questions`/`quiz_answers`/`quiz_results`, properly normalized with a real one-row-per-option shape) solve overlapping problems with two incompatible schema designs, built at what look like two different points in the product's evolution and never reconciled (`07-database-schema.md`). A sign of organic feature growth without a later unification pass.

## 6. Deliberate query/index co-design (the one pattern worth imitating directly)

`PostModel::buildQuery()` plus the matching `idx_posts_optimized`/`idx_latest_category_posts`/`idx_comments_optimized` composite indexes (`14-performance-analysis.md`) show the query shape and the index definition were designed together, not independently. This is the cleanest, most "senior" piece of engineering found anywhere in Varient, and stands in real contrast to patterns 1-5 above — the codebase is not uniformly unsophisticated, it's uneven: strong where performance was clearly a stated concern (posts listing, the heaviest-traffic query in the app), weak where structure/maintainability was not (admin CRUD, permissions, the two poll systems).

## 7. Config-driven dispatch for widgets and settings

`widgets.type` (string) drives which widget renderer runs (`follow-us`, `popular-posts`, `recommended-posts`, `tags`, `poll`), with `is_custom` distinguishing built-in types from free-text HTML widgets, `widget_order` for manual reordering, and `display_category_id` for per-category scoping — a flexible, reasonably clean small config-table-driven feature, closer in spirit to a plugin/slot system than pattern #1's ad hoc discriminator sprawl, likely because a sidebar widget's *data needs* are genuinely uniform (title + order + scope) in a way a post's format-specific needs are not.

See `17-reusable-laravel-patterns.md` for which of these ideas (not implementations) are worth adapting into nkhoj, and how to do format-richness (#1) without the maintenance cost Varient pays for it.
