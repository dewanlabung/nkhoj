# Varient — Engagement & Social Features

Scope: emoji reactions, follow/unfollow, reading list, voting polls (sidebar widget — see `10-post-formats-and-content-system.md` §E for the in-post poll format), social sharing, and the author reward/payout system. Varient is licensed commercial software — described in prose with short citations only.

---

## A. Emoji reactions — fixed-column counters, not a reaction-events table

**VERIFIED.** `reactions` (`install/sql/install_varient.sql:1746-1756`) is **one row per post**, with seven hardcoded counter columns: `re_like`, `re_dislike`, `re_love`, `re_funny`, `re_angry`, `re_sad`, `re_wow`. `ReactionModel::addReaction($postId, $reaction)` / `increaseReactionVote()` / `decreaseReactionVote()` (`app/Models/ReactionModel.php:20-78`) read and increment/decrement the matching `re_*` column directly — there is **no per-user reaction record** (no `post_id, user_id, reaction_type` row anywhere in the schema). This means:

- A post's reaction counts are fast to read (one row, no aggregation), but
- **there is no way to know who reacted what**, no way to let a user change their own reaction without client-side cookie bookkeeping (the same cookie-based dedup pattern seen in comment likes, `12-comments-and-moderation.md` §B — reasonable to infer the same approach is used here, though not individually re-traced in this file), and no way to add an eighth reaction type without a schema migration (unlike a `reaction_type` enum/string column on a per-event table).

This is a real structural limitation, not a style choice — nkhoj's own reaction model (per the `authentication-security`/module work already done this session, see `CommentReaction` model, `app/Domains/Blog/Models/CommentReaction.php`) already tracks individual reaction rows per user, which is strictly more capable. **Nothing to port here** — this is a place Varient is behind, not ahead.

## B. Follow / unfollow

**VERIFIED.** `followers` (`install/sql/install_varient.sql:149-161`) is the minimal two-column shape: `following_id`, `follower_id` — functionally identical to nkhoj's own `followers` table (`follower_id`, `following_id`, confirmed earlier this session via `User::isMutualFollowOf()`/`followers()`/`following()` in `app/Models/UserEngagement/User.php`). No notes — both systems converged on the same obvious shape independently.

## C. Reading list

**VERIFIED.** `reading_lists` (`install/sql/install_varient.sql:1764-1769`): `post_id`, `user_id`, `created_at` — a plain save/unsave join table, one row per (user, post). This is the same shape as nkhoj's existing Bookmark feature (`app/Domains/Blog/Models/Bookmark.php` / `BookmarkController.php`, confirmed present this session). **nkhoj already has the equivalent feature** under a different name — this is not a gap in capability, only (if anything) a gap in whether "Reading List" is surfaced as prominently in nkhoj's UI as Varient's dedicated "Reading List" page is. Worth a quick UI-surface check before assuming any backend work is needed here.

## D. Voting Poll (sidebar widget)

Covered in full in `10-post-formats-and-content-system.md` §E — ten hardcoded `optionN` columns on `polls`, separate from the in-post poll format. Not duplicated here.

## E. Social sharing & social media links

**VERIFIED, lightly.** `users.social_media_data` and `settings.social_media_data` (both `text`, `install/sql/install_varient.sql`) store per-user and sitewide social links respectively — not independently confirmed whether these are JSON or PHP-serialized (the pattern seen elsewhere in this codebase, `10-post-formats-and-content-system.md` §D, makes `serialize()` the more likely bet, but this specific column was not traced to its write site). Share buttons themselves are presumably static share-URL templates (Facebook/Twitter/etc. `sharer.php`-style links) rendered in `_post_share.php` partials (`app/Views/themes/{classic,magazine}/post/_post_share.php`, confirmed to exist, not read in full) — standard practice, nothing distinctive to report.

## F. Author Reward System — the same ledger-integrity gap already flagged for Sngine, now confirmed a third time

**VERIFIED, and this is the most significant finding in this file.** Varient's "Author Reward System" pays post authors per unique pageview: `post_pageviews_month` (`post_id`, `post_user_id`, `ip_address`, `reward_amount`, `visit_hash`, `created_at` — `install/sql/install_varient.sql:1640-1648`) records one row per (deduplicated, via `visit_hash`) view, and `users.balance` (a plain `double` column) is the author's running total. Authors cash out via `payouts` (status-gated, admin-approved — `RewardModel::approvePayout()`, `app/Models/RewardModel.php:173-186`).

The balance-mutation code itself, `RewardModel::updateUserBalance()` (`app/Models/RewardModel.php:187-198`):

```php
public function updateUserBalance($userId, $amount) {
    $user = getUserById($userId);
    if (!empty($user) && $amount > 0) {
        $balance = $user->balance - $amount;
        if ($balance < 0) { $balance = 0; }
        return $this->builderUsers->where('id', $user->id)->update(['balance' => $balance]);
    }
    return false;
}
```

— is a direct `UPDATE users SET balance = ...` with **no surrounding transaction** (no `$this->db->transStart()`/`transComplete()` pairing visible at this call site) and **no corresponding ledger/journal row written alongside it**. This is the exact same anti-pattern this workspace's `engineering/database-analysis.md` / `engineering/security-audit.md` already flag as **"the single biggest architectural risk found in Sngine's money-handling design"** (a balance column with no transactional link to ledger rows) — and it is now **confirmed independently in a third unrelated commercial PHP codebase** (Sngine, BeMusic's narrower invoices-with-no-amount-column gap, and now Varient's reward balance). Three independently-built commercial PHP products in this research set all take the shortcut of treating a user's money/credit balance as a bare mutable integer rather than a derived sum over an append-only ledger.

- RECOMMENDATION (reaffirming, not new): if nkhoj ever builds anything that moves a balance — reward points, ad revenue share, wallet credit, anything — it must be modeled as an append-only ledger table (`balance_transactions` or similar, each row immutable, signed amount, reason, foreign keys to the triggering event) with the displayed "balance" being a `SUM()` over that ledger (cached/materialized if needed for read performance), never a bare column mutated in place outside a DB transaction. This is now a 3-for-3 pattern across every commercial reference system this workspace has studied — treat it as a settled, non-negotiable requirement for any future nkhoj monetization feature, not an open design question.
