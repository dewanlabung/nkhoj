<?php

namespace App\Http\Controllers;

use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Models\Core\Widget;
use App\Services\SiteSettingsService;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    private static array $defaultSections = [
        ['key' => 'hero_strip',          'label' => 'Hero Strip',     'enabled' => true],
        ['key' => 'stories',             'label' => 'Stories',        'enabled' => true],
        ['key' => 'home_top_widgets',    'label' => 'Top Widgets',    'enabled' => true],
        ['key' => 'category_tabs',       'label' => 'Category Tabs',  'enabled' => true],
        ['key' => 'editors_pick',        'label' => "Editor's Pick",  'enabled' => true],
        ['key' => 'posts_feed',          'label' => 'Posts Feed',     'enabled' => true],
        ['key' => 'home_bottom_widgets', 'label' => 'Bottom Widgets', 'enabled' => true],
    ];

    public static function getDefaultSections(): array
    {
        return self::$defaultSections;
    }

    public function index()
    {
        // 3-card hero strip (featured or top 3 by views)
        $heroStrip = Cache::remember('home_hero_strip', 600, fn() =>
            Post::withoutBody()->with(['author', 'category'])->published()
                ->orderByDesc('is_featured')->orderByDesc('view_count')
                ->limit(3)->get()
        );

        // Editor's pick (next 3 after hero)
        $heroIds     = $heroStrip->pluck('id');
        $editorsPick = Cache::remember('home_editors_pick', 600, fn() =>
            Post::withoutBody()->with(['author', 'category'])->published()
                ->whereNotIn('id', $heroIds)
                ->orderByDesc('view_count')
                ->limit(3)->get()
        );

        $posts = Post::withoutBody()->with(['author', 'category', 'tags'])->published()
                    ->latest('published_at')->paginate(12);

        // Fallback sidebar data (used when no matching widget exists)
        $trending   = Cache::remember('home_trending', 600, fn() =>
            Post::withoutBody()->published()->orderByDesc('view_count')->limit(5)->get()
        );
        $categories = Cache::remember('home_categories', 900, fn() =>
            Category::withCount(['posts' => fn($q) => $q->published()])->orderBy('sort_order')->get()
        );

        // Load widgets for each sidebar position
        $sidebarWidgets  = Cache::remember('widgets_sidebar', 600, fn() => Widget::forPosition('sidebar'));
        $homeTopWidgets  = Cache::remember('widgets_home_top', 600, fn() => Widget::forPosition('home_top'));
        $homeBottomWidgets = Cache::remember('widgets_home_bottom', 600, fn() => Widget::forPosition('home_bottom'));

        // Pre-fetch data needed by widget types that are active
        $allWidgets = $sidebarWidgets->merge($homeTopWidgets)->merge($homeBottomWidgets);
        $widgetData = Widget::dataFor($allWidgets->pluck('type')->unique());

        if (request()->ajax() || request('ajax')) {
            return view('partials.posts-feed', compact('posts'));
        }

        // Load homepage section order and active theme from settings
        $settings = app(SiteSettingsService::class)->get();
        $homepageSections = !empty($settings['homepage_sections'])
            ? $settings['homepage_sections']
            : self::$defaultSections;
        $activeTheme = $settings['active_theme'] ?? 'magazine';

        return view('home', compact(
            'heroStrip', 'editorsPick', 'posts',
            'trending', 'categories',
            'sidebarWidgets', 'homeTopWidgets', 'homeBottomWidgets',
            'widgetData', 'homepageSections', 'activeTheme'
        ));
    }

    public function leaderboard()
    {
        $topByFollowers = Cache::remember('leaderboard_followers', 600, fn() =>
            User::withCount('followers')
                ->where('role', '!=', 'reader')
                ->orderByDesc('followers_count')
                ->limit(10)->get()
        );

        $topByViews = Cache::remember('leaderboard_views', 600, fn() =>
            User::withSum(['posts as total_views' => fn($q) => $q->published()], 'view_count')
                ->where('role', '!=', 'reader')
                ->orderByDesc('total_views')
                ->limit(10)->get()
        );

        $topByPosts = Cache::remember('leaderboard_posts', 600, fn() =>
            User::withCount(['posts as published_posts_count' => fn($q) => $q->published()])
                ->where('role', '!=', 'reader')
                ->orderByDesc('published_posts_count')
                ->limit(10)->get()
        );

        return view('leaderboard', compact('topByFollowers', 'topByViews', 'topByPosts'));
    }

    public function followingFeed()
    {
        $followingIds = auth()->user()->following()->pluck('users.id');

        $posts = Post::with(['author', 'category', 'tags'])
            ->published()
            ->whereIn('author_id', $followingIds)
            ->latest('published_at')
            ->paginate(12);

        if (request()->ajax() || request('ajax')) {
            return view('partials.posts-feed', compact('posts'));
        }

        return view('following-feed', compact('posts'));
    }
}
