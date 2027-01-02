<?php

namespace App\Domains\Account\Services;

use App\Models\UserEngagement\User;
use Illuminate\Support\Facades\DB;

class BlockService
{
    /**
     * Blocking also unfollows both directions — a block is a stronger, deliberate
     * severing of the relationship, so a stale follow row (accepted or still
     * pending) must not survive it. See the social-graph skill's block pattern.
     */
    public function block(User $actor, int $targetId): void
    {
        if ($actor->id === $targetId) {
            return;
        }

        DB::table('blocks')->insertOrIgnore([
            'blocker_id' => $actor->id,
            'blocked_id' => $targetId,
            'created_at' => now(),
        ]);

        DB::table('followers')->where(function ($q) use ($actor, $targetId) {
            $q->where('follower_id', $actor->id)->where('following_id', $targetId);
        })->orWhere(function ($q) use ($actor, $targetId) {
            $q->where('follower_id', $targetId)->where('following_id', $actor->id);
        })->delete();
    }

    public function unblock(User $actor, int $targetId): void
    {
        DB::table('blocks')->where('blocker_id', $actor->id)->where('blocked_id', $targetId)->delete();
    }

    public function blockedByMe(User $actor)
    {
        return $actor->blockedUsers()->select('users.id', 'users.name', 'users.username', 'users.avatar_url')->orderBy('blocks.created_at', 'desc')->paginate(30);
    }
}
