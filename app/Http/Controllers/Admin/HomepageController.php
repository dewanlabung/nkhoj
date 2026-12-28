<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\HomeController;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

class HomepageController extends Controller
{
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
        $sections = $s['homepage_sections'] ?? HomeController::getDefaultSections();

        // Ensure any newly added default sections not yet in saved config are appended
        $savedKeys = array_column($sections, 'key');
        foreach (HomeController::getDefaultSections() as $default) {
            if (!in_array($default['key'], $savedKeys)) {
                $sections[] = $default;
            }
        }

        return view('admin.homepage', compact('sections'));
    }

    public function update(Request $request)
    {
        $this->requireAdmin();
        $incoming = $request->input('sections', []);

        // Rebuild ordered array from submitted data
        $sections = [];
        foreach ($incoming as $item) {
            $key = $item['key'] ?? null;
            if (!$key) continue;
            $section = [
                'key'     => $key,
                'label'   => $item['label'] ?? $key,
                'enabled' => isset($item['enabled']) && $item['enabled'] === '1',
            ];

            if (isset(HomeController::COUNTABLE_SECTIONS[$key]) && isset($item['count'])) {
                $section['count'] = HomeController::sectionCount([['key' => $key, 'count' => $item['count']]], $key);
            }
            if ($key === 'category_tabs') {
                $section['sort_mode'] = ($item['sort_mode'] ?? 'manual') === 'trending' ? 'trending' : 'manual';
            }
            if (isset(HomeController::LAYOUT_SECTIONS[$key]) && isset($item['layout'])) {
                $section['layout'] = HomeController::sectionLayout([['key' => $key, 'layout' => $item['layout']]], $key);
            }

            $sections[] = $section;
        }

        if (empty($sections)) {
            return back()->with('error', 'No sections received — layout not saved.');
        }

        $s = $this->settings->get();
        $s['homepage_sections'] = $sections;
        $this->settings->save($s);

        // Bust homepage caches so changes are reflected immediately. Hero/Editor's
        // Pick and the per-type widget list caches are keyed by their configured
        // count, so a count change already reads under a fresh key on the next
        // request — nothing to forget there.
        foreach (['home_trending', 'home_categories',
                  'widgets_sidebar', 'widgets_home_top', 'widgets_home_bottom'] as $key) {
            Cache::forget($key);
        }

        return back()->with('success', 'Homepage layout saved.');
    }
}
