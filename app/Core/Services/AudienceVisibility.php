<?php

namespace App\Core\Services;

use App\Models\UserEngagement\User;

/**
 * Shared "who can see this" logic for any owner/visibility pair (a post's
 * audience, a profile field's audience, ...). Deliberately NOT a polymorphic
 * DB relation — see database/migrations/2026_09_15_120000_fix_comments_table_schema.php
 * and .claude/new-module-playbook.md §3/§4 for why that was already tried here
 * and reverted. Each owning table keeps its own plain visibility column;
 * this class only centralizes the comparison so every column uses the same rule.
 */
class AudienceVisibility
{
    public const PUBLIC_ = 'public';
    public const FRIENDS = 'friends';
    public const ONLY_ME = 'only_me';

    public const OPTIONS = [self::PUBLIC_, self::FRIENDS, self::ONLY_ME];

    public static function canView(string $visibility, int $ownerId, ?User $viewer): bool
    {
        if ($viewer && $viewer->id === $ownerId) {
            return true;
        }

        if ($visibility === self::PUBLIC_) {
            return true;
        }

        if ($visibility === self::FRIENDS) {
            return $viewer !== null && $viewer->isMutualFollowOf($ownerId);
        }

        // only_me, or any unrecognized value — fail closed rather than leak.
        return false;
    }
}
