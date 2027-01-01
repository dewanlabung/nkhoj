# Sngine v5.1 — Authorization & Permissions Model

Scope: `sngine/includes/class-user.php`, `sngine/includes/functions.php`, `sngine/includes/traits/posts.php`, `sngine/includes/traits/comments.php`, `sngine/includes/functions-storage.php`, a sample of `sngine/includes/ajax/**`.

## 1. Role model

Three hard-coded tiers live on `users.user_group`:

| `user_group` | Role | Granted by |
|---|---|---|
| `1` | Admin | Set directly in DB; `install.php` creates the first admin this way. `User::login_as()` explicitly refuses to let anyone impersonate `user_id == 1` (`class-user.php:5175-5177`), treating the very first admin as a protected "super admin" by convention, not by a distinct role value. |
| `2` | Moderator | Admin-assigned. |
| `3` | Regular user | Default for self-registered accounts. |

`$this->_is_admin` / `$this->_is_moderator` are computed once in `User::__construct()` (`class-user.php:241-242`) straight from `user_group`, and almost every permission check in the codebase short-circuits to "allow" for these two flags before considering anything finer-grained (e.g. `check_module_permission()` `class-user.php:399-406`, `admin_access()` `includes/functions.php:3331-3341`).

## 2. Fine-grained permissions for regular users: `permissions_groups`

Regular users (`user_group == 3`) are additionally scoped by a **permissions group**, resolved per-request in `User::__construct()` (`class-user.php:214-231`) and cached as `$this->_data['user_permissions_group']`:

- Default group id `1` (base/free tier).
- If packages/subscriptions are enabled and the user is subscribed: the **package's** configured `package_permissions_group_id` wins if set, else a verified user gets group `2`.
- Otherwise, if the admin assigned the user a **custom user group** (`users_groups` table, selected at signup when `$system['select_user_group_enabled']`, via `user_group_custom`), that group's `permissions_group_id` wins, else again a verified user gets group `2`.
- `get_permissions_group($id)` (`class-user.php:635+`, not fully re-read in this pass) loads the row from `permissions_groups`, whose boolean columns (`posts_permission`, `comments_permission`, `pages_permission`, `groups_permission`, `videos_upload_permission`, …) gate `$this->check_module_permission($permission)` (`class-user.php:399-406`) — a simple column lookup once admin/moderator status is ruled out.
- `check_user_permission($user_id, $permission)` (`class-user.php:435-465`) is the equivalent check **for an arbitrary other user** (e.g. "can the author of this content do X"), re-deriving the same permissions-group resolution logic from that user's own row rather than the viewer's — this duplicated logic (same resolution algorithm written twice, once for "me" in the constructor and once for "someone else" here) is a maintainability risk: a future change to the group-resolution rules must be kept in sync in both places, and this review did not find a single shared helper doing the resolution for both cases.
- `check_module_package_permission($permission)` (`class-user.php:415-425`) answers "does *any* package grant this permission" — used to show upsell prompts (`can_upgrade_comments` in the constructor), not a security gate itself.

## 3. Request-level gates

- `user_access($is_ajax, $bypass_subscription, $bypass_getting_started, $oauth_app_id)` (`includes/functions.php:3273+`) is the universal "must be logged in (and in good standing)" gate called at the top of essentially every authenticated page/AJAX action. For AJAX it checks, in order: logged-in → activation-required-but-not-activated → approval-required-but-not-approved → spam-restricted → onboarding-incomplete → paid-registration-but-not-subscribed, each surfacing as a `modal()` rather than a hard error so the client-side UI can react. For non-AJAX it redirects to the login page (`user_login()`).
- `admin_access($permission = null)` (`includes/functions.php:3331-3341`) is the universal admin-panel gate: full admins pass unconditionally; moderators pass only if a specific named `$permission` system flag is both supplied and truthy (i.e., moderators only get into admin-panel sections the admin has explicitly flagged as moderator-accessible); everyone else gets a permission-denied modal. This is the right shape for a tiered admin-panel ACL, though it is coarse — it is a single boolean system setting per permission name, not a per-moderator or per-resource grant.
- `is_ajax()` (see `session-management.md` §6) is not an authorization check but is layered in front of nearly every AJAX authorization check as a prerequisite.

## 4. Ownership / IDOR checks — what was verified

The task flagged IDOR (trusting a client-supplied ID without checking it belongs to the caller) as the specific pattern to hunt for. Spot-checking a representative sample of mutating endpoints found **ownership checks are implemented consistently, via one of two patterns**, not ad hoc per endpoint:

### Pattern A — scope the SQL itself to the caller's ID (no separate check needed)
- `update_address()` / `delete_address()` (`class-user.php:4227-4274`): every `UPDATE`/`DELETE` carries `WHERE address_id = %s AND user_id = %s` with the second parameter always `$this->_data['user_id']` (the authenticated caller), never a client-supplied value. A request for someone else's `address_id` simply matches zero rows.
- `sign_out()` (`class-user.php:4851`): session deletion is scoped by `session_token AND user_id` together, not derivable from request input at all (both come from the resolved session).
- `includes/ajax/users/delete.php` (self-account deletion): calls `$user->delete_user($user->_data['user_id'])` — the ID passed to the deletion routine is always the caller's own ID, never taken from `$_POST`.
- `delete_avatar_cover_image('cover-user'|'picture-user', ...)` (`includes/functions-storage.php:1115-1129`): the `$id` parameter the AJAX layer forwards from `$_POST['id']` is **not used at all** for the user-avatar cases — the SQL is hard-scoped to `$user->_data['user_id']`. (This is safe, if a slightly confusing API — the client-supplied id is silently ignored rather than validated.)

### Pattern B — fetch by ID, then explicitly check a adminship/authorship predicate before mutating
- `delete_avatar_cover_image('cover-page'|'picture-page', $id)` (`includes/functions-storage.php:1131-1171`): loads the page row by the client-supplied `$id`, then requires `$user->check_page_adminship($user->_data['user_id'], $page['page_id'])` to pass before any `UPDATE`/file deletion. Confirmed read in full for the page branches; the `cover-group`/`cover-event` branches follow the same file and were not independently re-read line-by-line in this pass but use the same `$handle`-switch structure — **recommend a full line-by-line re-check of those two branches specifically** before relying on this document as exhaustive.
- `edit_post()` (`includes/traits/posts.php:2946-2961`) and the shared `_check_post()` helper (`includes/traits/posts.php:2047-2160+`): every post mutation re-derives a `manage_post` boolean from the *current* DB row (admin/moderator, or — per the continuation of `_check_post` beyond line 2160, not fully re-quoted here — the post's actual author/page-admin), and refuses to proceed if false. The post ID itself never implicitly grants access; the predicate is recomputed server-side from the row every time, which closes off time-of-check/time-of-use tricks like "the post used to be mine."
- `edit_comment()` (`includes/traits/comments.php:877-899`): explicitly checks `$this->_data['user_group'] < 3` (admin/mod) **or** `$this->_data['user_id'] == $comment['author_id']` before allowing the edit; anything else is a hard `_error(400)`.

**Conclusion on IDOR:** no confirmed IDOR was found in the endpoints sampled (addresses, account deletion, avatar/cover deletion, post edit, comment edit). The codebase's general discipline — scope mutating SQL to the caller's own ID, or re-fetch the target row and check an explicit ownership/adminship predicate against the live row — is sound and should be the template an independent Laravel rewrite follows (e.g., via Form Request `authorize()` methods or Policy classes, one per resource, rather than inline checks repeated per controller). **This is not a claim that the entire ~8,000-line AJAX surface is IDOR-free** — only the sampled endpoints were verified line-by-line; a full audit would need to mechanically check every `$_GET['id']`/`$_POST['id']` use against the corresponding model method for the same scoping discipline. Flagging this as the natural next audit task (see `engineering/security-audit.md`).

## 5. Relationship/visibility checks (friends, followers, blocking)

- `blocked($user_id)` (`class-user.php:3084+`, referenced from `_check_post()` at `traits/posts.php:2069`) and `banned($user_id)` (`class-user.php:3067+`) are consulted before exposing content — a blocked/banned relationship hides posts from the blocking party's view server-side (not just hidden client-side), which is the correct place to enforce it.
- `profile_locked()` (`class-user.php:3148+`) appears to gate profile visibility for non-friends when a user has "locked" their profile — consistent with the general pattern of re-deriving a boolean from the current relationship state rather than trusting any client-asserted relationship.

## 6. Recommendations for an independent Laravel implementation

1. Model the three `user_group` tiers as a simple enum/role column, but implement permission checks as Laravel **Policies** (one per resource: `PostPolicy`, `CommentPolicy`, `PagePolicy`, …) so the "fetch row, check predicate against current state" pattern Sngine already follows informally becomes structurally enforced and testable, rather than re-implemented inline in every controller action.
2. Collapse the duplicated "resolve a user's permissions group" logic (currently implemented once for `$this` in the constructor and again for an arbitrary `$user_id` in `check_user_permission()`) into a single service method both paths call, to remove the two-copies-drift risk noted in §2.
3. Keep permissions-group booleans (posts/comments/uploads/etc.) as a dedicated `permissions_groups` table/model tied to packages and custom user groups — this part of the design is reasonable and portable as-is.
4. Add a dedicated audit trail for admin-only privilege actions (`login_as`, permission-group changes, manual verification/ban toggles) — not found to exist in the user-facing code paths reviewed here.
5. Before porting, run a scripted sweep of every route handler for "fetch-by-client-ID without a corresponding ownership/policy check" as a mechanical IDOR regression test, rather than relying on spot checks like this review's.
