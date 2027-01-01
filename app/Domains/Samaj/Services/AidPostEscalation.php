<?php

namespace App\Domains\Samaj\Services;

use App\Domains\Samaj\Models\SamajAidPost;
use App\Jobs\CreateNotification;

/**
 * NKHOJ has no DM system, so once a mutual-aid "need" post gets no response for a few
 * days there's no human fallback — the poster is just stuck. This notifies the Samaj's
 * admins/mods once per post (escalated_at makes it fire only the first time a post
 * crosses the threshold, not every run) so a person can step in manually, e.g. reach out
 * directly or mention it in the Wall.
 */
class AidPostEscalation
{
    private const DAYS_UNANSWERED = 3;

    public function run(): int
    {
        $notified = 0;

        SamajAidPost::with('samaj.admins')
            ->where('type', 'need')
            ->where('status', 'open')
            ->whereNull('escalated_at')
            ->where('created_at', '<=', now()->subDays(self::DAYS_UNANSWERED))
            ->whereDoesntHave('responses')
            ->chunkById(100, function ($posts) use (&$notified) {
                foreach ($posts as $post) {
                    $samaj = $post->samaj;
                    if (!$samaj) {
                        continue;
                    }

                    foreach ($samaj->admins as $admin) {
                        CreateNotification::dispatch($admin->user_id, 'samaj_aid_escalated', [
                            'title'   => 'An unanswered request for help',
                            'message' => "\"{$post->title}\" in {$samaj->name} has had no response in " . self::DAYS_UNANSWERED . ' days — might be worth a look.',
                            'url'     => "/samaj/{$samaj->slug}?tab=aid",
                        ]);
                        $notified++;
                    }

                    $post->update(['escalated_at' => now()]);
                }
            });

        return $notified;
    }
}
