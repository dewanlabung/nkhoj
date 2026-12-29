# Varient — Comments & Moderation

Scope: the native comment system, its approval workflow, Facebook Comments as an alternative, and the contact-message inbox. Varient is licensed commercial software — described in prose with short citations only.

---

## A. Schema

**VERIFIED.** `comments` (`install/sql/install_varient.sql`, confirmed earlier this pass): `id`, `parent_id` (default `0` — not nullable, `0` means "top-level"), `post_id`, `user_id` (nullable — `0` for guests, see §B), `email`, `name`, `comment` (`varchar(5000)`), `ip_address`, `like_count`, `status` (`tinyint(1)`, default `1`), `created_at`. One flat table, single self-reference via `parent_id`, exactly two effective tiers in practice (top-level, `parent_id = 0`; replies, `parent_id = <top-level id>`) based on how `CommonModel::getComments()` (fetches only `parent_id = 0`) and `getSubComments($parentId)` (fetches direct children of a given id) are actually called from `AjaxController` (`loadSubcommentBox`, `loadMoreComments`) — nothing in the traced code paths fetches replies-to-replies, so nesting beyond two tiers does not appear to be a supported UI flow even though the schema's self-reference wouldn't technically prevent a third tier from being inserted.

## B. Guest commenting + approval gate

**VERIFIED**, `CommonModel::addComment()` (`app/Models/CommonModel.php:91-129`). Any visitor can comment — logged-in users get `user_id`/`name`/`email` auto-filled from their session; guests must submit `name`/`email` manually with the comment, and `user_id` is stored as `0`. The approval gate is a single conditional:

```php
$commentStatus = 1;
if ($this->generalSettings->comment_approval_system == 1 && !hasPermission('comments_contact')) {
    $commentStatus = 0;
}
```

— i.e. when the sitewide `comment_approval_system` setting is on, every comment starts hidden (`status = 0`) **unless** the commenter holds the `comments_contact` permission (presumably granted to Admin/Moderator/Author roles by default, per the `roles`/`permissions` tables documented in the architecture half of this research pass). This is a simple, coarse, sitewide on/off — there is no per-user "trusted commenter" allowlist or rate-limiting beyond that one flag, and no spam/profanity filtering visible in this method.

## C. Likes are cookie-deduplicated, not a per-user ledger

**VERIFIED**, `CommonModel::likeComment()` (`app/Models/CommonModel.php:132-159`). `comments.like_count` is a single integer column incremented/decremented directly; the only de-dup mechanism is a `comment_voted_<id>` cookie set on the visitor's browser (toggling the cookie flips the increment/decrement direction). This has the same limitation as the post-level emoji reactions documented in `11-engagement-and-social-features.md` §A: no durable per-user record of who liked what, trivially resettable by clearing cookies or using a different browser, and the count can't be audited or reconciled against actual likers after the fact. A `comment_likes` join table (`comment_id`, `user_id`/`ip_hash`, unique constraint) would be the straightforward fix if this were ever being built rather than just studied.

## D. Moderation actions

**VERIFIED**, `CommonModel.php:200-246`. `approveComment($id)` flips `status` to `1` and recalculates the post's cached `comment_count` via `updatePostTotalComments()`. `approveMultiComments()`/`deleteMultiComments()` are the bulk-select-and-act admin list actions, both plain loops over `approveComment($id)`/`deleteComment($id)` per selected ID (no batched SQL — N individual queries for N selected rows, a minor inefficiency worth noting but not urgent at comment-moderation volumes).

**A real, if minor, correctness gap worth flagging:** `deleteComment($id)` (`CommonModel.php:223-233`) deletes the target comment plus rows directly referencing it as `parent_id` — i.e. exactly one tier of children:

```php
$this->builderComments->where('parent_id', $comment->id)->delete();
$this->builderComments->where('id', $comment->id)->delete();
```

Given §A's finding that the live UI flow only ever seems to create two tiers (top-level + direct replies), this is probably correct for every comment actually reachable through the app's own comment form — deleting a top-level comment takes its direct replies with it, and a reply has no children to orphan. **This was not fully re-verified against every comment-creation code path** (e.g. whether the Facebook Comments integration, §E, or any other entry point could ever write a `parent_id` pointing at an existing reply rather than a top-level comment); flagged as a **PROBABLE, not fully confirmed**, non-issue rather than a definite bug — worth a two-minute recheck before citing it as "safe" in any design decision, but not worth more research budget in this pass.

## E. Facebook Comments as a swap-in alternative

**VERIFIED**, from settings only (not the embed code itself — `general_settings.facebook_comment` / `facebook_comment_active`, plus `permissions` seed rows `facebook_comments` / `facebook_comments_code`, `install/sql/install_varient.sql:298-299,741-742`). Varient ships the native comment system above *and* an admin toggle to swap in Facebook's own embedded comments plugin instead, sitewide. This is a binary either/or at the settings level (`facebook_comment_active`), not a per-post choice — reasonable scope for the feature it is.

## F. Contact messages — a separate, unrelated inbox

**VERIFIED.** `contacts` (`install/sql/install_varient.sql`, `name`/`email`/`message`) backs a simple "Contact Us" form inbox (`CommonModel::addContactMessage()`/`getContactMessages()`/`deleteContactMessage()`, `app/Models/CommonModel.php:26-70` approx.) — entirely separate from the comment system, gated by its own `mail_contact_status`/`mail_contact` settings. Mentioned here only because it lives in the same model file as comments; no comparison or recommendation needed, it's a standard contact-form feature with no counterpart being evaluated in nkhoj.

## G. Comparison with nkhoj's current comment system

**VERIFIED**, from nkhoj's own code (`app/Domains/Blog/Models/Comment.php:13,27,37` and `app/Models/Blog/Comment.php`, confirmed this session). nkhoj's `Comment` model already has: `is_approved` (boolean, with a `scopeApproved()` query scope) — functional parity with Varient's approval gate, just implemented as a proper boolean + scope rather than a raw `status` tinyint; `guest_name`/`guest_email` fillable fields — functional parity with Varient's guest commenting; and a dedicated `CommentReaction` model (`app/Domains/Blog/Models/CommentReaction.php`) — which, unlike Varient's cookie-based `like_count` column (§C), implies a real per-user-or-per-reaction-row structure, i.e. **nkhoj's comment-like tracking is already more capable than Varient's**, not a gap.

**Net finding for this file:** comments/moderation is not an area where Varient has anything nkhoj lacks. The one thing nkhoj doesn't currently have an equivalent for is the Facebook Comments swap-in (§E) — a low-value, low-priority feature (embedding a third-party comment widget as an alternative to the native one) that would only be worth adding if there's a specific reason to want it, not a gap that falls out of "make the blog more systematic."

A duplication worth a separate note, unrelated to Varient: nkhoj currently has comment/bookmark/tag model classes under **both** `app/Domains/Blog/Models/` and `app/Models/Blog/` (e.g. `Comment.php`, `Bookmark.php`, `Tag.php` each exist in both namespaces). This looks like an in-progress Domain-driven refactor (old `app/Models/*` classes being superseded by `app/Domains/*/Models/*`) rather than an intentional permanent split — not something this research pass can resolve, but worth flagging to the user/parent since it affects which namespace any new comment-adjacent work (e.g. a comment-like ledger table, if ever built) should target.
