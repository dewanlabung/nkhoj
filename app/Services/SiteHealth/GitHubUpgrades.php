<?php

namespace App\Services\SiteHealth;

use App\Domains\SiteHealth\Models\SiteHealthAction;
use App\Services\SiteSettingsService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Package updates never run on the live server. Site Health asks GitHub
 * Actions to run .github/workflows/site-health-upgrade.yml instead: it
 * updates composer.lock (or package-lock.json) on a fresh branch, runs the
 * test suite and a boot check, and opens a pull request only if they pass.
 * Nothing reaches the site until the owner merges that pull request, which
 * starts the normal deploy (with its own health check and rollback).
 *
 * Borrowed from Dependabot/Renovate (updates arrive as tested PRs); adapted
 * so the admin panel can start one on demand and show the result.
 */
class GitHubUpgrades
{
    public const WORKFLOW = 'site-health-upgrade.yml';

    private const API = 'https://api.github.com';

    /** composer: vendor/name[:constraint]; npm: [@scope/]name[@constraint]. Nothing that a shell could read as syntax. */
    private const COMPOSER_PACKAGE = '/^[a-z0-9]([_.-]?[a-z0-9]+)*\/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*(:[\^~]?\d+(\.\d+){0,2})?$/';

    private const NPM_PACKAGE = '/^(@[a-z0-9][a-z0-9._-]*\/)?[a-z0-9][a-z0-9._-]*(@[\^~]?\d+(\.\d+){0,2})?$/';

    public function __construct(private SiteSettingsService $settings) {}

    public function settings(): array
    {
        $s = $this->settings->get()['site_health'] ?? [];

        return [
            'repo' => $s['github_repo'] ?? $this->repoFromGitRemote(),
            'branch' => $s['github_branch'] ?? 'master',
            'has_token' => $this->token() !== null,
            'auto_patch' => (bool) ($s['auto_patch'] ?? false),
            'auto_patch_last' => $s['auto_patch_last'] ?? null,
        ];
    }

    public function configured(): bool
    {
        $s = $this->settings();

        return $s['has_token'] && $this->validRepo($s['repo']);
    }

    /** $token null keeps the saved one; an empty string removes it. */
    public function saveSettings(string $repo, string $branch, ?string $token, bool $autoPatch): void
    {
        $all = $this->settings->get();
        $s = $all['site_health'] ?? [];
        $s['github_repo'] = $repo;
        $s['github_branch'] = $branch;
        $s['auto_patch'] = $autoPatch;

        if ($token !== null) {
            $s['github_token'] = $token === '' ? null : Crypt::encryptString($token);
        }

        $all['site_health'] = $s;
        $this->settings->save($all);
        Cache::forget('site-health:github-runs');
    }

    public function markAutoPatched(): void
    {
        $all = $this->settings->get();
        $all['site_health']['auto_patch_last'] = now()->toIso8601String();
        $this->settings->save($all);
    }

    public function validPackage(string $ecosystem, string $package): bool
    {
        return (bool) preg_match($ecosystem === 'npm' ? self::NPM_PACKAGE : self::COMPOSER_PACKAGE, $package);
    }

    /**
     * Starts one upgrade run. Returns the logged action whatever happened,
     * with status "dispatched" or "failed" and the reason in detail.message.
     */
    public function dispatch(string $tier, string $ecosystem, array $packages, ?int $userId, string $source = 'manual'): SiteHealthAction
    {
        $packages = array_values(array_unique(array_filter(array_map('trim', $packages))));

        $error = match (true) {
            ! in_array($tier, ['safe', 'review'], true) => 'Only safe and review updates can run automatically.',
            ! in_array($ecosystem, ['composer', 'npm'], true) => 'Unknown package manager.',
            $packages === [] => 'No packages were chosen.',
            count($packages) > 20 => 'Choose 20 packages or fewer per run.',
            collect($packages)->contains(fn ($p) => ! $this->validPackage($ecosystem, $p)) => 'A package name was not valid.',
            ! $this->configured() => 'Connect GitHub first (repository and token, under "Upgrade runs").',
            default => null,
        };

        $log = fn (string $status, array $detail) => SiteHealthAction::create([
            'action' => $source === 'auto' ? 'auto_patch' : 'upgrade',
            'tier' => $tier,
            'target' => implode(' ', $packages) ?: null,
            'status' => $status,
            'detail' => $detail + ['ecosystem' => $ecosystem],
            'user_id' => $userId,
        ]);

        if ($error) {
            return $log('failed', ['message' => $error]);
        }

        $s = $this->settings();

        try {
            $response = $this->client()->post(self::API."/repos/{$s['repo']}/actions/workflows/".self::WORKFLOW.'/dispatches', [
                'ref' => $s['branch'],
                'inputs' => [
                    'tier' => $tier,
                    'ecosystem' => $ecosystem,
                    'packages' => implode(' ', $packages),
                    'source' => $source,
                ],
            ]);
        } catch (\Throwable $e) {
            report($e);

            return $log('failed', ['message' => 'Could not reach GitHub: '.$e->getMessage()]);
        }

        Cache::forget('site-health:github-runs');

        if ($response->status() === 204) {
            return $log('dispatched', ['message' => 'GitHub Actions is updating, testing and opening a pull request.', 'repo' => $s['repo']]);
        }

        $message = $response->json('message') ?? 'HTTP '.$response->status();
        $hint = match ($response->status()) {
            401 => ' The token is wrong or has expired.',
            403 => ' The token needs "Actions: read and write" on this repository.',
            404 => ' The repository name is wrong, the token cannot see it, or '.self::WORKFLOW.' is not on the '.$s['branch'].' branch yet.',
            422 => ' The workflow file on GitHub may be older than this page.',
            default => '',
        };

        return $log('failed', ['message' => "GitHub refused the run: $message.$hint"]);
    }

    /** Recent runs of the upgrade workflow and the pull requests they opened, cached for a minute. */
    public function recent(): array
    {
        if (! $this->configured()) {
            return ['runs' => [], 'pulls' => [], 'error' => null];
        }

        return Cache::remember('site-health:github-runs', 60, function () {
            $s = $this->settings();

            try {
                $runs = $this->client()->get(self::API."/repos/{$s['repo']}/actions/workflows/".self::WORKFLOW.'/runs', ['per_page' => 8]);
                $pulls = $this->client()->get(self::API."/repos/{$s['repo']}/pulls", ['state' => 'all', 'per_page' => 30, 'sort' => 'created', 'direction' => 'desc']);
            } catch (\Throwable $e) {
                return ['runs' => [], 'pulls' => [], 'error' => 'Could not reach GitHub.'];
            }

            return [
                'runs' => collect($runs->json('workflow_runs') ?? [])->map(fn ($r) => [
                    'title' => $r['display_title'] ?? 'Upgrade run',
                    'status' => $r['status'] ?? null,          // queued | in_progress | completed
                    'conclusion' => $r['conclusion'] ?? null,  // success | failure | cancelled | null
                    'url' => $r['html_url'] ?? null,
                    'created_at' => $r['created_at'] ?? null,
                ])->all(),
                'pulls' => collect($pulls->successful() ? $pulls->json() : [])
                    ->filter(fn ($p) => str_starts_with($p['head']['ref'] ?? '', 'site-health/'))
                    ->take(8)
                    ->map(fn ($p) => [
                        'number' => $p['number'],
                        'title' => $p['title'],
                        'url' => $p['html_url'],
                        'state' => ! empty($p['merged_at']) ? 'merged' : $p['state'],
                    ])->values()->all(),
                'error' => $runs->successful() ? null : 'GitHub answered '.$runs->status().' for the workflow runs.',
            ];
        });
    }

    private function client()
    {
        return Http::withToken($this->token())
            ->acceptJson()
            ->withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'])
            ->timeout(15);
    }

    private function token(): ?string
    {
        $encrypted = $this->settings->get()['site_health']['github_token'] ?? null;
        if (! $encrypted) {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null; // APP_KEY changed since it was saved; the admin has to enter it again.
        }
    }

    public function validRepo(?string $repo): bool
    {
        return is_string($repo) && preg_match('/^[A-Za-z0-9-]+\/[A-Za-z0-9._-]+$/', $repo) === 1;
    }

    private function repoFromGitRemote(): ?string
    {
        $config = @file_get_contents(base_path('.git/config'));

        return $config && preg_match('#github\.com[:/]([A-Za-z0-9-]+/[A-Za-z0-9._-]+?)(\.git)?\s#', $config, $m) ? $m[1] : null;
    }
}
