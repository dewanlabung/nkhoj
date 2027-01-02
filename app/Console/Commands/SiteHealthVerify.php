<?php

namespace App\Console\Commands;

use App\Services\SiteHealth\HealthCheck;
use Illuminate\Console\Command;

/**
 * Exit 0 when the site works, 1 when it doesn't. The deploy runs this in a
 * fresh PHP process once the new code is in place and rolls back on 1.
 */
class SiteHealthVerify extends Command
{
    protected $signature = 'site-health:verify {--http : Also send in-process requests to /health and the homepage} {--json}';

    protected $description = 'Checks that the site still works (database, cache, storage, settings, and optionally pages); used by the deploy rollback';

    public function handle(HealthCheck $healthCheck): int
    {
        $result = $healthCheck->run();

        if ($this->option('http')) {
            $http = $healthCheck->runHttp();
            $result = ['ok' => $result['ok'] && $http['ok'], 'checks' => [...$result['checks'], ...$http['checks']]];
        }

        if ($this->option('json')) {
            $this->line(json_encode($result));
        } else {
            foreach ($result['checks'] as $check) {
                $this->line(($check['ok'] ? '✓ ' : '✗ ').$check['name'].': '.$check['detail']);
            }
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
