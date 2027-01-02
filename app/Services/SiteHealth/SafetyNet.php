<?php

namespace App\Services\SiteHealth;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The safety net under every Site Health repair and every deploy: before
 * anything changes, it keeps a snapshot of what would be needed to go back
 * (composer.json/composer.lock, the saved site settings, the running git
 * commit and a gzipped database dump), so a failed change can be undone.
 *
 * Modeled on WordPress's auto-update rollback (core keeps the previous copy
 * and restores it when the update fatals) and Forge/Envoyer's "previous
 * release" folders, adapted to NKHOJ's single-checkout cPanel deploy: code
 * goes back with `git reset` to the recorded commit, settings go back from
 * the copy, and the database dump is kept for a by-hand restore only, because
 * restoring it automatically would throw away posts and sign-ups written
 * since the snapshot.
 */
class SafetyNet
{
    public const DIR = 'site-health/snapshots';

    public const KEEP = 5;

    private const FILES = ['composer.json', 'composer.lock', 'package.json', 'package-lock.json', 'storage/app/site_settings.json'];

    /**
     * @return array{name: string, path: string, head: ?string, files: list<string>, database: string}
     */
    public function snapshot(string $label, bool $withDatabase = true): array
    {
        $name = now()->format('Ymd_His_u').'_'.preg_replace('/[^a-z0-9_-]/i', '', $label).'_'.substr(bin2hex(random_bytes(3)), 0, 6);
        $path = storage_path('app/'.self::DIR.'/'.$name);
        File::ensureDirectoryExists($path, 0750);
        // Backups hold user data: refuse web access even if the host ever serves storage/.
        $guard = storage_path('app/site-health/.htaccess');
        if (! is_file($guard)) {
            File::put($guard, "Require all denied\nDeny from all\n");
        }

        $copied = [];
        foreach (self::FILES as $relative) {
            $source = base_path($relative);
            if (is_file($source)) {
                File::ensureDirectoryExists(dirname("$path/files/$relative"));
                File::copy($source, "$path/files/$relative");
                $copied[] = $relative;
            }
        }

        $meta = [
            'name' => $name,
            'label' => $label,
            'head' => $this->gitHead(),
            'files' => $copied,
            // The test suite empties its database on every run; dumping it would only slow the tests down.
            'database' => $withDatabase && ! app()->runningUnitTests() ? $this->dumpDatabase("$path/database.sql.gz") : 'skipped',
            'created_at' => now()->toIso8601String(),
        ];

        File::put("$path/snapshot.json", json_encode($meta, JSON_PRETTY_PRINT));
        $this->prune();

        return $meta + ['path' => $path];
    }

    /** Puts the saved site settings back from a snapshot (the only runtime file a live fix changes). */
    public function restoreSettings(string $name): bool
    {
        $copy = $this->path($name).'/files/storage/app/site_settings.json';
        if (! is_file($copy)) {
            return false;
        }

        File::copy($copy, storage_path('app/site_settings.json'));

        return true;
    }

    /** @return list<array<string, mixed>> newest first */
    public function all(): array
    {
        $root = storage_path('app/'.self::DIR);
        if (! is_dir($root)) {
            return [];
        }

        return collect(File::directories($root))
            ->map(fn ($dir) => json_decode((string) @file_get_contents("$dir/snapshot.json"), true))
            ->filter()
            ->sortByDesc('name')
            ->values()
            ->all();
    }

    public function path(string $name): string
    {
        // Names are generated above; anything else could walk out of the folder.
        abort_unless(preg_match('/^[A-Za-z0-9_-]+$/', $name) === 1, 404);

        return storage_path('app/'.self::DIR.'/'.$name);
    }

    public function gitHead(): ?string
    {
        if (! is_dir(base_path('.git'))) {
            return null;
        }

        $process = new Process(['git', 'rev-parse', 'HEAD'], base_path());
        $process->setTimeout(10);
        $process->run();
        $sha = trim($process->getOutput());

        return $process->isSuccessful() && preg_match('/^[0-9a-f]{40}$/', $sha) ? $sha : null;
    }

    /** Returns "saved", or "skipped: <reason>" — a missing mysqldump must never block a fix or a deploy. */
    private function dumpDatabase(string $target): string
    {
        if (config('database.default') !== 'mysql') {
            return 'skipped: not a MySQL database';
        }

        $binary = (new ExecutableFinder)->find('mysqldump');
        if (! $binary) {
            return 'skipped: mysqldump is not installed on this server';
        }

        $db = config('database.connections.mysql');
        $raw = $target.'.tmp';
        $command = [$binary, '--single-transaction', '--quick', '--skip-lock-tables', '--no-tablespaces',
            '--host='.$db['host'], '--port='.($db['port'] ?? 3306), '--user='.$db['username'],
            '--result-file='.$raw, $db['database']];

        try {
            // The password goes in the environment, not the command line, so `ps` can't show it.
            $process = new Process($command, base_path(), ['MYSQL_PWD' => (string) $db['password']]);
            $process->setTimeout(300);
            $process->run();

            if (! $process->isSuccessful() || ! is_file($raw)) {
                @unlink($raw);

                return 'skipped: mysqldump failed ('.trim(substr($process->getErrorOutput(), 0, 200)).')';
            }

            $in = fopen($raw, 'rb');
            $out = gzopen($target, 'wb6');
            while (! feof($in)) {
                gzwrite($out, fread($in, 1 << 20));
            }
            fclose($in);
            gzclose($out);
            @unlink($raw);

            return 'saved';
        } catch (\Throwable $e) {
            @unlink($raw);
            report($e);

            return 'skipped: '.$e->getMessage();
        }
    }

    private function prune(): void
    {
        $root = storage_path('app/'.self::DIR);
        collect(File::directories($root))->sort()->reverse()->slice(self::KEEP)
            ->each(fn ($dir) => File::deleteDirectory($dir));
    }
}
