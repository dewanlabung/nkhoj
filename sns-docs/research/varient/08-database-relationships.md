# Varient — Database Relationships

## Zero foreign keys — confirmed

```
grep -c "FOREIGN KEY" install_varient.sql   → 0
grep -c "REFERENCES" install_varient.sql    → 0
```

Across all 43 tables, every one declared `ENGINE=InnoDB` (which fully supports FK constraints) and none using them. This is the **third** reference system in this workspace found to have this exact pattern — after Sngine (204 tables) and BeMusic (252 migrations), both already documented as zero-FK in `engineering/database-analysis.md` / `sns-docs/architecture/cross-system-analysis/04-database-comparison.md`. Three independently-built commercial PHP products, three frameworks (plain PHP/Sngine, Laravel/BeMusic, CodeIgniter 4/Varient), the same gap — this workspace's "real foreign keys from the first migration" rule (`CLAUDE.md` operating rule #5) is validated a third time, not just a one-off observation about Sngine.

## Implicit relationships (enforced only in application code, never in the schema)

| Child → Parent | Enforcement point observed |
|---|---|
| `posts.category_id` → `categories.id` | `PostModel::buildQuery()` JOIN (`app/Models/PostModel.php:21`) |
| `posts.user_id` → `users.id` | same JOIN, plus `user()->id` on every insert (`PostAdminModel.php:70`) |
| `posts.image_id` → `images.id` | correlated subquery, not a JOIN (`PostModel.php:27-28`) — deliberately avoids a row-multiplying JOIN since the subquery is scalar |
| `comments.post_id` → `posts.id`, `comments.user_id` → `users.id` (nullable), `comments.parent_id` → `comments.id` (self) | indexed via `idx_comments_optimized` (`install_varient.sql:2023`) but never FK-checked |
| `followers.following_id`/`.follower_id` → `users.id` | no app-level cascade found; deleting a user would orphan rows silently |
| `reactions.post_id` → `posts.id` | one row created lazily per post on first reaction (not pre-seeded at post-creation time, per `ReactionModel.php` logic) |
| `post_*` satellite tables' `.post_id` → `posts.id` | each satellite table is written in the same request as the parent `posts` insert (`06-controller-service-model-flow.md`) but nothing in the schema stops an orphaned satellite row if that sequence is interrupted mid-request |
| `quiz_answers.question_id` → `quiz_questions.id`, `quiz_questions.post_id` → `posts.id`, `quiz_answers.assigned_result_id` → `quiz_results.id` | three-table chain, all unenforced |
| `poll_votes.poll_id` → `polls.id` | unenforced; `poll_votes.vote` stores the option's text value, not a numeric reference to which `optionN` column was picked — so even the "foreign key" conceptually wouldn't point at a row, it'd point at a column name, a schema shape that couldn't use a real FK even if one were added |
| `rss_feeds.category_id` → `categories.id`; `posts.feed_id` → `rss_feeds.id` | unenforced |

## Consequence: no cascade, ever

With zero FKs, every delete that should cascade (delete a user → should their posts/comments/reactions/follows go too, or be reassigned?) is whatever the relevant Model method happens to do — not a guaranteed database-level behavior. This wasn't exhaustively traced across all 43 tables for this pass, but the `ad_spaces`/`fonts`/`languages`-style config tables are clearly unaffected (no user-owned rows), while `posts`/`comments`/`followers`/`reactions`/every `post_*` satellite table are all exposed to orphaning on user deletion unless the relevant delete-user code path explicitly cleans each one up in application logic — the same "balance column with no transactional ledger link" class of risk this workspace already tracks for Sngine/BeMusic, just manifesting as referential-integrity risk here rather than financial-integrity risk specifically (though Varient has that too — `13-security-analysis.md`).

## Takeaway for nkhoj

No new information here beyond re-confirming the rule nkhoj already follows: every relationship in this platform's own schema must be a real `FOREIGN KEY ... ON DELETE ...` constraint, not an implicit join-key convention enforced only by Eloquent relationship definitions or controller logic.
