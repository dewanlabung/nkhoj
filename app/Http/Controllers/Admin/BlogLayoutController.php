<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BlogController;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

class BlogLayoutController extends Controller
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
        $sections = $s['blog_sections'] ?? BlogController::getDefaultSections();

        // Ensure any newly added default sections not yet in saved config are appended
        $savedKeys = array_column($sections, 'key');
        foreach (BlogController::getDefaultSections() as $default) {
            if (!in_array($default['key'], $savedKeys)) {
                $sections[] = $default;
            }
        }

        return view('admin.blog-layout', compact('sections'));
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
            $sections[] = [
                'key'     => $key,
                'label'   => $item['label'] ?? $key,
                'enabled' => isset($item['enabled']) && $item['enabled'] === '1',
            ];
        }

        if (empty($sections)) {
            return back()->with('error', 'No sections received — layout not saved.');
        }

        $s = $this->settings->get();
        $s['blog_sections'] = $sections;
        $this->settings->save($s);

        // Bust blog hub caches so changes are reflected immediately
        foreach (['blog_topics_bar', 'blog_top_authors', 'blog_popular_pages', 'blog_trending_tags', 'blog_your_topics'] as $key) {
            Cache::forget($key);
        }

        return back()->with('success', 'Blog layout saved.');
    }
}
