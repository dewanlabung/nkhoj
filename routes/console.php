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

Artisan::command('samaj:digest', function (\App\Domains\Samaj\Services\SamajDigest $digest) {
    $this->info('Sent ' . $digest->send() . ' digest notification(s).');
})->purpose('Send each Samaj member their weekly new-posts/proposals/upcoming-events digest');
Schedule::command('samaj:digest')->weeklyOn(1, '08:00')->timezone('Asia/Seoul')->withoutOverlapping(30);

Artisan::command('samaj:escalate-aid', function (\App\Domains\Samaj\Services\AidPostEscalation $escalation) {
    $this->info('Notified admins/mods about ' . $escalation->run() . ' unanswered aid post(s).');
})->purpose('Alert a Samaj\'s admins/mods about mutual-aid "need" posts unanswered for days');
Schedule::command('samaj:escalate-aid')->dailyAt('09:30')->timezone('Asia/Seoul')->withoutOverlapping(30);

Schedule::command('schedule:health')->everyMinute();

// AI auto-post generation — 6:00 AM and 5:00 PM server time. Daily and weekly topics
// run only once; "twice a day" topics run at both times.
Schedule::command('ai:generate-posts')->dailyAt('06:00');
Schedule::command('ai:generate-posts')->dailyAt('17:00')->name('ai-generate-posts-evening');

// AI recipe drafts — once a day is enough since topics default to weekly; off by
// default (ai_recipe_enabled) until an admin turns it on in Admin -> AI Content.
Schedule::command('ai:generate-recipes')->dailyAt('07:00');

// AI question drafts — once a day is enough since topics default to weekly; off by
// default (ai_question_enabled) until an admin turns it on in Admin -> AI Content.
Schedule::command('ai:generate-questions')->dailyAt('07:30');

// AI SEO/FAQ/sources completion for flagged posts — after the morning post/recipe runs so
// it also covers anything they just created; off by default (ai_complete_posts_enabled).
Schedule::command('ai:complete-posts')->dailyAt('08:00');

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

// One-off: storage/app/site_settings.json is a per-deployment runtime file (not covered by the
// rename migration), so a site that had customized its App Menu or Mobile Nav before the
// Communities→Samaj rename can still have a saved '/communities' URL or the old 'communities'
// icon key (which admin.navigation's App Menu editor would now reject as an invalid icon option).
// Safe to run more than once — it's a no-op once nothing old is left.
Artisan::command('samaj:fix-nav-settings', function () {
    $path = storage_path('app/site_settings.json');
    if (!file_exists($path)) {
        $this->info('No storage/app/site_settings.json on this server — nothing to fix.');
        return;
    }

    $settings = json_decode(file_get_contents($path), true) ?? [];
    $changed = 0;

    $fixUrl = function (?string $url) use (&$changed): ?string {
        if ($url === '/communities') { $changed++; return '/samaj'; }
        if ($url === '/communities/create') { $changed++; return '/samaj/create'; }
        if (is_string($url) && str_starts_with($url, '/communities/')) { $changed++; return '/samaj/' . substr($url, strlen('/communities/')); }
        return $url;
    };

    $appMenu = $settings['app_menu'] ?? [];
    foreach ($appMenu as &$item) {
        if (($item['icon'] ?? null) === 'communities') { $item['icon'] = 'samaj'; $changed++; }
        if (($item['label'] ?? null) === 'Communities') { $item['label'] = 'Samaj'; $changed++; }
        if (($item['label'] ?? null) === 'Create Community') { $item['label'] = 'Create Samaj'; $changed++; }
        if (isset($item['url'])) { $item['url'] = $fixUrl($item['url']); }
    }
    unset($item);
    if (isset($settings['app_menu'])) { $settings['app_menu'] = $appMenu; }

    $mobileNav = $settings['mobile_nav'] ?? [];
    foreach ($mobileNav as &$slot) {
        if (isset($slot['url'])) { $slot['url'] = $fixUrl($slot['url']); }
    }
    unset($slot);
    if (isset($settings['mobile_nav'])) { $settings['mobile_nav'] = $mobileNav; }

    // Since the "multiple named menus" feature, app_menu/mobile_nav live as items inside
    // settings.menus[*], keyed by position — fix every menu there too, whichever shape it is.
    // (References only bind to a real array element, never to the "?? []" fallback, so this
    // guards on isset() and loops the array directly rather than "$settings['menus'] ?? []".)
    if (isset($settings['menus'])) {
        foreach ($settings['menus'] as &$menu) {
            if (!isset($menu['items'])) {
                continue;
            }
            // "$menu['items'] ?? []" would look right here but silently breaks reference
            // binding even when the key is set, so the isset() guard above stands in for it.
            foreach ($menu['items'] as &$item) {
                if ($menu['position'] === 'app-menu-grid') {
                    if (($item['icon'] ?? null) === 'communities') { $item['icon'] = 'samaj'; $changed++; }
                    if (($item['label'] ?? null) === 'Communities') { $item['label'] = 'Samaj'; $changed++; }
                    if (($item['label'] ?? null) === 'Create Community') { $item['label'] = 'Create Samaj'; $changed++; }
                }
                if (isset($item['url'])) { $item['url'] = $fixUrl($item['url']); }
            }
            unset($item);
        }
        unset($menu);
    }

    if ($changed === 0) {
        $this->info('Nothing to fix — no /communities or "communities" icon references found.');
        return;
    }

    file_put_contents($path, json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    \Illuminate\Support\Facades\Cache::forget('app_menu_items');
    \Illuminate\Support\Facades\Cache::forget('mobile_nav_items');
    $this->info("Fixed {$changed} stale Communities reference(s) in site_settings.json.");
})->purpose('Patch storage/app/site_settings.json: fix any stale /communities nav URL or icon key left from the Samaj rename');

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
