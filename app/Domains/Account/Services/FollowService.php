<?php

namespace App\Domains\Account\Services;

use App\Jobs\CreateNotification;
use App\Mail\NewFollowerMail;
use App\Models\UserEngagement\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class FollowService
{
    public function toggle(User $actor, int $targetId): string
    {
        $target  = User::findOrFail($targetId);

        if ($actor->hasBlockRelationshipWith($targetId)) {
            return 'blocked';
        }

        $pivot   = DB::table('followers')->where('follower_id', $actor->id)->where('following_id', $targetId)->first();

        if ($pivot) {
            DB::table('followers')->where('follower_id', $actor->id)->where('following_id', $targetId)->delete();
            return $pivot->status === 'pending' ? 'request_cancelled' : 'unfollowed';
        }

        if ($target->is_private) {
            DB::table('followers')->insert([
                'follower_id'  => $actor->id,
                'following_id' => $targetId,
                'status'       => 'pending',
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);

            CreateNotification::dispatch($targetId, 'follow_request', [
                'requester' => $actor->name,
                'username'  => $actor->username,
            ]);

            return 'requested';
        }

        $actor->following()->attach($targetId, ['status' => 'accepted']);

        CreateNotification::dispatch($targetId, 'follow', [
            'follower' => $actor->name,
            'username' => $actor->username,
        ]);

        if ($target->email) {
            Mail::to($target->email)->queue(new NewFollowerMail($target, $actor));
        }

        return 'followed';
    }

    public function approve(User $owner, int $requesterId): void
    {
        $updated = DB::table('followers')
            ->where('follower_id', $requesterId)
            ->where('following_id', $owner->id)
            ->where('status', 'pending')
            ->update(['status' => 'accepted', 'updated_at' => now()]);

        if ($updated) {
            CreateNotification::dispatch($requesterId, 'follow', [
                'follower' => $owner->name,
                'username' => $owner->username,
            ]);
        }
    }

    public function decline(User $owner, int $requesterId): void
    {
        DB::table('followers')
            ->where('follower_id', $requesterId)
            ->where('following_id', $owner->id)
            ->where('status', 'pending')
            ->delete();
    }

    public function followerCount(int $userId): int
    {
        return User::findOrFail($userId)->followers()->count();
    }
}
