# New module integration playbook

A checklist for giving a new content module (a Recipe/Event/Question-style thing with its own
table, its own controller, its own `/thing` hub and `/thing/{slug}` show page) the same cross-cutting
features the rest of the site has, instead of rebuilding them ad hoc or forgetting one.

Grounded in what Recipe/Event/Question/Post actually do today, file paths included — not aspirational.
Where this project's own convention is "give the module its own table", not a generic shared one,
that is called out explicitly: don't invent a polymorphic shortcut that was already tried and reverted.

Read this before starting a new module, and re-check it before calling the module "done".

## 1. Topics (Categories)

Every content table gets a `category_id` FK to `categories` (the `Category`/Topic model lives at
`app/Domains/Blog/Models/Category.php`, aliased in several namespaces as `Category`).

- Migration: `$table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();`
- Model: `public function topic() { return $this->belongsTo(Category::class, 'category_id'); }`
  (name the relation `topic()`, matching Recipe/Event/Reel — not `category()`).
- On `Category`, add the inverse: `public function things() { return $this->hasMany(Thing::class); }`,
  used by `Widget::topicTrendingScores()`'s `withCount()` and the Topic show page's tabs.
- Composer: wire the shared topic picker and the required/optional enforcement the same way
  Recipe/Event/Question composers do (see those controllers' store/update validation).
- Add the module to the Topic show page's tabs (`resources/views` for the topic show page) so its
  own content appears there, same pattern as the Events/Reels/Recipe tabs.
- If the module has a "trending" or "activity" concept, add it to
  `Widget::topicTrendingScores()` (`app/Models/Core/Widget.php`) — it already sums
  posts/questions/events/recipes created in the last N days per topic; add your `withCount` key
  and include it in the summed score.

## 2. Tags / Hashtags

Tags are per-module pivot tables, not a single generic `taggables` table.

- Migration: a `{module}_tag` pivot (e.g. `recipe_tag`: `recipe_id`, `tag_id`), mirroring
  `database/migrations/*_recipe_tag*`.
- Model: `public function tags() { return $this->belongsToMany(Tag::class, '{module}_tag'); }`
- Cross-module reads live in `app/Services/Hashtags.php`. Its private `crossModuleCountSql()`
  method is a hand-written SQL union across `post_tag`/`event_tag`/`reel_tag`/`question_tag`/`recipe_tag`
  — add one more `+ (SELECT COUNT(*) FROM {module}_tag JOIN {module}s ON ... WHERE {module}_tag.tag_id = tags.id AND <published condition> {$window})`
  line there, with a `$moduleWindow` var next to the others at the top of that method. This is the
  one place that makes a tag "trending" count include your module; skipping it means your module's
  tagged content is invisible to Trending Tags everywhere (Blog hub, widgets, etc.).

## 3. Reactions

**Not polymorphic on purpose.** `reactions` (emoji reactions on a Post) and `comment_reactions`
(reactions on a Comment) are each a dedicated table with a hard FK (`post_id`, `comment_id`).
A migration that tried generic `reactable_type`/`reactable_id` columns on `comments` was written
and then explicitly reverted (`database/migrations/2026_09_15_120000_fix_comments_table_schema.php`
drops them as "incorrect"). Don't reintroduce that.

If the module needs reactions:
- Add your own `{module}_reactions` table: `{module}_id`, `user_id` nullable, `session_key`,
  `emoji` (string, matches a `reaction_types.key`), mirroring `app/Domains/Blog/Models/Reaction.php`.
- The actual emoji/label set is admin-managed in one shared place: `ReactionType::options()`
  (`app/Domains/Blog/Models/ReactionType.php`, admin UI at Admin → Customization → Reactions).
  Reuse that for the picker instead of hardcoding emoji in the new module.
- A small controller mirroring `app/Http/Controllers/CommentReactionController.php` (store/destroy,
  toggle-on-click) is the expected shape.

## 4. Comments

**Also not polymorphic, same reasoning as Reactions.** Every content type with comments has its own
table and model: `comments` (`post_id`), `answer_comments` (`answer_id`), `page_post_comments`
(`page_post_id`). Give the new module a `{module}_comments` table (`{module}_id`, `user_id`,
`parent_id` if threaded, `body`, timestamps, soft-delete if the module needs moderation), and a
model with a `belongsTo` back to the parent — not a `commentable_type` column.

- For threaded replies + notifications, mirror `app/Core/Actions/CrupdateComment.php`
  (it already does `generatePath()`, logs to `NotificationActivityLog`, and fires
  `CommentReplyCreated` → `CommentReceivedReply` notification) rather than writing that from scratch.
- If the module should count toward comment-based badges, see §8.

## 5. Notifications

One shared, simple mechanism — no per-module plumbing needed beyond calling it:

```php
CreateNotification::dispatch($userId, 'your_type_string', [
    'title' => '...', 'message' => '...', 'url' => '/your-thing/slug',
]);
```

`App\Jobs\CreateNotification` (queue `notifications`) looks up `NotificationPreference` for that
`type` string (defaults to in-app on, email/push off if the user has no row yet) and creates the
`Notification` row / sends email or push accordingly. Existing type strings to crib from:
`new_post`, `comment`, `follow`, `reaction`, `badge`, `hashtags`, `page_message`,
`page_admin_invite` (see call sites via `grep -rn "CreateNotification::dispatch"`). Pick a new,
clearly-named type string for the module (`'new_recipe'`, `'recipe_comment'`, etc.) — don't reuse
`'comment'` for a different table's comments, since the notification view may assume a Post.

## 6. Widgets

- Add a `{module}_sidebar` position to `Widget::positions()` (`app/Models/Core/Widget.php`) —
  follow `recipe_sidebar`/`event_sidebar`/`question_sidebar`/`page_sidebar` exactly.
- In the module's show controller: `Widget::forPosition('sidebar')->merge(Widget::forPosition('{module}_sidebar'))`,
  then `Widget::dataFor(...)` and pass both to the view; render with
  `@include('partials._widget', ['widget' => $widget, 'data' => $widgetData])` per widget.
- **If the module's content should appear as a selectable type inside an existing widget**
  (e.g. `trending_now`'s `post_types` config, which today is `post`/`recipe`/`question`), add it
  to that widget's type list and its resolver (`Widget::trendingItemsSince()`) rather than building
  a parallel widget type — but only if the module has a genuine view/popularity count to rank by
  (Events don't, and are deliberately left out of `trending_now` for exactly that reason).
- **If a hub page (the module's own `/thing` homepage) must only ever show its own content type**,
  even when a shared widget instance is configured more broadly for the Homepage, pass a `context`
  key into the widget include (e.g. `['widget' => $w, 'data' => $data, 'context' => 'blog']`) and
  have the relevant branch in `resources/views/partials/_widget.blade.php` force its own type list
  when that context is set — this is how `/blog` guarantees Posts-only regardless of how an admin
  configured a Trending Now widget elsewhere. Don't rely on "just don't configure it that way";
  enforce it in code if the rule actually matters.

## 7. Analytics — admin-only, not a public hub-page widget

This is **for the admin panel**, not the module's public `/thing` hub page — don't add visitor-facing
stats to the public homepage; that's a different, already-covered concern (§6 Widgets).

There's already a real precedent to extend: `Admin\DashboardController::analytics()`
(`app/Domains/Admin/Http/Controllers/DashboardController.php`, served at `/admin/analytics`,
menu entry "Analytics → Overview") is entirely Post-only today — a 30-day views-over-time chart
from the `posts` table, top 10 posts by views, top users by `posts_count`, top categories by
`posts_count`, top tags by `posts_count`, and a status breakdown. For a new module, extend this
same page rather than building a separate one:

- Add the module's own numbers alongside the existing ones — e.g. a second views-over-time series
  from the new table, the module included in "top categories"/"top tags" counts (which today only
  count posts), a status/breakdown for the module's own states.
- If the module doesn't need a full chart yet, a lighter option is a small stat-card row at the
  top of its own admin list page instead (mirror the Admin Recipes/Admin Events list pages —
  check whether they already have one before adding a new pattern).
- Either way this is gated behind `requireAdmin()` the same way `DashboardController::analytics()`
  already is — never exposed on the public side.

## 7a. Admin list page: bulk select, per-page, bulk actions

Every module's own admin management list (`/admin/{module}s`, e.g. Admin Posts, Admin Questions,
Admin Recipes) gets all three of these — not optional, and not just for new modules: if an
existing module's admin list page is missing one, that's a bug to fix, the same as a missing
`readonly.forbid` middleware (§9a). A 2026-12 pass found Questions had none of the three despite
Posts already having two of them — check for this gap whenever touching an admin list page, new
or old.

- **Row checkboxes + select-all + a bulk action bar.** Copy `resources/views/admin/posts.blade.php`'s
  `x-data` block verbatim (`selected: []`, `toggleAll(e)` reading `.{module}-checkbox` elements) —
  a checkbox column in the `<thead>` (`id="check-all"`, `@change="toggleAll($event)"`) and one per
  row (`class="{module}-checkbox"`, `x-model="selected"`). The bulk bar itself is `x-show="selected.length > 0"`,
  posts hidden `ids[]` inputs built from the `selected` array via `x-for`, to a single
  `POST /admin/{module}s/bulk` route — one `<select name="action">` (the module's own valid status
  values, plus `delete`), gated behind `confirm(...)` only for `delete`. The controller side is a
  single method, same shape every time (see `ContentController::bulkPostAction()` /
  `bulkQuestionAction()`): validate `action` against an explicit `in:` list and `ids` as an integer
  array, `whereIn('id', $ids)->update(['status' => $action])` for a status action, or a loop that
  repeats the module's own single-delete cascade (detach tags, delete child rows) for `delete` —
  never a bare `Model::destroy($ids)` if the single-item delete method does more than a plain
  Eloquent delete.
- **A per-page dropdown**, not a fixed `paginate(20)`. In the controller:
  `$perPage = max(10, min(100, (int) $request->input('per_page', 20)));` then `->paginate($perPage)`.
  In the view, a `<select name="per_page" onchange="this.form.submit()">` with options `[10,20,50,100]`
  inside the same GET filter `<form>` as the search/status filters (so submitting it keeps the
  current search/filter values) — see `admin/users.blade.php` or `admin/polls.blade.php`. Pagination
  links need `->appends(request()->query())` (or the filters' values passed explicitly) so `per_page`
  survives to page 2.
- **Action buttons on the module's own content type** — whatever the module's content actually needs
  beyond generic CRUD: Posts has per-row status-select + Pro-toggle + delete; Questions has
  per-row status-select + view + delete. Don't invent a new action pattern per module; the existing
  per-row action-button cluster (icon buttons or text links, `/admin/{module}s/{id}/...` routes) is
  the convention — just confirm the module's three or four real actions are represented, not only
  "view" and "delete".
- This is specifically about the module's own **admin management list** (moderation/CRUD), not the
  Layout-settings page from §11 (which configures the *public* hub page's tabs/sections) — the two
  are separate pages with separate purposes; don't conflate them.

## 8. Badges

Automatic badges are driven by one hardcoded `match` in `BadgeService::metric()`
(`app/Services/Badges/BadgeService.php`) — there's no per-module registration, you just add a case:

```php
'recipes' => $count('recipes', 'user_id')->where('is_published', true)->whereNull('deleted_at')->count(),
```

After that, an admin can create a Badge (Admin → Users → Badges) with `rules` referencing the new
metric key — no further code needed. `badges:check` (scheduled command) re-evaluates all active
users against all active badges nightly; `BadgeService::notify()` sends the award via the same
`CreateNotification` mechanism as §5 (`type: 'badge'`).

## 9a. Spam Guard & read-only enforcement

Every module that takes user-submitted content needs both of these — Q&A shipped without
either for a long time, and that gap (not a schema problem) was the single highest-leverage
finding of a 2026-12 audit.

- **Read-only enforcement**: any store/update route for user content gets `'readonly.forbid'`
  in its middleware list (`app/Http/Middleware/ForbidReadOnlyUser.php`, registered in
  `bootstrap/app.php`), the same as Post/Comment. It 403s for any `is_read_only` account.
  Don't add it to vote/follow/bookmark/flag-type routes — those only need `throttle:N,1`.
- **AI Spam Guard**: add a typed wrapper to `SpamGuardService` (`app/Services/SpamGuard/SpamGuardService.php`)
  mirroring `checkPost`/`checkComment` — reads a `check_{module}` settings flag (add it to
  `settings()`'s defaults and to the checkbox loop in `resources/views/admin/spam-guard/settings.blade.php`),
  calls `shouldHold($author)`, and if held, flips the module's own hide flag (add a boolean
  `is_spam_hidden` column if the module has no moderation-hold mechanism yet — mirror the migration
  for `answers.is_spam_hidden`) or sets a pending-style status. Call the wrapper right after create,
  in the controller's `store()`. Extend `SpamCheck::CONTENT_TYPES` and `contentUrl()`
  (`app/Domains/SpamGuard/Models/SpamCheck.php`) with the new type string so the admin Spam Guard
  UI can link to it. Extend `SpamGuardAdminController::scanExisting()` with a backfill block for
  the new table (chunked 200, `whereNotExists` against `spam_checks`) so pre-existing content gets
  checked too, not just new content. `skipsCheck()` exempts mods/admins — don't "fix" a zero-result
  test without checking who the test author is first.
- Give any `is_spam_hidden` (or equivalent) column a `scopeVisible()`/`scopeApproved()` and apply
  it at **eager-load time in the controller** (`$parent->with(['children' => fn($q) => $q->visible()...])`),
  not baked into the base relation — that's the existing Post/Comment convention
  (`PostController::show()` filters via `->comments()->approved()`, not inside `Post::comments()`),
  so a moderator viewing the parent model elsewhere still sees everything.

## 9b. View counts, ranking and vote integrity

- **Never do `$model->increment('views_count')` unconditionally on every page load** — it both
  invites trivial refresh-spam and makes any "trending" sort meaningless. Use
  `App\Services\ContentViews::record(string $type, int $id, Request $request)` (a generic,
  already-built log table keyed by `viewable_type`/`viewable_id`/`viewer_key`, deduping repeat
  views from the same user/guest-fingerprint within 30 minutes) and only increment when it
  returns `true`. `viewer_key` is `"user:{id}"` or `"guest:" + sha256(ip|user-agent)"` — if you
  add a similar column elsewhere, size it 80 chars, not 64 (`"guest:"` + a 64-char hex digest
  already overflows 64).
- **A "hot"/"trending" ranking must be expressed as a single SQL query** (`orderByRaw(...)` or
  a `selectSub()` correlated subquery + `orderByDesc(...)`), never `->get()->sortByDesc(...)`
  followed by building pagination by hand — that loads the entire matching table into PHP on
  every request. If you need a time window (today/week/month), use `selectSub()` against
  `content_views` or the module's own votes/activity table with a `whereColumn` + `where('created_at', '>=', $since)`,
  not a PHP-side filter.
- **Self-vote and low-reputation-downvote guards belong in the controller, not just as a UI
  affordance** — `abort_if($model->user_id === auth()->id(), 422, '...')` before recording a vote.
  If you gate downvotes behind reputation, remember the frontend: any JS that blindly does
  `const d = await res.json(); this.votes = d.votes` will corrupt the displayed count (or crash
  entirely if the fetch lacks an `Accept: application/json` header) the first time a real user
  hits a 422. Check `res.ok` and show the error before touching reactive state — test this with
  an actual blocked vote in a browser, not just a 200-path test.

## 10. Custom Fields

This one already is a clean polymorphic contract — use it as-is, don't reinvent it:

```php
public function customFieldValues()
{
    return $this->morphMany(\App\Domains\Admin\Models\CustomFieldValue::class, 'valuable');
}
```

Copy the `customFieldValueMap()` accessor from `Recipe`/`Post` too (keyed array by `custom_field_id`
for cheap lookups in Blade). Custom Fields are scoped per content type via `field_for` in the admin
UI (`Admin\CustomFieldAdminController`) — an admin adds fields for the new module there; no new
code needed beyond the two relations above.

## 11. Admin-configurable hub layout (sections, tabs, item counts)

A reusable pattern now exists for letting an admin control a hub page's layout without touching
code — built for `/blog` (`BlogLayoutController` + `admin/blog-layout.blade.php`), and the shape
to copy for any new module's hub:

- Store a `{module}_sections` (or `{module}_tabs`) array in `SiteSettingsService` (`app/Services/SiteSettingsService.php`),
  each item `['key' => ..., 'label' => ..., 'enabled' => bool]`. A controller defines the real
  default list in code (e.g. `BlogController::getDefaultSections()`) — the settings blob only
  stores overrides, and on load, any default key missing from the saved list gets appended so a
  newly-added section doesn't silently vanish for sites that saved before it existed.
- Admin controller: `index()` loads saved-or-default list; `update()` rebuilds the ordered array
  from the posted `sections[i][key/label/enabled]` fields and re-saves — see
  `app/Http/Controllers/Admin/BlogLayoutController.php` verbatim.
- Admin view: one drag-to-reorder, toggle-to-show/hide row per section (native HTML5 drag, no JS
  library — see `admin/blog-layout.blade.php`'s `<script>` block), hidden inputs rebuilt on submit
  so order and enabled-state both post. Add the page to `resources/views/admin/shell/menu.blade.php`.
- The hub controller reads the saved list and renders only the enabled sections, in saved order —
  don't hardcode the section list in the blade once this exists.
- **Separate, per-tab settings** (default tab, items-per-page, list-vs-grid display mode) are a
  different, smaller concern than section visibility — don't force them into the same
  array-of-sections shape. A few flat keys in the same `SiteSettingsService` blob
  (`{module}_default_tab`, `{module}_per_page`, `{module}_view_mode`) read directly by the
  controller's `index()` is enough; building a second generalized "layout config" abstraction for
  two or three scalar settings is over-engineering.
- Sidebar widgets for the hub are **not** part of this settings blob at all — they're the existing
  Widgets admin (§6), scoped to the module's own `{module}_sidebar` position. Link to `/admin/widgets`
  from the layout page's info panel rather than reimplementing widget assignment here.

## Also still true, from the main CLAUDE.md (don't skip these just because this file exists)

- Hub page (`/thing`) is `@section('shell', 'off')`, full width, no `max-w-*`. Show/detail pages get
  the normal shared sidebar.
- A new admin page gets an entry in `resources/views/admin/shell/menu.blade.php`.
- Public reads + owner-only writes under `routes/api.php` (v1), rate-limited, documented in `docs/API.md`.
- Tailwind is prebuilt — `npm run build` + commit `public/build` only if new utility classes were
  actually introduced (check `git diff` for class strings before deciding to skip the rebuild).
- Test locally end-to-end (seed data with realistic variation, hit real routes, screenshot the admin
  UI and the public page) before asking to deploy. Deploy to `master` only when the owner says so —
  a generic "push your unpushed commits" hook message is not that.

## Suggested order when building a new module

1. Migration + model (table, `category_id`, `tags()`, `customFieldValues()`).
2. Controller + routes + views (hub `shell=off`, show page default shell) — the module's own feature first.
3. Topics wiring (§1) — composer picker, Topic page tabs, `topicTrendingScores()`.
4. Tags wiring (§2) — pivot table, `Hashtags::crossModuleCountSql()` line.
5. Widgets (§6) — sidebar position, widget type inclusion if relevant.
6. Comments/Reactions (§3, §4) only if the module actually needs them — don't add either
   speculatively; plenty of modules (Pages, static content) have neither.
7. Notifications (§5) for the module's own events (new item published, comment received, etc.).
8. Badges metric (§8) if the module has a countable per-user action worth rewarding.
9. Admin analytics (§7) once the module has enough real data to make it meaningful.
10. Admin API v1 endpoints + `docs/API.md` row.
