<?php

namespace App\Http\Controllers\Admin;

use App\Domains\QnA\Http\Controllers\QuestionController;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class QuestionsLayoutController extends Controller
{
    public const PER_PAGE_OPTIONS = [10, 15, 20, 30, 50];

    public function __construct(private SiteSettingsService $settings) {}

    private function requireAdmin(): void
    {
        if (!auth()->check() || !auth()->user()->isAdmin()) {
            abort(403, 'Admin access only.');
        }
    }

    public function index()
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $tabs = $s['question_tabs'] ?? QuestionController::getDefaultTabs();

        // Ensure any newly added default tabs not yet in saved config are appended
        $savedKeys = array_column($tabs, 'key');
        foreach (QuestionController::getDefaultTabs() as $default) {
            if (!in_array($default['key'], $savedKeys)) {
                $tabs[] = $default;
            }
        }

        $defaultTab = $s['question_default_tab'] ?? 'new';
        $perPage    = (int) ($s['question_per_page'] ?? 15);

        return view('admin.questions-layout', compact('tabs', 'defaultTab', 'perPage'));
    }

    public function update(Request $request)
    {
        $this->requireAdmin();
        $incoming = $request->input('tabs', []);

        $tabs = [];
        foreach ($incoming as $item) {
            $key = $item['key'] ?? null;
            if (!$key) continue;
            $tabs[] = [
                'key'     => $key,
                'label'   => $item['label'] ?? $key,
                'enabled' => isset($item['enabled']) && $item['enabled'] === '1',
            ];
        }

        if (empty($tabs)) {
            return back()->with('error', 'No tabs received — layout not saved.');
        }

        $request->validate([
            'default_tab' => 'required|string',
            'per_page'    => 'required|integer|in:' . implode(',', self::PER_PAGE_OPTIONS),
        ]);

        $s = $this->settings->get();
        $s['question_tabs']        = $tabs;
        $s['question_default_tab'] = $request->input('default_tab');
        $s['question_per_page']    = (int) $request->input('per_page');
        $this->settings->save($s);

        return back()->with('success', 'Questions layout saved.');
    }
}
