# Varient — Code Quality and Technical Debt

## Scale/complexity hotspots (measured, not estimated)

- `app/Common.php` — **2,569 lines, 165 global functions**, all `function_exists()`-guarded, one file (`wc -l` + `grep -c` both run directly against the file).
- `app/Controllers/PostController.php` — **975 lines, 43 public methods** — covers CRUD for every post format, quiz question/answer/result management, bulk CSV import/export, Google Indexing API testing, and slider/featured ordering, all in one class.
- `app/Controllers/AdminController.php` — the single controller behind navigation, pages, widgets, polls, and comment/contact moderation, with `checkPermission()` repeated 30+ times as the first line of as many methods.
- `general_settings` table — **~118 columns in one row** (directly counted). Every site-wide toggle the product offers lives as a column on this one row rather than a key/value settings table or a grouped set of smaller tables — adding a new toggle means a new migration on an already-enormous table, and reading "just one setting" still means reading the whole row.

## Inconsistencies found while researching

- **Two unrelated poll/quiz schemas coexist** (`15-design-patterns.md` #5): the standalone sidebar poll (`polls` with ten fixed `option1`..`option10` columns) vs. the in-post quiz system (`quiz_questions`/`quiz_answers`/`quiz_results`, properly normalized). Same product concept, two incompatible designs.
- **Two overlapping "is this post featured/sliding" mechanisms**: `posts.slider_order`/`posts.featured_order` (int columns directly on `posts`) *and* a separate `post_selections` table with a `selection_type` string (`'slider'`, presumably also `'featured'`) — both exist, and it wasn't established in this pass which one the live code actually reads, or whether both are read in different places (a genuine "which one is authoritative" question worth resolving before treating either as a model to copy).
- **Stale cache-invalidation table list**: `roles_permissions` and `routes` are named in `Events.php`'s cache-busting table list but don't exist in the schema (`03-application-lifecycle.md`) — a config list that drifted out of sync with a schema change and was never cleaned up.
- **4-role marketing claim vs. 3 seeded roles**: the vendor's own documentation advertises "4 Roles (Admin, Moderator, Author, User)" (`documentation/index.html:216`) but `install_varient.sql` only seeds three role rows (Super Admin/Author/Member) — "Moderator" isn't a role the code has any special awareness of; it would have to be hand-created via the admin UI with a custom permission string. Not a bug, but a real gap between what's marketed and what ships out of the box.
- **Apparent seed-data artifact**: the default placeholder value for `users.email` in the seed SQL is the literal triple-quoted string `'''name@domain.com'''` rather than a clean default — looks like an escaping mistake in how the SQL dump was generated/exported, not something that would affect a fresh real install (new rows set their own `email`), but worth noting as evidence this dump wasn't hand-polished.

## Money as `double`

`users.balance`, `payouts.amount`, `post_pageviews_month.reward_amount` are all `double`, not `decimal` (`13-security-analysis.md`). This is consistent across all three money-adjacent columns — a systemic choice in how the schema was designed, not a one-off slip in a single table.

## Serialized PHP in a text column

`roles.role_name` stores a PHP-serialized array string (`a:1:{i:0;a:2:{s:7:"lang_id";...}}`) for per-language display names, read back with (presumably) `unserialize()`. Not attacker-reachable in any traced flow — it's only ever written from the admin role-management UI — but PHP's native serialization format sitting in a database column is worth flagging as a thing to watch if any future feature route ever lets less-trusted input reach this column (`unserialize()` on attacker-controlled input is a well-known PHP object-injection vector; this isn't that, today, but it's the kind of column where that mistake becomes easy to introduce later).

## Near-total reliance on manual per-method guards for authorization

Already covered in depth in `04-routing-and-middleware.md`/`05-authentication-and-authorization.md`/`13-security-analysis.md`; included here because it is as much a maintainability debt (every new admin action requires the author to remember one specific line, with no linter/test enforcing it) as it is a security one.

## What's *not* debt here, for balance

The query/index co-design in `PostModel.php` (`14-performance-analysis.md`, `15-design-patterns.md` #6) and the modern password-hashing approach (`13-security-analysis.md`) are genuinely clean, deliberate engineering — this product is uneven rather than uniformly weak, and it would be inaccurate to characterize it as low-quality across the board.
