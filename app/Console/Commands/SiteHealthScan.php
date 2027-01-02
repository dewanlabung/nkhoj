<?php

namespace App\Console\Commands;

use App\Services\SiteHealth\SiteHealthService;
use Illuminate\Console\Command;

class SiteHealthScan extends Command
{
    protected $signature = 'site-health:scan {--offline : Skip composer/npm network calls and reuse the last cached online result} {--source=manual}';

    protected $description = 'Scans dependencies, the defensive/attack surface, uploads and the database, optionally with an AI summary';

    public function handle(SiteHealthService $siteHealth): int
    {
        // Never let a test (or a CI run of the test suite) shell out to composer/npm
        // for real — it's slow, flaky, and makes live calls to packagist.org/npm.
        $mode = ($this->option('offline') || app()->environment('testing')) ? 'offline' : 'online';
        $report = $siteHealth->scan($mode, (string) $this->option('source'));

        $this->info("Site Health scan ({$mode}): ".strtoupper($report->riskLevel()));
        $this->line("Critical: {$report->critical_count}  High: {$report->high_count}  Medium: {$report->medium_count}  Low: {$report->low_count}  Outdated: {$report->outdated_count}");

        foreach ($report->findings['dependencies']['advisories'] ?? [] as $a) {
            $this->line("  [{$a['severity']}] {$a['package']}: {$a['title']}");
        }

        foreach ($report->findings['malware'] ?? [] as $m) {
            $this->error("  MALWARE CHECK [{$m['severity']}] {$m['path']}: {$m['note']}");
        }

        if ($report->ai_summary) {
            $this->newLine();
            $this->line($report->ai_summary);
        }

        return self::SUCCESS;
    }
}
