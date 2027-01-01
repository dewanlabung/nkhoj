<?php

use App\Models\ScheduleLog;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\Stopwatch\Stopwatch;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Scheduler health check — canary job proving cron is alive (every minute)
Artisan::command('announcements:notify', function (\App\Domains\Announcement\Services\AnnouncementService $service) {
    \App\Domains\Announcement\Models\Announcement::live()->where('send_notification', true)->whereNull('notified_at')
        ->get()->each(fn ($a) => $service->notifyIfDue($a));
})->purpose('Send notices for announcements that have now started');
Schedule::command('announcements:notify')->everyFiveMinutes();

Artisan::command('newsletter:send', function (\App\Services\Newsletter\Mailing $mailing) {
    $this->info('Handled ' . $mailing->sendBatch());
})->purpose('Send the next batch of queued newsletter emails');
Schedule::command('newsletter:send')->everyMinute()->withoutOverlapping();

Schedule::command('gov:collect')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('gov:draft')->everyFiveMinutes()->withoutOverlapping(10);

Artisan::command('push:send', function (\App\Domains\Notification\Services\PushQueue $queue) {
    $result = $queue->sendDue();
    \Illuminate\Support\Facades\Cache::forever('push:last_run', now()->toIso8601String());
    $this->info("Sent {$result['sent']}, failed {$result['failed']}");
})->purpose('Send queued phone and desktop alerts');
Schedule::command('push:send')->everyMinute()->withoutOverlapping(5);

Artisan::command('referrals:settle', function (\App\Domains\Rewards\Services\Referrals $referrals) {
    $this->info('Handled ' . $referrals->settle());
})->purpose('Pay invite rewards that have become due');
Schedule::command('referrals:settle')->hourly();

Artisan::command('visa:remind', function (\App\Domains\Visa\Services\VisaReminders $reminders) {
    $this->info('Sent ' . $reminders->send());
})->purpose('Remind members their visa or contract is ending');
Artisan::command('visa:watch', function (\App\Domains\Visa\Services\VisaNoticeWatch $watch) {
    $done = $watch->run();
    $this->info("Read {$done['read']} notices, {$done['suggested']} suggestions waiting for review.");
})->purpose('Find visa changes in collected government notices');
Schedule::command('visa:watch')->dailyAt('08:23')->timezone('Asia/Seoul')->withoutOverlapping(30);
Schedule::command('visa:remind')->dailyAt('09:00')->timezone('Asia/Seoul');

Schedule::command('schedule:health')->everyMinute();

// AI auto-post generation — 6:00 AM and 5:00 PM server time. Daily and weekly topics
// run only once; "twice a day" topics run at both times.
Schedule::command('ai:generate-posts')->dailyAt('06:00');
Schedule::command('ai:generate-posts')->dailyAt('17:00')->name('ai-generate-posts-evening');

// Auto-publish posts whose scheduled_at has passed
Schedule::command('posts:publish-scheduled')->everyFiveMinutes();

// Purge accounts that requested deletion 30+ days ago
Schedule::job(new \App\Jobs\PurgeDeletedAccounts)->daily();

// Purge expired disappearing DMs
Schedule::command('messages:purge-expired')->hourly();

// Purge expired 24-hour stories
Schedule::command('stories:purge-expired')->hourly();

Artisan::command('samaj:close-expired-proposals', function () {
    $this->info('Closed ' . \App\Domains\Samaj\Services\ProposalVoting::closeExpired() . ' proposal(s).');
})->purpose('Tally and decide Samaj proposals whose voting deadline has passed');
Schedule::command('samaj:close-expired-proposals')->everyFiveMinutes()->withoutOverlapping();

// Clean old log table entries
Schedule::command('logs:clean')->daily();

// Purge expired ban records (timed bans whose expiry has passed)
Schedule::command('bans:delete-expired')->daily();

// Purge expired OTP verification codes
Schedule::command('otp:delete-expired')->hourly();

// ── Domain-isolated queue workers (shared hosting friendly) ───────────────
// Use --stop-when-empty so processes exit and do not stay running.
// Adjust max-jobs / max-time if your host has strict limits.

Schedule::command('queue:work --queue=blog,default --stop-when-empty --max-jobs=25 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->name('queue-blog');

Schedule::command('queue:work --queue=qna --stop-when-empty --max-jobs=25 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->name('queue-qna');

Schedule::command('queue:work --queue=support,account,notifications --stop-when-empty --max-jobs=25 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->name('queue-other');

// ── Schedule monitoring ─────────────────────────────────────────────────
// Attach before/after hooks to every scheduled event to record run history.
app()->booted(function () {
    $schedule = app(\Illuminate\Console\Scheduling\Schedule::class);

    foreach ($schedule->events() as $event) {
        $stopwatch  = new Stopwatch(true);
        $ranAt      = null;
        $watchKey   = $event->command ?? ($event->description ?? 'closure');

        $event->before(function () use ($watchKey, $stopwatch, &$ranAt) {
            $ranAt = now();
            try { $stopwatch->start($watchKey); } catch (\Throwable) {}
        });

        $event->after(function (\Illuminate\Support\Stringable $output) use (
            $event, $watchKey, $stopwatch, &$ranAt
        ) {
            $duration = 0;
            try {
                $stopwatch->stop($watchKey);
                $duration = (int) abs($stopwatch->getEvent($watchKey)->getDuration());
            } catch (\Throwable) {}

            // Extract the artisan command signature
            $signature = $watchKey;
            if ($event->command) {
                $parts       = collect(explode(' ', $event->command));
                $artisanIdx  = $parts->search(fn($s) => trim($s, '\'"') === 'artisan');
                if ($artisanIdx !== false) {
                    $signature = $parts->slice($artisanIdx + 1)->implode(' ');
                }
            }

            $data = [
                'command'   => $signature,
                'output'    => trim(mb_substr($output->toString(), 0, 1000), "\n"),
                'exit_code' => $event->exitCode ?? 0,
                'duration'  => $duration,
            ];

            $existing = ScheduleLog::query()
                ->where('command', $signature)
                ->where('exit_code', $event->exitCode ?? 0)
                ->where('ran_at', '>=', now()->subHour())
                ->first();

            if ($existing) {
                $existing->fill([...$data, 'ran_at' => $ranAt, 'count_in_last_hour' => $existing->count_in_last_hour + 1])->save();
            } else {
                ScheduleLog::create([...$data, 'ran_at' => $ranAt, 'count_in_last_hour' => 1]);
            }
        });
    }
});

// Automatic badges, badge expiry and proof-file cleanup
Schedule::command('badges:check')->hourly()->withoutOverlapping();

// Daily and weekly hashtag summaries
Schedule::command('hashtags:summary')->hourly()->withoutOverlapping();

// Files posts that have no topic yet, by the Topics word/hashtag rules; no-ops unless File Old Posts is on
Schedule::command('topics:file-old-posts')->hourly()->withoutOverlapping();

Schedule::command('spam-guard:process-queue')->everyFiveMinutes()->withoutOverlapping();
