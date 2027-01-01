<?php

namespace App\Domains\Samaj\Services;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Models\SamajPost;
use App\Models\UserEngagement\User;
use Illuminate\Support\Collection;

/**
 * A short "getting started" checklist shown on a member's own view of the Samaj
 * until every step that applies is done — joined, introduced themselves on the
 * Wall, picked a chapter (only when module_chapters is on), met their welcome
 * buddy (only once one has actually been assigned — see BuddyPairing). Each step
 * reads data that already exists for other features rather than tracking its own
 * "onboarding progress" state.
 */
class SamajOnboardingChecklist
{
    public static function forMember(Samaj $samaj, User $user, SamajMember $member): Collection
    {
        $steps = collect([
            ['key' => 'joined', 'label' => 'Joined ' . $samaj->name, 'done' => true],
            ['key' => 'introduced', 'label' => 'Say hello on the Wall', 'done' =>
                SamajPost::where('samaj_id', $samaj->id)->where('user_id', $user->id)->exists()],
        ]);

        if ($samaj->module_chapters) {
            $steps->push(['key' => 'chapter', 'label' => 'Join your local chapter', 'done' =>
                $samaj->chapters()->whereHas('members', fn ($q) => $q->where('user_id', $user->id))->exists()]);
        }

        $steps->push(['key' => 'buddy', 'label' => 'Meet your welcome buddy', 'done' => $member->buddy_met_at !== null]);

        return $steps;
    }
}
