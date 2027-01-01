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
 * not open a conversation.
 *
 * Picks whichever opted-in buddy was assigned longest ago (never-assigned buddies
 * first, via NULL ordering), not a random one — a flat random pick is fine for a
 * handful of opted-in members, but as a Samaj grows the same generous person keeps
 * getting picked every time by chance. This is a simple round-robin, not a queue:
 * last_buddy_assigned_at on samaj_members is just a timestamp, updated each time
 * that member is chosen.
 */
class BuddyPairing
{
    public static function assign(Samaj $samaj, User $newcomer): void
    {
        $buddy = SamajMember::where('samaj_id', $samaj->id)
            ->buddies()
            ->where('user_id', '!=', $newcomer->id)
            ->with('user')
            ->orderByRaw('last_buddy_assigned_at IS NOT NULL')
            ->orderBy('last_buddy_assigned_at')
            ->first();

        if (!$buddy || !$buddy->user) {
            return;
        }

        $buddy->update(['last_buddy_assigned_at' => now()]);

        SamajMember::where('samaj_id', $samaj->id)->where('user_id', $newcomer->id)
            ->update(['buddy_met_at' => now()]);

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
