<?php

namespace App\Http\Controllers;

use App\Domains\Rewards\Services\Referrals;
use App\Jobs\IndexSearchBatchJob;
use App\Jobs\PurgeDeletedAccounts;
use App\Services\CronjobService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

/**
 * The public, HTTP-pingable cron endpoint: GET /cronjob.php, hit every 5
 * minutes by SSH crontab, cPanel's cron UI, or a Docker sidecar — see
 * Admin > Tools > Cronjob > Setup Guide. Needs no shell/SSH access to the
 * server and no `php artisan schedule:run` crontab entry: this one URL
 * drives every background task directly. Modeled on Sngine's cronjob.php.
 */
class CronjobRunController extends Controller
{
    public function run(Request $request, CronjobService $cron)
    {
        $key = $request->header('X-Cron-Key') ?? $request->query('key');

        if (! $cron->keyValid($key)) {
            $cron->recordRefused($key);
            abort(404);
        }

        if ($request->has('test')) {
            $cron->recordTest();

            return response(
                $cron->enabled()
                    ? "OK: the cronjob link works and the key is correct. The cronjob is on.\n"
                    : "OK: the cronjob link works and the key is correct, but the cronjob is off. Turn it on in Admin -> Tools -> Cronjob.\n",
                200,
                ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store'],
            );
        }

        if (! $cron->enabled()) {
            return response('', 204);
        }

        $lock = $cron->lock();
        if (! $lock->get()) {
            return response('', 204);
        }

        try {
            ignore_user_abort(true);
            @set_time_limit(0);

            $lastRun = $cron->start();
            if ($lastRun === false) {
                return response('', 204);
            }

            if ($cron->dailyDue()) {
                $this->runDailyTasks();
            }

            $this->runEveryTimeTasks($cron, $lastRun);
        } finally {
            $lock->release();
        }

        return response('', 204);
    }

    private function runDailyTasks(): void
    {
        $this->task(fn () => Artisan::call('messages:purge-expired'));
        $this->task(fn () => Artisan::call('bans:delete-expired'));
        $this->task(fn () => Artisan::call('otp:delete-expired'));
        $this->task(fn () => Artisan::call('logs:clean'));
        $this->task(fn () => Artisan::call('visa:remind'));
        $this->task(fn () => Artisan::call('visa:watch'));
        $this->task(fn () => PurgeDeletedAccounts::dispatchSync());
        $this->task(fn () => Artisan::call('site-health:scan', ['--source' => 'cron']));
        // Opens a tested pull request with safe updates at most once a week, only when switched on.
        $this->task(fn () => Artisan::call('site-health:auto-patch'));
    }

    private function runEveryTimeTasks(CronjobService $cron, ?string $lastRun): void
    {
        $this->task(fn () => Artisan::call('announcements:notify'));
        $this->task(fn () => Artisan::call('newsletter:send'));
        $this->task(fn () => Artisan::call('gov:collect'));
        $this->task(fn () => Artisan::call('gov:draft'));
        $this->task(fn () => Artisan::call('push:send'));
        $this->task(fn () => app(Referrals::class)->settle());
        $this->task(fn () => Artisan::call('posts:publish-scheduled'));
        $this->task(fn () => Artisan::call('stories:purge-expired'));
        $this->task(fn () => Artisan::call('spam-guard:process-queue'));

        // Build the search index a little at a time; no queue worker required.
        $this->task(fn () => IndexSearchBatchJob::runBudget(15));

        // Drain the same named queues routes/console.php schedules queue:work
        // for, so dispatched jobs (notifications, follow digests, etc.) still
        // get processed even if the host's crontab never calls schedule:run.
        $this->task(fn () => Artisan::call('queue:work', ['--queue' => 'blog,default', '--stop-when-empty' => true, '--max-jobs' => 25, '--max-time' => 10]));
        $this->task(fn () => Artisan::call('queue:work', ['--queue' => 'qna', '--stop-when-empty' => true, '--max-jobs' => 25, '--max-time' => 10]));
        $this->task(fn () => Artisan::call('queue:work', ['--queue' => 'support,account,notifications', '--stop-when-empty' => true, '--max-jobs' => 25, '--max-time' => 10]));

        if ($cron->hourlyDue($lastRun)) {
            $this->task(fn () => Artisan::call('badges:check'));
            $this->task(fn () => Artisan::call('hashtags:summary'));
            $this->task(fn () => Artisan::call('topics:file-old-posts'));
        }
    }

    private function task(\Closure $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
