# Varient — Concrete Request Flow: Creating a Post

Traced end-to-end as the representative flow for this doc, since "post formats" is the feature area the research directive cares most about.

## 1. Routing → Filter → Controller

`POST /admin/add-post-post` → `PostController::addPostPost` (`Routes.php`, inside the single `admin` group — `04-routing-and-middleware.md`) → `auth` filter passes (any logged-in user) → `PostController::initController()` runs (loads shared admin state) → method body executes.

## 2. Authorization gate (per-method, not per-route)

```php
// app/Controllers/PostController.php:92
public function addPostPost()
{
    checkPermission('add_post');   // <- the entire authorization boundary for this action
    ...
```

If the current user's `roles.permissions` CSV doesn't contain `add_post` (and they're not `is_super_admin`), this redirects away — see `05-authentication-and-authorization.md` for why this single line, not the route or the filter, is the real authorization boundary.

## 3. Validation

CI4's validation service, inline (`PostController.php:94-98`): `title` required/max 500, `category_id` required, `optional_url` max 1000. Note this is noticeably thinner than what a format like `recipe` or `trivia_quiz` actually needs (no validation of quiz questions/answers count, no recipe-field validation visible at this layer) — deeper validation, if any, happens inside the format-specific model calls in step 5, not centrally.

## 4. Insert the base `posts` row

`PostAdminModel::addPost($postType)` (`app/Models/PostAdminModel.php:54`):
- Builds the insert array via `setPostData($postType)` (format-aware field whitelist — not traced further here).
- Resolves scheduling (`is_scheduled`, `created_at` — note `created_at` can be set directly from `inputPost('date_published')`, i.e. user-controlled input flows straight into the timestamp column; no explicit date-format validation visible at this call site).
- Sets `user_id = user()->id`, `status` (draft/published toggle), inserts, returns `$this->db->insertID()`.

This single insert is **format-agnostic** — every post format (article, gallery, quiz, recipe, poll, ...) goes through the same `posts` row first; the discriminator is just the `post_type` string. Nothing format-specific happens yet.

## 5. Format-specific satellite data — the actual "format system"

Back in `PostController::addPostPost()` (`:102-135`), once the base row exists, a plain `if/elseif` chain on `$postType` dispatches to format-specific model calls:

```php
if ($postType == 'article')          $this->postAdminModel->addPostAdditionalImages($postId);
elseif ($postType == 'gallery')      $this->postItemModel->addPostListItems($postId, 'gallery');
elseif ($postType == 'sorted_list')  $this->postItemModel->addPostListItems($postId, 'sorted_list');
elseif ($postType == 'table_of_contents') $this->postItemModel->addPostListItems($postId, 'table_of_contents');
elseif ($postType == 'audio')        $this->postAdminModel->addPostAudios($postId);
elseif ($postType == 'trivia_quiz')  { $this->quizModel->addQuizQuestions($postId); $this->quizModel->addQuizResults($postId); }
elseif ($postType == 'personality_quiz') { $this->quizModel->addQuizResults($postId); $this->quizModel->addQuizQuestions($postId); }
elseif ($postType == 'poll')         $this->quizModel->addQuizQuestions($postId);
elseif ($postType == 'recipe')       $this->postItemModel->addPostListItems($postId, 'recipe');
```

(`PostController.php:111-131`). Tags (`TagModel::addEditPostTags()`, `:108-109`) and files (`addPostFiles()`, `:133-135`, skipped only for `gallery`/`sorted_list`) are added uniformly after the format branch, regardless of type. This if/elseif chain **is** the post-format system in its entirety — there's no format registry, no strategy-pattern class-per-format, just a hardcoded string switch repeated (with slight variations) everywhere a post is created, edited, or rendered. See `15-design-patterns.md`.

## 6. Post-write side effects

`resetCacheDataOnChange()` (`:136`) invalidates the relevant list caches; `requestGoogleIndexing($post)` (`:145`) submits the post URL to Google's Indexing API **unconditionally** for every successful post creation — including a post whose `status` is draft/pending, since the surrounding `if (!empty($post))` check at `:139` doesn't re-check publish status before this call (it only checks publish status to decide which *URL* to show in the success message, `:142-144`, not whether to call the indexing API at all). This looks like a real (minor) bug: unpublished/scheduled posts can get prematurely submitted to Google for indexing.

## 7. Redirect + flash message, not a direct view render

The method ends with `redirect()->to(...)` + a flash-session success/error message (`:148-153`), not a direct view echo — the actual post list/edit view is rendered on the *next* request (PRG pattern — Post/Redirect/Get), which is correct practice and avoids duplicate-submission-on-refresh.

## Takeaway

The "rich post formats" feature nkhoj's owner admires is, underneath, a single shared table + a hardcoded `post_type` string switch repeated at every touch point (create, edit, list, render) rather than a pluggable format registry. It works, but it isn't the architecture to copy verbatim — see `17-reusable-laravel-patterns.md` for how to get the same user-facing richness with a cleaner shape in a Laravel app.
