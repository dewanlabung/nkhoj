<?php

namespace App\Domains\Announcement\Jobs;

use App\Domains\Announcement\Models\Announcement;
use App\Domains\Notification\Models\Notification;
use App\Models\UserEngagement\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sends one notification per member, in batches, in the background.
 * The notified_at lock makes sure a second run does nothing (same idea as
 * Sngine's notification_sent lock).
 */
class SendAnnouncementNotifications implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $announcementId) {}

    public function handle(): void
    {
        // Lock first: only one worker can take this announcement.
        $locked = DB::table('site_announcements')
            ->where('id', $this->announcementId)
            ->whereNull('notified_at')
            ->update(['notified_at' => now()]);

        if ($locked === 0) {
            return;
        }

        $a = Announcement::find($this->announcementId);
        if (!$a) {
            return;
        }

        // Skip accounts that asked to be deleted (users.deletion_requested_at).
        $query = User::query();
        if (Schema::hasColumn('users', 'deletion_requested_at')) {
            $query->whereNull('deletion_requested_at');
        }
        if ($a->audience === 'admins') {
            $query->where('role', 'admin');
        }

        $query->chunkById(500, function ($users) use ($a) {
            $rows = $users->map(fn (User $u) => [
                'user_id'    => $u->id,
                'type'       => 'announcement',
                'data'       => json_encode([
                    'announcement_id' => $a->id,
                    'message'         => $a->notification_message ?: $a->title ?: \Illuminate\Support\Str::limit($a->messageText(), 200),
                    'url'             => $a->link_url ?: url('/'),
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ])->all();

            Notification::insert($rows);
        });
    }
}
