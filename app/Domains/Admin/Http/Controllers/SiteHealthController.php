<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\SiteHealth\Models\SiteHealthAction;
use App\Domains\SiteHealth\Models\SiteHealthReport;
use App\Services\SiteHealth\FixPlanner;
use App\Services\SiteHealth\GitHubUpgrades;
use App\Services\SiteHealth\SafetyNet;
use App\Services\SiteHealth\SiteHealthFixer;
use App\Services\SiteHealth\SiteHealthService;
use Illuminate\Http\Request;

class SiteHealthController extends BaseAdminController
{
    public function __construct(private SiteHealthService $siteHealth) {}

    public function index(FixPlanner $planner, GitHubUpgrades $github, SafetyNet $safetyNet)
    {
        $this->requireAdmin();

        $latest = SiteHealthReport::latest()->first();
        $history = SiteHealthReport::latest()->take(14)->get(['id', 'mode', 'critical_count', 'high_count', 'medium_count', 'low_count', 'outdated_count', 'created_at']);
        $plan = $planner->plan($latest?->findings);
        $githubSettings = $github->settings();
        $githubReady = $github->configured();
        $upgrades = $github->recent();
        $actions = SiteHealthAction::latest()->take(15)->get();
        $snapshots = collect($safetyNet->all())->take(SafetyNet::KEEP);

        return view('admin.site-health.index', compact('latest', 'history', 'plan', 'githubSettings', 'githubReady', 'upgrades', 'actions', 'snapshots'));
    }

    public function run(Request $request)
    {
        $this->requireAdmin();

        $data = $request->validate(['mode' => 'required|in:online,offline']);
        $report = $this->siteHealth->scan($data['mode'], 'manual');

        return back()->with('success', "Scan complete ({$data['mode']}): ".strtoupper($report->riskLevel()).'.');
    }

    public function optimizeTable(Request $request)
    {
        $this->requireAdmin();

        $data = $request->validate(['table' => 'required|string|max:64']);

        try {
            $this->siteHealth->optimizeTable($data['table']);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Optimized table '{$data['table']}'.");
    }

    /** One live safe fix (security headers, caches, tables), inside the safety net. */
    public function fix(Request $request, SiteHealthFixer $fixer)
    {
        $this->requireAdmin();

        $data = $request->validate(['fix' => 'required|string|in:'.implode(',', array_keys(FixPlanner::LIVE_FIXES))]);
        $action = $fixer->apply($data['fix'], auth()->id());

        return $action->status === 'succeeded'
            ? back()->with('success', FixPlanner::LIVE_FIXES[$data['fix']].': done. A snapshot was saved first.')
            : back()->with('error', FixPlanner::LIVE_FIXES[$data['fix']].': the health check failed afterwards, so it was undone. See Fix history.');
    }

    public function fixAllSafe(SiteHealthFixer $fixer)
    {
        $this->requireAdmin();

        $result = $fixer->applyAllSafe(auth()->id());
        $failed = collect($result['actions'])->whereIn('status', ['failed', 'rolled_back'])->isNotEmpty();

        return back()->with($failed ? 'error' : 'success', $result['summary']);
    }

    /** Safe or Review package updates: a tested pull request from GitHub Actions, never composer on this server. */
    public function upgrade(Request $request, GitHubUpgrades $github)
    {
        $this->requireAdmin();

        $data = $request->validate([
            'tier' => 'required|in:safe,review',
            'ecosystem' => 'required|in:composer,npm',
            'packages' => 'required|array|min:1|max:20',
            'packages.*' => 'required|string|max:120',
        ]);

        $action = $github->dispatch($data['tier'], $data['ecosystem'], $data['packages'], auth()->id());

        return $action->status === 'dispatched'
            ? back()->with('success', 'Upgrade run started for '.implode(', ', $data['packages']).'. GitHub tests it and opens a pull request if the tests pass. Nothing changes on the site until you merge it and deploy.')
            : back()->with('error', $action->detail['message'] ?? 'The upgrade run could not start.');
    }

    public function saveGithub(Request $request, GitHubUpgrades $github)
    {
        $this->requireAdmin();

        $data = $request->validate([
            'github_repo' => ['required', 'string', 'max:140', 'regex:/^[A-Za-z0-9-]+\/[A-Za-z0-9._-]+$/'],
            'github_branch' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            'github_token' => 'nullable|string|max:255',
            'remove_token' => 'nullable|boolean',
            'auto_patch' => 'nullable|boolean',
        ], ['github_repo.regex' => 'Use owner/name, for example dewanlabung/nkhoj.']);

        $token = $request->boolean('remove_token') ? '' : (filled($data['github_token'] ?? null) ? trim($data['github_token']) : null);
        $github->saveSettings($data['github_repo'], $data['github_branch'], $token, $request->boolean('auto_patch'));

        return back()->with('success', 'Upgrade settings saved.');
    }
}
