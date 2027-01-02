<?php

namespace App\Services\SiteHealth;

/**
 * Turns a scan into a fix plan: every vulnerability and outdated package
 * gets one of three labels, the way Dependabot/Renovate split updates into
 * "patch/minor, automerge-able" and "major, needs review", plus WordPress
 * Site Health's "recommended improvements" with a how-to for things no
 * button can do.
 *
 *   safe   — a patch/minor update inside the current major, or a live
 *            setting/cache/table repair. One click ("Fix all safe").
 *   review — a new major version. Runs on a branch in GitHub Actions with the
 *            tests, opens a pull request, and ships only when the owner
 *            merges it and deploys.
 *   manual — needs a code, server or .env change; gets a guide and links.
 *
 * No package row ever runs composer or npm on the live server.
 */
class FixPlanner
{
    public const LIVE_FIXES = [
        'security_headers' => 'Turn on security headers',
        'optimize_tables' => 'Optimize fragmented database tables',
        'clear_caches' => 'Clear and rebuild caches',
    ];

    public function plan(?array $findings): array
    {
        $findings ??= [];
        $outdated = collect($findings['dependencies']['outdated'] ?? [])
            ->map(fn ($row) => $row + ['fix' => $this->classifyOutdated($row)])
            ->all();

        $byPackage = collect($outdated)->keyBy(fn ($row) => $row['ecosystem'].':'.$row['package']);

        $advisories = collect($findings['dependencies']['advisories'] ?? [])
            ->map(fn ($row) => $row + ['fix' => $this->classifyAdvisory($row, $byPackage->get(($row['ecosystem'] ?? 'composer').':'.$row['package']))])
            ->all();

        $live = $this->liveFixes($findings);
        $manual = $this->manualItems($findings);

        $safePackages = collect($outdated)->where('fix.tier', 'safe')
            ->groupBy('ecosystem')->map(fn ($rows) => $rows->pluck('package')->unique()->values()->all())->all();

        $rowTiers = collect($outdated)->pluck('fix.tier')->merge(collect($advisories)->pluck('fix.tier'));

        return [
            'advisories' => $advisories,
            'outdated' => $outdated,
            'live' => $live,
            'manual' => $manual,
            'safe_packages' => $safePackages,
            'counts' => [
                'safe' => $rowTiers->filter(fn ($t) => $t === 'safe')->count() + count($live),
                'review' => $rowTiers->filter(fn ($t) => $t === 'review')->count(),
                'manual' => $rowTiers->filter(fn ($t) => $t === 'manual')->count() + count($manual),
            ],
        ];
    }

    public function classifyOutdated(array $row): array
    {
        $ecosystem = $row['ecosystem'] ?? 'composer';
        $package = $row['package'];
        $currentMajor = $this->major($row['current'] ?? '');
        $latestMajor = $this->major($row['latest'] ?? '');

        // 0.x packages break on minor versions, so only a same-minor bump is safe there.
        $sameMajor = $currentMajor !== null && $currentMajor === $latestMajor
            && ($currentMajor > 0 || $this->minor($row['current']) === $this->minor($row['latest']));

        if ($sameMajor) {
            return [
                'tier' => 'safe',
                'why' => 'Same major version: bug and security fixes only, no breaking changes expected.',
                'ecosystem' => $ecosystem,
                'packages' => [$package],
                'links' => $this->links($ecosystem, $package, $latestMajor),
            ];
        }

        if ($latestMajor === null) {
            return $this->manual($ecosystem, $package, 'The latest version could not be read, so check it by hand.');
        }

        return [
            'tier' => 'review',
            'why' => "New major version ($currentMajor → $latestMajor) can change how the code works. It runs on a branch with the tests and opens a pull request for you to approve.",
            'ecosystem' => $ecosystem,
            'packages' => [$this->constraint($ecosystem, $package, $latestMajor)],
            'links' => $this->links($ecosystem, $package, $latestMajor),
        ];
    }

    public function classifyAdvisory(array $row, ?array $outdatedRow): array
    {
        $ecosystem = $row['ecosystem'] ?? 'composer';

        if ($outdatedRow) {
            $fix = $outdatedRow['fix'] ?? $this->classifyOutdated($outdatedRow);
            $fix['why'] = $fix['tier'] === 'safe'
                ? 'A newer release in the same major version is out. The upgrade run checks whether it closes this advisory.'
                : 'Fixed releases are only in a newer major version ('.($outdatedRow['latest'] ?? '?').'). '.$fix['why'];

            return $fix + ['advisory_link' => $row['link'] ?? null];
        }

        return $this->manual($ecosystem, $row['package'], 'No newer version of this package is out yet, or it is held back by another package. Read the advisory to see whether it applies to how NKHOJ uses it.')
            + ['advisory_link' => $row['link'] ?? null];
    }

    private function liveFixes(array $findings): array
    {
        $fixes = [];

        if (($findings['defensive'] ?? null) && ! ($findings['defensive']['security_headers_on'] ?? false)) {
            $fixes[] = ['key' => 'security_headers', 'title' => self::LIVE_FIXES['security_headers'],
                'why' => 'Adds X-Frame-Options, X-Content-Type-Options, Referrer-Policy and Permissions-Policy to every page.'];
        }

        if (count($findings['database']['optimize_candidates'] ?? [])) {
            $fixes[] = ['key' => 'optimize_tables', 'title' => self::LIVE_FIXES['optimize_tables'],
                'why' => 'Reclaims free space in '.count($findings['database']['optimize_candidates']).' table(s).'];
        }

        return $fixes;
    }

    private function manualItems(array $findings): array
    {
        $items = [];
        $server = $findings['server'] ?? [];

        if ($server['debug_mode_on'] ?? false) {
            $items[] = ['title' => 'Debug mode is on', 'steps' => 'Set APP_DEBUG=false in the server\'s .env file, then run Deploy (or php artisan config:cache). Debug pages show code and settings to visitors.'];
        }
        if (($server['php_satisfies'] ?? null) === false) {
            $items[] = ['title' => 'PHP version does not match composer.json', 'steps' => "The server runs PHP {$server['php_version']} but composer.json needs {$server['required_php']}. Change the PHP version in cPanel's MultiPHP Manager."];
        }
        if (count($server['missing_extensions'] ?? [])) {
            $items[] = ['title' => 'Missing PHP extensions', 'steps' => 'Turn on '.implode(', ', $server['missing_extensions']).' in cPanel → Select PHP Version → Extensions.'];
        }
        if (($server['storage_writable'] ?? true) === false) {
            $items[] = ['title' => 'storage/ is not writable', 'steps' => 'Set the storage folder to 755 (folders) and 644 (files) in cPanel\'s File Manager, owned by the site\'s user.'];
        }
        foreach ($findings['malware'] ?? [] as $m) {
            $items[] = ['title' => 'Check flagged file: '.$m['path'], 'steps' => $m['note'].' Download it, look at it, and delete it only if you did not put it there.'];
        }
        if (count($findings['database']['tables_without_index'] ?? [])) {
            $items[] = ['title' => 'Tables with no index', 'steps' => 'Add a primary key or index in a migration for: '.implode(', ', $findings['database']['tables_without_index']).'.'];
        }

        return $items;
    }

    private function manual(string $ecosystem, string $package, string $why): array
    {
        return ['tier' => 'manual', 'why' => $why, 'ecosystem' => $ecosystem, 'packages' => [], 'links' => $this->links($ecosystem, $package, null)];
    }

    /** `laravel/framework:^13.0` for composer, `vite@^7.0.0` for npm. */
    private function constraint(string $ecosystem, string $package, int $major): string
    {
        return $ecosystem === 'npm' ? "$package@^$major.0.0" : "$package:^$major.0";
    }

    private function links(string $ecosystem, string $package, ?int $major): array
    {
        $links = [];

        if ($package === 'laravel/framework' && $major) {
            $links[] = ['label' => "Laravel $major upgrade guide", 'url' => "https://laravel.com/docs/$major.x/upgrade"];
        }

        $links[] = $ecosystem === 'npm'
            ? ['label' => 'npm page', 'url' => 'https://www.npmjs.com/package/'.$package]
            : ['label' => 'Packagist page and changelog links', 'url' => 'https://packagist.org/packages/'.$package];

        return $links;
    }

    private function major(string $version): ?int
    {
        return preg_match('/^v?(\d+)/', $version, $m) ? (int) $m[1] : null;
    }

    private function minor(string $version): ?int
    {
        return preg_match('/^v?\d+\.(\d+)/', $version, $m) ? (int) $m[1] : null;
    }
}
