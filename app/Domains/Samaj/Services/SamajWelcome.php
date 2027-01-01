<?php

namespace App\Domains\Samaj\Services;

use App\Domains\Samaj\Models\Samaj;
use App\Jobs\CreateNotification;
use App\Models\UserEngagement\User;

/**
 * Sends one consolidated "Welcome to {Samaj}" notification to a newly-approved
 * member, instead of the separate buddy-assigned ping (and, depending on the
 * approval path, a join-approved ping) piling up on the same join. Call this —
 * never BuddyPairing::assign() directly — from every approval path (instant
 * public join, admin approval of a pending request, invite acceptance): it
 * pairs the buddy itself and folds the result, plus a pointer to Resources and
 * Chapters when those modules are on, into one message.
 */
class SamajWelcome
{
    public static function send(Samaj $samaj, User $newcomer): void
    {
        $buddy = BuddyPairing::assign($samaj, $newcomer);

        $lines = [];
        if ($buddy) {
            $lines[] = "{$buddy->name} is your welcome buddy — feel free to say hi, or they'll reach out.";
        }
        if ($samaj->module_resources) {
            $lines[] = 'The Resources tab has trusted local contacts — doctors, lawyers and more.';
        }
        if ($samaj->module_chapters) {
            $lines[] = 'The Chapters tab can connect you with members near you.';
        }

        CreateNotification::dispatch($newcomer->id, 'samaj_welcome', [
            'title'   => 'Welcome to ' . $samaj->name,
            'message' => $lines ? ("You're now a member of {$samaj->name}. " . implode(' ', $lines))
                : "You're now a member of {$samaj->name}.",
            'url'     => "/samaj/{$samaj->slug}",
        ]);
    }
}
