<?php

namespace App\Services\SiteHealth;

use App\Domains\SiteHealth\Models\SiteHealthAction;
use App\Domains\SiteHealth\Models\SiteHealthReport;
use App\Models\LoggingAnalytics\ScheduleLog;
use App\Services\SiteSettingsService;
use Illuminate\Support\Facades\Artisan;

/**
 * Runs the "safe" repairs that change the live site directly (a setting,
 * caches, table optimisation) inside the safety net:
 *
 *   snapshot → change → health check → roll back if the check fails
 *
 * and records each one in site_health_actions and System logs. Package
 * updates are not here: they go through GitHubUpgrades, never composer on
 * the live server.
 */
class SiteHealthFixer
{
    public function __construct(
        private SafetyNet $safetyNet,
        private HealthCheck $healthCheck,
        private SiteSettingsService $settings,
        private SiteHealthService $siteHealth,
        private FixPlanner $planner,
        private GitHubUpgrades $github,
    ) {}

    public function apply(string $key, ?int $userId): SiteHealthAction
    {
        abort_unless(isset(FixPlanner::LIVE_FIXES[$key]), 404);

        $snapshot = $this->safetyNet->snapshot($key);

        return $this->runInSafetyNet([$key], $snapshot, $userId)[0];
    }

    /**
     * Every live safe fix the latest scan calls for, under one snapshot, then
     * caches, then one GitHub run per package manager for the safe updates.
     *
     * @return array{actions: list<SiteHealthAction>, summary: string}
     */
    public function applyAllSafe(?int $userId): array
    {
        $report = SiteHealthReport::latest()->first();
        $plan = $this->planner->plan($report?->findings);

        $keys = [...collect($plan['live'])->pluck('key')->all(), 'clear_caches'];
        $snapshot = $this->safetyNet->snapshot('fix-all-safe');
        $actions = $this->runInSafetyNet($keys, $snapshot, $userId);

        // Without a GitHub connection there is nowhere to run package updates: say so instead of logging a failure.
        $waiting = [];
        foreach ($plan['safe_packages'] as $ecosystem => $packages) {
            if ($this->github->configured()) {
                $actions[] = $this->github->dispatch('safe', $ecosystem, $packages, $userId);
            } else {
                $waiting = [...$waiting, ...$packages];
            }
        }

        $done = collect($actions)->where('status', 'succeeded')->count();
        $started = collect($actions)->where('status', 'dispatched')->count();
        $failed = collect($actions)->whereIn('status', ['failed', 'rolled_back']);

        $summary = "$done fix(es) applied".($started ? ", $started upgrade run(s) started on GitHub" : '').'.';
        foreach ($failed as $action) {
            $summary .= ' Not done: '.(FixPlanner::LIVE_FIXES[$action->action] ?? 'update '.$action->target).' — '
                .($action->detail['message'] ?? 'see Fix history').'';
        }
        if ($waiting) {
            $summary .= ' Safe package updates ('.implode(', ', $waiting).') wait until GitHub is connected under "GitHub connection and weekly auto-patch".';
        }

        return ['actions' => $actions, 'summary' => $summary];
    }

    /** @return list<SiteHealthAction> */
    private function runInSafetyNet(array $keys, array $snapshot, ?int $userId): array
    {
        $actions = [];

        foreach ($keys as $key) {
            $started = microtime(true);

            try {
                $output = $this->change($key);
                $check = $this->healthCheck->run();
            } catch (\Throwable $e) {
                report($e);
                $output = 'Error: '.$e->getMessage();
                $check = ['ok' => false, 'checks' => [['name' => $key, 'ok' => false, 'detail' => $e->getMessage()]]];
            }

            $status = 'succeeded';
            if (! $check['ok']) {
                // Settings are the only thing a live fix writes that can be put back;
                // caches rebuild themselves and OPTIMIZE TABLE does not change data.
                $this->safetyNet->restoreSettings($snapshot['name']);
                $status = 'rolled_back';
                $output .= "\nHealth check failed, so the saved settings were put back from snapshot {$snapshot['name']}.";
            }

            $actions[] = $this->record($key, $status, $output, $check, $snapshot, $userId, $started);
        }

        return $actions;
    }

    private function change(string $key): string
    {
        return match ($key) {
            'security_headers' => $this->turnOnSecurityHeaders(),
            'optimize_tables' => $this->optimizeTables(),
            'clear_caches' => $this->clearCaches(),
        };
    }

    private function turnOnSecurityHeaders(): string
    {
        $s = $this->settings->get();
        $s['security']['security_headers_enabled'] = true;
        $this->settings->save($s);

        return 'Security headers turned on.';
    }

    private function optimizeTables(): string
    {
        $database = $this->siteHealth->databaseHealth();
        $tables = collect($database['optimize_candidates'] ?? [])->pluck('table');

        foreach ($tables as $table) {
            $this->siteHealth->optimizeTable($table);
        }

        return $tables->isEmpty() ? 'No table needed optimizing.' : 'Optimized: '.$tables->implode(', ').'.';
    }

    /** Same order as Deploy: clear, then rebuild only what was cached before. */
    private function clearCaches(): string
    {
        $configCached = app()->configurationIsCached();
        $routesCached = app()->routesAreCached();
        $done = [];

        foreach (['cache:clear', 'view:clear'] as $command) {
            try {
                Artisan::call($command);
                $done[] = $command;
            } catch (\Throwable $e) {
                // e.g. view:clear when storage/framework/views doesn't exist yet: nothing to clear.
                $done[] = "$command (skipped: {$e->getMessage()})";
            }
        }

        if ($configCached) {
            Artisan::call('config:clear');
            Artisan::call('config:cache');
            $done[] = 'config:cache';
        }

        if ($routesCached) {
            Artisan::call('route:clear');
            // If caching fails, routes simply stay uncached, which still works.
            $done[] = Artisan::call('route:cache') === 0 ? 'route:cache' : 'route:clear (route:cache failed)';
        }

        return 'Ran '.implode(', ', $done).'.';
    }

    private function record(string $key, string $status, string $output, array $check, array $snapshot, ?int $userId, float $started): SiteHealthAction
    {
        try {
            ScheduleLog::create([
                'command' => "site-health:fix $key",
                'output' => $output."\n".collect($check['checks'])->map(fn ($c) => ($c['ok'] ? '✓ ' : '✗ ').$c['name'].': '.$c['detail'])->implode("\n"),
                'exit_code' => $status === 'succeeded' ? 0 : 1,
                'duration' => (int) ((microtime(true) - $started) * 1000),
                'ran_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }

        return SiteHealthAction::create([
            'action' => $key,
            'tier' => 'safe',
            'status' => $status,
            'detail' => ['message' => $output, 'checks' => $check['checks'], 'database_backup' => $snapshot['database']],
            'snapshot' => $snapshot['name'],
            'user_id' => $userId,
        ]);
    }
}
