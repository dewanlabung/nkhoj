<?php

namespace App\Domains\Samaj\Services;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajMember;
use App\Jobs\CreateNotification;
use App\Models\UserEngagement\User;

/**
 * Pairs a newly-approved member with one opted-in "buddy" for a welcome nudge.
 * Deliberately lightweight, per the owner's call: NKHOJ has no DM system, so this
 * only sends a notification to each side pointing at the other's profile — it does
 * not open a conversation. No weighting/fairness logic either; picking at random
 * is enough for an opt-in pool that's expected to stay small per Samaj.
 */
class BuddyPairing
{
    public static function assign(Samaj $samaj, User $newcomer): void
    {
        $buddy = SamajMember::where('samaj_id', $samaj->id)
            ->buddies()
            ->where('user_id', '!=', $newcomer->id)
            ->with('user')
            ->inRandomOrder()
            ->first();

        if (!$buddy || !$buddy->user) {
            return;
        }

        CreateNotification::dispatch($buddy->user_id, 'samaj_buddy_assigned', [
            'title'   => 'Say hi to a new member',
            'message' => "{$newcomer->name} just joined {$samaj->name} — you're their welcome buddy. Say hi!",
            'url'     => "/profile/{$newcomer->username}",
        ]);

        CreateNotification::dispatch($newcomer->id, 'samaj_buddy_assigned', [
            'title'   => 'Meet your welcome buddy',
            'message' => "{$buddy->user->name} is your buddy in {$samaj->name} — feel free to say hi, or they'll reach out.",
            'url'     => "/profile/{$buddy->user->username}",
        ]);
    }
}
