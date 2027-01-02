<?php

namespace App\Services\SiteHealth;

use App\Domains\SiteHealth\Models\SiteHealthReport;
use App\Models\LoggingAnalytics\LoginHistory;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use App\Services\SpamGuard\AiProviderClient;
use App\Services\SpamGuard\SpamGuardService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Nkhoj's Site Health center: a single place that answers "is anything
 * broken, outdated or under attack right now", modeled on WordPress's
 * Site Health screen (dependency/server checks) plus Wordfence's firewall
 * dashboard (attack surface: bans, rate limits, login failures, spam). AI
 * summarisation reuses AI Spam Guard's provider/key settings rather than
 * asking the admin to paste a key twice.
 *
 * Online mode shells out to `composer audit`/`outdated` and `npm audit`/
 * `outdated`, which need packagist.org/registry.npmjs.org; offline mode
 * skips those and reuses the last cached online result, so a check still
 * works on a host with no outbound network and during the nightly cron
 * even if the network call times out.
 */
class SiteHealthService
{
    private const ADVISORY_CACHE = 'security/last-online-scan.json';

    public function __construct(private SpamGuardService $spamGuard) {}

    public function scan(string $mode, string $source = 'manual'): SiteHealthReport
    {
        $startedAt = now();

        $findings = [
            'dependencies' => $this->dependencyFindings($mode === 'online'),
            'defensive' => $this->defensiveStatus(),
            'malware' => $this->malwareScan(),
            'database' => $this->databaseHealth(),
            'server' => $this->serverChecks(),
        ];

        $counts = $this->severityCounts($findings);

        $report = SiteHealthReport::create([
            'mode' => $mode,
            'source' => $source,
            'critical_count' => $counts['critical'],
            'high_count' => $counts['high'],
            'medium_count' => $counts['medium'],
            'low_count' => $counts['low'],
            'outdated_count' => count($findings['dependencies']['outdated'] ?? []),
            'findings' => $findings,
            'started_at' => $startedAt,
            'finished_at' => now(),
        ]);

        if ($this->aiAvailable()) {
            $report->update(['ai_summary' => $this->aiSummary($findings)]);
        }

        return $report;
    }

    // ---------------------------------------------------------------
    // Dependencies: composer + npm, online (live advisories) or offline
    // (last cached online result, so the page still means something with
    // no outbound network).
    // ---------------------------------------------------------------

    public function dependencyFindings(bool $online): array
    {
        if (! $online) {
            $cached = $this->cachedAdvisories();
            if ($cached) {
                $cached['stale'] = true;

                return $cached;
            }

            return [
                'advisories' => [], 'outdated' => [], 'stale' => true,
                'note' => 'No cached online scan yet. Run an online scan once (needs packagist.org/registry.npmjs.org) so offline checks have something to compare against.',
            ];
        }

        $result = [
            'advisories' => [
                ...$this->composerAudit(),
                ...$this->npmAudit(),
            ],
            'outdated' => [
                ...$this->composerOutdated(),
                ...$this->npmOutdated(),
            ],
            'stale' => false,
            'checked_at' => now()->toIso8601String(),
        ];

        File::ensureDirectoryExists(dirname(storage_path('app/'.self::ADVISORY_CACHE)));
        File::put(storage_path('app/'.self::ADVISORY_CACHE), json_encode($result, JSON_PRETTY_PRINT));

        return $result;
    }

    private function cachedAdvisories(): ?array
    {
        $path = storage_path('app/'.self::ADVISORY_CACHE);

        return File::exists($path) ? json_decode(File::get($path), true) : null;
    }

    private function composerAudit(): array
    {
        $json = $this->runJson([$this->composerBin(), 'audit', '--format=json', '--no-interaction'], 90, allowNonZeroExit: true);
        if ($json === null) {
            return [];
        }

        $rows = [];
        foreach ($json['advisories'] ?? [] as $package => $items) {
            foreach (is_array($items) && array_is_list($items) ? $items : array_values($items) as $item) {
                $rows[] = [
                    'ecosystem' => 'composer',
                    'package' => $package,
                    'severity' => strtolower($item['severity'] ?? 'medium'),
                    'title' => $item['title'] ?? ($item['cve'] ?? 'Advisory'),
                    'id' => $item['cve'] ?? $item['advisoryId'] ?? null,
                    'link' => $item['link'] ?? null,
                ];
            }
        }

        return $rows;
    }

    private function composerOutdated(): array
    {
        $json = $this->runJson([$this->composerBin(), 'outdated', '--direct', '--format=json', '--no-interaction'], 60);
        if ($json === null) {
            return [];
        }

        return collect($json['installed'] ?? [])
            ->filter(fn ($p) => ($p['latest-status'] ?? '') !== 'up-to-date')
            ->map(fn ($p) => [
                'ecosystem' => 'composer',
                'package' => $p['name'],
                'current' => $p['version'],
                'latest' => $p['latest'],
                'kind' => $p['latest-status'] ?? 'update-possible', // semver-safe-update | update-possible
            ])
            ->values()
            ->all();
    }

    private function npmAudit(): array
    {
        if (! $this->npmAvailable()) {
            return [];
        }

        $json = $this->runJson([$this->npmBin(), 'audit', '--json'], 60, allowNonZeroExit: true);
        if ($json === null) {
            return [];
        }

        $severityMap = ['critical' => 'critical', 'high' => 'high', 'moderate' => 'medium', 'low' => 'low', 'info' => 'low'];

        $rows = [];
        foreach ($json['vulnerabilities'] ?? [] as $name => $v) {
            $rows[] = [
                'ecosystem' => 'npm',
                'package' => $name,
                'severity' => $severityMap[$v['severity'] ?? 'moderate'] ?? 'medium',
                'title' => collect($v['via'] ?? [])->map(fn ($x) => is_array($x) ? ($x['title'] ?? null) : null)->filter()->implode('; ') ?: 'Advisory',
                'id' => null,
                'link' => null,
                'dev_only' => $this->isNpmDevDependency($name),
            ];
        }

        return $rows;
    }

    private function npmOutdated(): array
    {
        if (! $this->npmAvailable()) {
            return [];
        }

        // `npm outdated` exits 1 when anything is outdated — still valid JSON on stdout.
        $json = $this->runJson([$this->npmBin(), 'outdated', '--json'], 60, allowNonZeroExit: true);
        if ($json === null) {
            return [];
        }

        return collect($json)
            ->map(fn ($p, $name) => [
                'ecosystem' => 'npm',
                'package' => $name,
                'current' => $p['current'] ?? '?',
                'latest' => $p['latest'] ?? '?',
                'kind' => ($p['wanted'] ?? null) === ($p['latest'] ?? null) ? 'semver-safe-update' : 'update-possible',
            ])
            ->values()
            ->all();
    }

    private function isNpmDevDependency(string $name): bool
    {
        $pkg = json_decode(File::get(base_path('package.json')), true);

        return ! isset($pkg['dependencies'][$name]) && isset($pkg['devDependencies'][$name]);
    }

    // ---------------------------------------------------------------
    // Defensive status: Wordfence-style firewall/attack surface summary,
    // entirely from data the app already tracks (no new tables).
    // ---------------------------------------------------------------

    public function defensiveStatus(): array
    {
        $settings = app(SiteSettingsService::class)->get();
        $security = $settings['security'] ?? [];

        return [
            'banned_ips' => count($security['banned_ips'] ?? []),
            'security_headers_on' => (bool) ($security['security_headers_enabled'] ?? false),
            'max_login_attempts' => (int) ($security['max_login_attempts'] ?? 5),
            'lockout_minutes' => (int) ($security['lockout_time'] ?? 5),
            'failed_logins_24h' => LoginHistory::where('success', false)->where('created_at', '>=', now()->subDay())->count(),
            'failed_logins_7d' => LoginHistory::where('success', false)->where('created_at', '>=', now()->subDays(7))->count(),
            'top_attacker_ips_7d' => LoginHistory::where('success', false)->where('created_at', '>=', now()->subDays(7))
                ->selectRaw('ip_address, COUNT(*) as attempts')->groupBy('ip_address')->orderByDesc('attempts')->limit(5)->get()->toArray(),
            'suspected_accounts' => User::where('spam_status', 'suspected')->count(),
            'spammer_accounts' => User::where('spam_status', 'spammer')->count(),
            'read_only_accounts' => User::where('is_read_only', true)->count(),
            'banned_accounts' => User::where('is_banned', true)->count(),
            'spam_guard' => $this->spamGuard->usageStats(),
            'spam_guard_configured' => (bool) ($settings['spam_guard']['active_provider'] ?? null),
        ];
    }

    // ---------------------------------------------------------------
    // Malware / backdoor heuristics: no PHP should ever exist in an
    // upload directory, and a handful of call patterns are near-certain
    // signs of a webshell if found outside vendor/known files.
    // ---------------------------------------------------------------

    public function malwareScan(): array
    {
        $findings = [];

        foreach (['storage/app/public', 'public/storage', 'public/uploads'] as $dir) {
            $path = base_path($dir);
            if (! is_dir($path)) {
                continue;
            }

            foreach (['php', 'phtml', 'phar', 'php5', 'php7'] as $ext) {
                foreach (File::allFiles($path) as $file) {
                    if (strtolower($file->getExtension()) === $ext) {
                        $findings[] = [
                            'severity' => 'critical',
                            'type' => 'executable_in_uploads',
                            'path' => Str::after($file->getPathname(), base_path().'/'),
                            'note' => 'A PHP-executable file exists inside an upload directory. This should never happen and is a strong backdoor signal.',
                        ];
                    }
                }
            }
        }

        $suspiciousPattern = '/\beval\s*\(\s*(base64_decode|gzinflate|str_rot13|gzuncompress)\s*\(/i';
        foreach (['app', 'routes', 'config', 'resources/views'] as $dir) {
            $path = base_path($dir);
            if (! is_dir($path)) {
                continue;
            }

            foreach (File::allFiles($path) as $file) {
                if (! in_array($file->getExtension(), ['php', 'blade.php'])) {
                    continue;
                }

                $contents = File::get($file->getPathname());
                if (preg_match($suspiciousPattern, $contents)) {
                    $findings[] = [
                        'severity' => 'critical',
                        'type' => 'obfuscated_eval',
                        'path' => Str::after($file->getPathname(), base_path().'/'),
                        'note' => 'Contains eval() of decoded/decompressed content — a classic webshell pattern. Review by hand before assuming it is malicious; some legitimate code triggers this too.',
                    ];
                }
            }
        }

        return $findings;
    }

    // ---------------------------------------------------------------
    // Database health: size, optimise candidates, tables with no index
    // beyond the primary key. Read-only; OPTIMIZE itself is a separate,
    // explicit admin action (SiteHealthController::optimizeTable).
    // ---------------------------------------------------------------

    public function databaseHealth(): array
    {
        if (config('database.default') !== 'mysql') {
            return ['supported' => false, 'note' => 'Database health checks are written for MySQL/MariaDB.'];
        }

        $database = config('database.connections.mysql.database');

        $tables = collect(DB::select('
            SELECT table_name AS name, table_rows AS row_count, data_length AS data_bytes,
                   index_length AS index_bytes, data_free AS free_bytes, engine
            FROM information_schema.tables
            WHERE table_schema = ?
        ', [$database]));

        $totalBytes = $tables->sum(fn ($t) => $t->data_bytes + $t->index_bytes);

        $optimizeCandidates = $tables
            ->filter(fn ($t) => $t->free_bytes > 5 * 1024 * 1024 && $t->data_bytes > 0 && $t->free_bytes / max(1, $t->data_bytes) > 0.1)
            ->map(fn ($t) => ['table' => $t->name, 'free_bytes' => (int) $t->free_bytes])
            ->values();

        $largest = $tables->sortByDesc(fn ($t) => $t->data_bytes + $t->index_bytes)->take(10)
            ->map(fn ($t) => ['table' => $t->name, 'rows' => (int) $t->row_count, 'bytes' => (int) ($t->data_bytes + $t->index_bytes)])
            ->values();

        $noIndexTables = collect(DB::select('
            SELECT t.table_name AS name
            FROM information_schema.tables t
            WHERE t.table_schema = ? AND t.table_type = "BASE TABLE"
              AND NOT EXISTS (
                SELECT 1 FROM information_schema.statistics s
                WHERE s.table_schema = t.table_schema AND s.table_name = t.table_name
              )
        ', [$database]))->pluck('name');

        return [
            'supported' => true,
            'total_bytes' => (int) $totalBytes,
            'table_count' => $tables->count(),
            'largest_tables' => $largest,
            'optimize_candidates' => $optimizeCandidates,
            'tables_without_index' => $noIndexTables,
        ];
    }

    /** Validated against a real table in the current database — never raw user input in SQL. */
    public function optimizeTable(string $table): bool
    {
        $exists = DB::select('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
        if (empty($exists)) {
            throw new \InvalidArgumentException("Unknown table '{$table}'.");
        }

        DB::statement('OPTIMIZE TABLE `'.str_replace('`', '', $table).'`');

        return true;
    }

    // ---------------------------------------------------------------
    // Server/runtime checks: the kind of PHP-version/extension mismatch
    // that silently breaks a deploy (see composer.json's platform
    // requirement vs. what actually runs `composer install`).
    // ---------------------------------------------------------------

    public function serverChecks(): array
    {
        $composerJson = json_decode(File::get(base_path('composer.json')), true);
        $requiredPhp = $composerJson['require']['php'] ?? null;

        return [
            'php_version' => PHP_VERSION,
            'required_php' => $requiredPhp,
            'php_satisfies' => $requiredPhp ? $this->phpSatisfies($requiredPhp) : null,
            'missing_extensions' => array_values(array_filter(['gd', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'curl', 'zip'], fn ($ext) => ! extension_loaded($ext))),
            'debug_mode_on' => (bool) config('app.debug'),
            'app_env' => config('app.env'),
            'storage_writable' => is_writable(storage_path()),
        ];
    }

    // ---------------------------------------------------------------
    // AI summary: reuses AI Spam Guard's configured provider/key, since
    // the admin has already set that up once.
    // ---------------------------------------------------------------

    public function aiAvailable(): bool
    {
        $provider = $this->spamGuard->settings()['active_provider'] ?? null;

        return $provider && $this->spamGuard->providerConfig($provider)['has_key'];
    }

    public function aiSummary(array $findings): ?string
    {
        $settings = $this->spamGuard->settings();
        $provider = $settings['active_provider'] ?? null;
        if (! $provider) {
            return null;
        }

        $config = $this->spamGuard->providerConfig($provider);
        if (! $config['has_key']) {
            return null;
        }

        $client = app(AiProviderClient::class);

        $system = <<<'PROMPT'
            You are a senior security engineer reviewing an automated scan of a Laravel site.
            Summarise the findings for a site owner who is not a developer: what is actually
            urgent today, what can wait, and one or two concrete next actions. Be concise
            (under 200 words), plain language, no markdown headers.
            PROMPT;

        try {
            return trim($client->complete($provider, $config['model'], $config['api_key'], $system, json_encode($findings)));
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    // ---------------------------------------------------------------
    // Shell helpers
    // ---------------------------------------------------------------

    private function severityCounts(array $findings): array
    {
        $counts = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];

        foreach ($findings['dependencies']['advisories'] ?? [] as $a) {
            $sev = $a['severity'] ?? 'medium';
            if (isset($counts[$sev])) {
                $counts[$sev]++;
            }
        }

        $counts['critical'] += collect($findings['malware'] ?? [])->where('severity', 'critical')->count();

        return $counts;
    }

    /** A small caret/>= check for composer.json's "php" constraint — avoids pulling in composer/semver at runtime. */
    private function phpSatisfies(string $constraint): ?bool
    {
        if (preg_match('/^\^(\d+)\.(\d+)/', $constraint, $m)) {
            return version_compare(PHP_VERSION, "{$m[1]}.{$m[2]}", '>=') && version_compare(PHP_VERSION, ($m[1] + 1).'.0', '<');
        }

        if (preg_match('/^>=\s*(\d+\.\d+)/', $constraint, $m)) {
            return version_compare(PHP_VERSION, $m[1], '>=');
        }

        return null;
    }

    private function composerBin(): string
    {
        return trim(shell_exec('which composer 2>/dev/null') ?: '') ?: 'composer';
    }

    private function npmBin(): string
    {
        return trim(shell_exec('which npm 2>/dev/null') ?: '') ?: 'npm';
    }

    private function npmAvailable(): bool
    {
        return (bool) trim(shell_exec('which npm 2>/dev/null') ?: '') && File::exists(base_path('package.json'));
    }

    /** Runs a command and decodes its JSON stdout, or null on any failure/timeout. */
    private function runJson(array $command, int $timeout, bool $allowNonZeroExit = false): ?array
    {
        try {
            $process = new Process($command, base_path(), ['COMPOSER_ALLOW_SUPERUSER' => '1', 'HOME' => sys_get_temp_dir()]);
            $process->setTimeout($timeout);
            $process->run();

            if (! $process->isSuccessful() && ! $allowNonZeroExit) {
                return null;
            }

            $decoded = json_decode($process->getOutput(), true);

            return is_array($decoded) ? $decoded : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
