<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\SiteHealth\Models\SiteHealthReport;
use App\Services\SiteHealth\SiteHealthService;
use Illuminate\Http\Request;

class SiteHealthController extends BaseAdminController
{
    public function __construct(private SiteHealthService $siteHealth) {}

    public function index()
    {
        $this->requireAdmin();

        $latest = SiteHealthReport::latest()->first();
        $history = SiteHealthReport::latest()->take(14)->get(['id', 'mode', 'critical_count', 'high_count', 'medium_count', 'low_count', 'outdated_count', 'created_at']);

        return view('admin.site-health.index', compact('latest', 'history'));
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
}
