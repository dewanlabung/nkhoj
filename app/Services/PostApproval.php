<?php

namespace App\Services;

use App\Models\UserEngagement\User;

/** The approval switches on Admin > Settings > General and Content. */
class PostApproval
{
    /**
     * True when this author's post must wait as a draft for an admin or editor.
     * $post is null for a new post.
     */
    /** New questions, recipes and group posts, which have no draft edits of their own. */
    public static function holdsNew(User $author): bool
    {
        return self::mustHold($author, 'published');
    }

    public static function mustHold(User $author, string $wanted, $post = null): bool
    {
        if ($author->isAdmin() || $author->isEditor() || !in_array($wanted, ['published', 'scheduled'], true)) {
            return false;
        }

        $s = app(SiteSettingsService::class)->get();
        $edits = (bool) ($s['require_approval_edited'] ?? false);

        if ($post && $post->status === 'published') {
            return $edits;
        }

        return ($s['require_post_approval'] ?? false)
            || ($s['require_approval_new'] ?? false)
            || ($edits && $post?->published_at);
    }
}
