<?php

namespace App\Services\Deploy;

use App\Domains\SiteHealth\Models\SiteHealthAction;
use App\Models\LoggingAnalytics\ScheduleLog;
use App\Services\SiteHealth\SafetyNet;
use Symfony\Component\Process\Process;

/**
 * The deploy's safety net. Before the new code goes in it saves a snapshot
 * (commit, composer.lock, settings, database backup). After every deploy step
 * it runs `php artisan site-health:verify --http` in a fresh PHP process with
 * the new code; if that fails, the code goes back to the snapshot's commit,
 * its packages are reinstalled and the caches rebuilt.
 *
 * Database migrations are not reversed and the database is not restored by
 * itself: the backup is kept in the snapshot for a by-hand restore, because
 * an automatic restore would lose whatever visitors wrote in between.
 */
class DeployGuard
{
    public function __construct(private SafetyNet $safetyNet) {}

    /** Never throws: a failed snapshot must not stop a deploy. */
    public function before(): ?array
    {
        try {
            return $this->safetyNet->snapshot('deploy');
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * @return array{ok: bool, rolled_back: bool, message: string, log: list<array{cmd: string, output: string, ok: bool}>}
     */
    public function after(?array $snapshot, bool $noDev = false): array
    {
        $log = [];
        $verify = $this->run(PHP_BINARY.' artisan site-health:verify --http');
        $log[] = ['cmd' => 'php artisan site-health:verify --http', 'output' => $verify['output'], 'ok' => $verify['ok']];

        if ($verify['ok']) {
            $this->record('succeeded', 'Deploy passed its health check.', $verify['output'], $snapshot);

            return ['ok' => true, 'rolled_back' => false, 'message' => 'Health check passed.', 'log' => $log];
        }

        $previous = $snapshot['head'] ?? null;
        if (! $previous) {
            $message = 'The health check failed after the deploy and no earlier commit was recorded, so nothing was rolled back. Check Error logs.';
            $this->record('failed', $message, $verify['output'], $snapshot);

            return ['ok' => false, 'rolled_back' => false, 'message' => $message, 'log' => $log];
        }

        $composer = trim((string) shell_exec('which composer 2>/dev/null')) ?: 'composer';
        $steps = [
            'git reset --hard '.escapeshellarg($previous),
            'HOME=/tmp '.$composer.' install --optimize-autoloader --no-interaction'.($noDev ? ' --no-dev' : ''),
            PHP_BINARY.' artisan config:clear',
            PHP_BINARY.' artisan config:cache',
            PHP_BINARY.' artisan view:clear',
            PHP_BINARY.' artisan route:cache',
        ];

        $allOk = true;
        foreach ($steps as $cmd) {
            $result = str_starts_with($cmd, 'git reset')
                ? RuntimeFiles::preserve(base_path(), fn () => $this->run($cmd))
                : $this->run($cmd);
            $log[] = ['cmd' => $cmd, 'output' => $result['output'], 'ok' => $result['ok']];
            $allOk = $allOk && $result['ok'];
        }

        $short = substr($previous, 0, 7);
        $message = $allOk
            ? "The health check failed after the deploy, so the code was rolled back to $short. Database migrations were not reversed; the backup is in snapshot ".($snapshot['name'] ?? '?').'.'
            : "The health check failed and the rollback to $short did not finish cleanly. Check System logs and Error logs now.";
        $this->record('rolled_back', $message, $verify['output'], $snapshot);

        return ['ok' => false, 'rolled_back' => true, 'message' => $message, 'log' => $log];
    }

    /** @return array{ok: bool, output: string} */
    private function run(string $command): array
    {
        $process = Process::fromShellCommandline($command, base_path());
        $process->setTimeout(600);
        $process->run();

        return ['ok' => $process->isSuccessful(), 'output' => trim($process->getOutput()."\n".$process->getErrorOutput())];
    }

    private function record(string $status, string $message, string $checks, ?array $snapshot): void
    {
        // The new tables may not exist if a migration failed; logging must never break the deploy response.
        try {
            ScheduleLog::create([
                'command' => 'site-health:deploy-check',
                'output' => $message."\n".$checks,
                'exit_code' => $status === 'succeeded' ? 0 : 1,
                'duration' => 0,
                'ran_at' => now(),
            ]);
            SiteHealthAction::create([
                'action' => 'deploy',
                'tier' => 'review',
                'target' => $this->safetyNet->gitHead(),
                'status' => $status,
                'detail' => ['message' => $message, 'database_backup' => $snapshot['database'] ?? 'none'],
                'snapshot' => $snapshot['name'] ?? null,
            ]);
        } catch (\Throwable $e) {
            logger()->error('Deploy health check: '.$message, ['checks' => $checks]);
        }
    }
}
