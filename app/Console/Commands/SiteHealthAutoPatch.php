<?php

namespace App\Console\Commands;

use App\Domains\SiteHealth\Models\SiteHealthReport;
use App\Services\SiteHealth\FixPlanner;
use App\Services\SiteHealth\GitHubUpgrades;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Weekly auto-patch: when the owner has switched it on, asks GitHub Actions
 * for one tested pull request with the latest scan's safe (same-major)
 * updates. It never merges or deploys; the pull request waits for the owner.
 * Runs from the daily cronjob tasks and acts at most once every 7 days.
 */
class SiteHealthAutoPatch extends Command
{
    protected $signature = 'site-health:auto-patch {--force : Ignore the 7-day gap}';

    protected $description = 'Opens a tested pull request with safe package updates, at most once a week, when auto-patch is on';

    public function handle(GitHubUpgrades $github, FixPlanner $planner): int
    {
        $settings = $github->settings();

        if (! $settings['auto_patch'] || ! $github->configured()) {
            $this->line('Auto-patch is off or GitHub is not connected.');

            return self::SUCCESS;
        }

        $last = $settings['auto_patch_last'] ? Carbon::parse($settings['auto_patch_last']) : null;
        if (! $this->option('force') && $last && $last->gt(now()->subDays(7))) {
            $this->line('Auto-patch already ran '.$last->diffForHumans().'.');

            return self::SUCCESS;
        }

        // Only an online scan knows what is outdated; an offline one reuses its cached copy.
        $report = SiteHealthReport::latest()->first();
        $plan = $planner->plan($report?->findings);
        $github->markAutoPatched();

        if ($plan['safe_packages'] === []) {
            $this->line('No safe updates waiting.');

            return self::SUCCESS;
        }

        foreach ($plan['safe_packages'] as $ecosystem => $packages) {
            $action = $github->dispatch('safe', $ecosystem, $packages, null, 'auto');
            $this->line("$ecosystem: {$action->status} — ".($action->detail['message'] ?? ''));
        }

        return self::SUCCESS;
    }
}
