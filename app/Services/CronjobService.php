<?php

namespace App\Services;

use App\Domains\GovInfo\Models\InformationSource;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * A single HTTP-pingable cron endpoint (see routes/web.php: GET /cronjob.php)
 * that drives every background task in the app, modeled on Sngine's
 * cronjob.php / includes/functions-cronjob.php: one URL, hit every 5 minutes
 * by SSH crontab, cPanel's cron UI, or a Docker sidecar, authenticated by a
 * rotatable key — no `php artisan schedule:run` crontab entry required.
 *
 * Settings (enabled, key) live in SiteSettingsService; everything else here
 * is frequently-written runtime state, so it lives in cache instead of the
 * settings file to avoid clobbering a concurrent admin settings save.
 */
class CronjobService
{
    private const CACHE_PREFIX = 'cronjob:';

    public function __construct(private SiteSettingsService $settings) {}

    public function enabled(): bool
    {
        return (bool) ($this->settings->get()['cronjob']['enabled'] ?? false);
    }

    public function setEnabled(bool $enabled): void
    {
        $s = $this->settings->get();
        $s['cronjob']['enabled'] = $enabled;
        $this->settings->save($s);
    }

    public function hash(): string
    {
        $hash = $this->settings->get()['cronjob']['hash'] ?? null;

        return is_string($hash) && $hash !== '' ? $hash : $this->resetKey();
    }

    public function resetKey(): string
    {
        $key = Str::random(32);
        $s = $this->settings->get();
        $s['cronjob']['hash'] = $key;
        $this->settings->save($s);

        return $key;
    }

    public function keyValid(?string $key): bool
    {
        return is_string($key) && $key !== '' && hash_equals($this->hash(), $key);
    }

    /** Non-overlapping guard for concurrent pings; released by the caller via the returned Lock. */
    public function lock(): Lock
    {
        return Cache::lock(self::CACHE_PREFIX.'lock', 300);
    }

    /**
     * Record this run's start, throttled to once a minute. Returns the
     * previous last-run timestamp (or null if this is the first run ever),
     * or false if a run already happened within the last minute.
     */
    public function start(): string|false|null
    {
        $lastRun = Cache::get(self::CACHE_PREFIX.'last_run');
        $since = $lastRun ? now()->diffInSeconds(Carbon::parse($lastRun)) : -1;

        if ($since >= 0 && $since < 60) {
            return false;
        }

        $interval = $lastRun ? max(0, $since) : 0;
        $interval = $interval > 172800 ? 0 : $interval; // treat a 2+ day gap as a fresh start

        $now = now();
        Cache::forever(self::CACHE_PREFIX.'last_run', $now->toIso8601String());
        Cache::forever(self::CACHE_PREFIX.'last_run_ip', $this->ip());
        Cache::forever(self::CACHE_PREFIX.'last_run_source', $this->source());
        Cache::forever(self::CACHE_PREFIX.'interval', $interval);

        return $lastRun;
    }

    public function dailyDue(): bool
    {
        $today = now()->toDateString();
        $last = Cache::get(self::CACHE_PREFIX.'daily_last_run');

        if ($last === $today) {
            return false;
        }

        Cache::forever(self::CACHE_PREFIX.'daily_last_run', $today);

        return true;
    }

    public function hourlyDue(?string $lastRun): bool
    {
        if (! $lastRun) {
            return true;
        }

        return Carbon::parse($lastRun)->format('Y-m-d H') !== now()->format('Y-m-d H');
    }

    /** `?test=1` — proves the link and key work without running any task. */
    public function recordTest(): void
    {
        $since = $this->secondsSince(Cache::get(self::CACHE_PREFIX.'last_test'));
        if ($since < 0 || $since >= 60) {
            Cache::forever(self::CACHE_PREFIX.'last_test', now()->toIso8601String());
            Cache::forever(self::CACHE_PREFIX.'last_test_ip', $this->ip());
            Cache::forever(self::CACHE_PREFIX.'last_test_source', $this->source());
        }
    }

    public function recordRefused(?string $key): void
    {
        if (! is_string($key) || $key === '' || strlen($key) > 255) {
            return;
        }

        $since = $this->secondsSince(Cache::get(self::CACHE_PREFIX.'last_refused'));
        if ($since < 0 || $since >= 60) {
            Cache::forever(self::CACHE_PREFIX.'last_refused', now()->toIso8601String());
            Cache::forever(self::CACHE_PREFIX.'last_refused_ip', $this->ip());
        }
    }

    public function refusedRecent(): bool
    {
        $refused = Cache::get(self::CACHE_PREFIX.'last_refused');
        if (! $refused || $this->secondsSince($refused) > 172800) {
            return false;
        }

        $lastRun = Cache::get(self::CACHE_PREFIX.'last_run');

        return ! $lastRun || Carbon::parse($refused)->gt(Carbon::parse($lastRun));
    }

    public function lastRun(): ?string
    {
        return Cache::get(self::CACHE_PREFIX.'last_run');
    }

    public function lastTest(): ?string
    {
        return Cache::get(self::CACHE_PREFIX.'last_test');
    }

    public function dailyLastRun(): ?string
    {
        return Cache::get(self::CACHE_PREFIX.'daily_last_run');
    }

    public function lastRefused(): ?string
    {
        return Cache::get(self::CACHE_PREFIX.'last_refused');
    }

    public function lastRefusedIp(): ?string
    {
        return Cache::get(self::CACHE_PREFIX.'last_refused_ip');
    }

    /** disabled | pending | stopped | late | running */
    public function status(): string
    {
        if (! $this->enabled()) {
            return 'disabled';
        }

        $lastRun = $this->lastRun();
        if (! $lastRun) {
            return 'pending';
        }

        $age = $this->secondsSince($lastRun);
        if ($age > 172800) {
            return 'stopped';
        }

        $interval = (int) Cache::get(self::CACHE_PREFIX.'interval', 0);
        if ($age > 1200 || $interval > 1200) {
            return 'late';
        }

        return 'running';
    }

    public function statusMessage(string $status): string
    {
        if (in_array($status, ['pending', 'late', 'stopped'], true) && $this->refusedRecent()) {
            $refused = Carbon::parse($this->lastRefused())->format('j M Y, H:i');
            $ip = $this->lastRefusedIp();
            $message = $ip
                ? "A cronjob request was refused on {$refused} from {$ip} because its key is wrong."
                : "A cronjob request was refused on {$refused} because its key is wrong.";

            return $message.' If you reset the key, copy the new command from the Setup Guide and update it on your server, in cPanel or in Docker.';
        }

        return match ($status) {
            'disabled' => "The cronjob is off, so background tasks for nkhoj don't run automatically.",
            'pending' => 'The cronjob is on but hasn\'t run yet. Add the command to your server so background tasks can start.',
            'stopped' => "The cronjob hasn't run for more than 2 days, so background tasks have stopped. Check the command on your server.",
            'late' => "The cronjob isn't running often enough, so background tasks can be late. Make sure your server runs it every 5 minutes.",
            default => '',
        };
    }

    /**
     * The live task registry shown in Admin > Tools > Cronjob > Automatic
     * Tasks: every command this endpoint drives, whether it's currently
     * relevant, and — if not — a plain-English reason with a settings link.
     * Mirrors Sngine's cronjob_tasks() (functions-cronjob.php).
     */
    public function tasks(): array
    {
        $settings = $this->settings->get();
        $admin = '/admin';

        $tasks = [
            [
                'title' => 'Announcements',
                'text' => 'Sends notices for announcements that have now started',
                'reasons' => [],
            ],
            [
                'title' => 'Newsletter',
                'text' => 'Sends the next batch of queued newsletter emails to subscribed members',
                'reasons' => [],
            ],
            [
                'title' => 'Government Sources',
                'text' => 'Collects new notices from government sources, then drafts posts for the ones set to auto-draft',
                'reasons' => [
                    [InformationSource::where('enabled', true)->doesntExist(), 'No government sources are enabled', $admin.'/gov-sources', 'Settings'],
                ],
            ],
            [
                'title' => 'Push Notifications',
                'text' => 'Sends queued phone and desktop alerts',
                'reasons' => [
                    [empty($settings['notifications']['push_enabled']), 'Push notifications are off', $admin.'/notifications-settings', 'Settings'],
                ],
            ],
            [
                'title' => 'Referral Rewards',
                'text' => 'Pays invite rewards that have become due',
                'reasons' => [
                    [empty(CoinRewards::settings()['referrals_enabled']), 'Referral rewards are off', $admin.'/rewards', 'Settings'],
                ],
            ],
            [
                'title' => 'AI Auto-Posts',
                'text' => 'Generates draft posts from configured topics, twice a day',
                'reasons' => [
                    [!\App\Services\AiKeys::has('gemini'), 'No Gemini API key is set', $admin.'/ai-settings', 'Settings'],
                ],
            ],
            [
                'title' => 'Scheduled Posts',
                'text' => 'Publishes posts whose scheduled time has passed',
                'reasons' => [],
            ],
            [
                'title' => 'Search Index',
                'text' => "Builds the posts search index until it's ready",
                'reasons' => [
                    [! SearchIndexer::needsRebuild(), 'The search index is ready', $admin.'/search-index', 'Search Index'],
                ],
            ],
            [
                'title' => 'Account Deletion',
                'text' => 'Purges accounts that requested deletion 30+ days ago',
                'reasons' => [],
            ],
            [
                'title' => 'Disappearing Messages',
                'text' => 'Purges expired disappearing direct messages',
                'reasons' => [],
            ],
            [
                'title' => 'Stories',
                'text' => "Deletes stories that have passed their 24-hour expiry and aren't saved to a Highlight",
                'reasons' => [],
            ],
            [
                'title' => 'Bans',
                'text' => 'Lifts timed bans whose expiry has passed',
                'reasons' => [],
            ],
            [
                'title' => 'OTP Codes',
                'text' => 'Deletes expired one-time verification codes',
                'reasons' => [],
            ],
            [
                'title' => 'Badges',
                'text' => 'Checks automatic badge criteria and expires badges that no longer qualify',
                'reasons' => [],
            ],
            [
                'title' => 'Hashtags',
                'text' => 'Refreshes daily and weekly hashtag summaries',
                'reasons' => [],
            ],
            [
                'title' => 'Topics',
                'text' => 'Files old posts with no topic yet, by the Topics word/hashtag rules',
                'reasons' => [
                    [empty($settings['file_old_posts']), 'File Old Posts is off', $admin.'/topics/settings', 'Settings'],
                ],
            ],
            [
                'title' => 'Spam Guard',
                'text' => 'Runs waiting AI Spam Guard checks through fingerprint matching and the AI provider',
                'reasons' => [],
            ],
            [
                'title' => 'Site Health Scan',
                'text' => 'Checks dependencies for known vulnerabilities, outdated packages, uploads and database health once a day',
                'reasons' => [],
            ],
            [
                'title' => 'Site Health Auto-patch',
                'text' => 'Once a week, asks GitHub to test the safe package updates and open a pull request for you to approve',
                'reasons' => [
                    [empty($settings['site_health']['auto_patch']), 'Weekly auto-patch is off', $admin.'/site-health', 'Site Health'],
                ],
            ],
            [
                'title' => 'Background Jobs',
                'text' => 'Drains the blog, QnA, support, account and notification job queues',
                'reasons' => [],
            ],
            [
                'title' => 'Log Cleanup',
                'text' => 'Removes old schedule and email log entries',
                'reasons' => [],
            ],
        ];

        foreach ($tasks as &$task) {
            $reason = current(array_filter($task['reasons'], fn ($row) => (bool) $row[0]));
            $task['active'] = $reason === false;
            $task['reason'] = $reason ? ['text' => $reason[1], 'url' => $reason[2], 'link' => $reason[3]] : null;
            unset($task['reasons']);
        }

        return $tasks;
    }

    /** Server-side "Test Now": the admin page pinging its own cron endpoint. */
    public function testRequest(): string
    {
        $url = url('/cronjob.php?test=1');

        try {
            $response = Http::timeout(20)->connectTimeout(10)
                ->withHeaders(['X-Cron-Key' => $this->hash()])
                ->get($url);
        } catch (\Throwable $e) {
            throw new \RuntimeException("Your server couldn't reach the cronjob link ({$e->getMessage()}).");
        }

        if ($response->status() !== 200) {
            throw new \RuntimeException("The cronjob link replied with HTTP {$response->status()} instead of OK. Your site may be offline, updating or blocking the request.");
        }

        if (! str_starts_with(trim($response->body()), 'OK')) {
            throw new \RuntimeException('The cronjob link replied without OK. Your site may be offline, updating or blocking the request.');
        }

        return trim(mb_substr($response->body(), 0, 300));
    }

    private function secondsSince(?string $timestamp): int
    {
        return $timestamp ? now()->diffInSeconds(Carbon::parse($timestamp)) : -1;
    }

    private function ip(): string
    {
        return request()->ip() ?? '';
    }

    /** "server" for a loopback hit, "private" for a private-range hit, '' (unknown) once anything proxies the request. */
    private function source(): string
    {
        $request = request();
        foreach (['cf-connecting-ip', 'x-forwarded-for', 'x-real-ip', 'client-ip', 'forwarded'] as $header) {
            if ($request->hasHeader($header)) {
                return '';
            }
        }

        $ip = $request->server('REMOTE_ADDR', '');
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return '';
        }

        if (str_starts_with($ip, '127.') || $ip === '::1' || $ip === $request->server('SERVER_ADDR', '')) {
            return 'server';
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) ? '' : 'private';
    }
}
