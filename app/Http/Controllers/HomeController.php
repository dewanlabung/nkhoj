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
        ['key' => 'hero_strip',          'label' => 'Hero Strip',     'enabled' => true, 'count' => 3],
        ['key' => 'stories',             'label' => 'Stories',        'enabled' => true],
        ['key' => 'home_top_widgets',    'label' => 'Top Widgets',    'enabled' => true],
        ['key' => 'category_tabs',       'label' => 'Category Tabs',  'enabled' => true, 'count' => 8, 'sort_mode' => 'manual'],
        ['key' => 'editors_pick',        'label' => "Editor's Pick",  'enabled' => true, 'count' => 3, 'layout' => 'grid'],
        ['key' => 'posts_feed',          'label' => 'Posts Feed',     'enabled' => true, 'count' => 12, 'layout' => 'list'],
        ['key' => 'home_bottom_widgets', 'label' => 'Bottom Widgets', 'enabled' => true],
    ];

    /** Section keys an admin can set an item count for, and each one's min/max/default. */
    public const COUNTABLE_SECTIONS = [
        'hero_strip'    => ['min' => 1, 'max' => 12, 'default' => 3],
        'editors_pick'  => ['min' => 1, 'max' => 12, 'default' => 3],
        'posts_feed'    => ['min' => 3, 'max' => 48, 'default' => 12],
        'category_tabs' => ['min' => 3, 'max' => 20, 'default' => 8],
    ];

    /** Section keys an admin can pick a grid/list card style for, and each one's default. */
    public const LAYOUT_SECTIONS = [
        'editors_pick' => ['options' => ['grid', 'list'], 'default' => 'grid'],
        'posts_feed'   => ['options' => ['list', 'grid'], 'default' => 'list'],
    ];

    public static function getDefaultSections(): array
    {
        return self::$defaultSections;
    }

    /** The configured item count for a homepage section, clamped to its allowed range. */
    public static function sectionCount(array $sections, string $key): int
    {
        $bounds = self::COUNTABLE_SECTIONS[$key];
        $value = (int) (collect($sections)->firstWhere('key', $key)['count'] ?? $bounds['default']);

        return max($bounds['min'], min($bounds['max'], $value ?: $bounds['default']));
    }

    /** The configured card style for a homepage section ('grid' or 'list'), falling back to its default. */
    public static function sectionLayout(array $sections, string $key): string
    {
        $options = self::LAYOUT_SECTIONS[$key];
        $value = collect($sections)->firstWhere('key', $key)['layout'] ?? $options['default'];

        return in_array($value, $options['options'], true) ? $value : $options['default'];
    }

    public function index()
    {
        $settings = app(SiteSettingsService::class)->get();
        $homepageSections = !empty($settings['homepage_sections'])
            ? $settings['homepage_sections']
            : self::$defaultSections;

        $heroCount   = self::sectionCount($homepageSections, 'hero_strip');
        $editorCount = self::sectionCount($homepageSections, 'editors_pick');
        $postsPerPage = self::sectionCount($homepageSections, 'posts_feed');
        $editorLayout = self::sectionLayout($homepageSections, 'editors_pick');
        $postsLayout  = self::sectionLayout($homepageSections, 'posts_feed');

        // Hero strip, editor's pick and trending are cached sitewide (not per-viewer), so they
        // may only ever show public posts — a friends-only/only-me post must never be the thing
        // that gets cached and shown to every other visitor for the next 10 minutes.
        $heroStrip = Cache::remember("home_hero_strip_{$heroCount}", 600, fn() =>
            Post::withoutBody()->with(['author', 'category'])->published()
                ->where('audience', \App\Core\Services\AudienceVisibility::PUBLIC_)
                ->orderByDesc('is_featured')->orderByDesc('view_count')
                ->limit($heroCount)->get()
        );

        // Editor's pick (next picks after hero)
        $heroIds     = $heroStrip->pluck('id');
        $editorsPick = Cache::remember("home_editors_pick_{$heroCount}_{$editorCount}", 600, fn() =>
            Post::withoutBody()->with(['author', 'category'])->published()
                ->where('audience', \App\Core\Services\AudienceVisibility::PUBLIC_)
                ->whereNotIn('id', $heroIds)
                ->orderByDesc('view_count')
                ->limit($editorCount)->get()
        );

        // Not cached — safe to personalize per viewer.
        $posts = Post::withoutBody()->with(['author', 'category', 'tags'])->published()
                    ->visibleTo(auth()->user())
                    ->latest('published_at')->paginate($postsPerPage);

        // Fallback sidebar data (used when no matching widget exists) — same sitewide-cache caveat.
        $trending   = Cache::remember('home_trending', 600, fn() =>
            Post::withoutBody()->published()
                ->where('audience', \App\Core\Services\AudienceVisibility::PUBLIC_)
                ->orderByDesc('view_count')->limit(5)->get()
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
        $widgetData = Widget::dataFor($allWidgets);

        if (request()->ajax() || request('ajax')) {
            return view('partials.posts-feed', compact('posts', 'postsLayout'));
        }

        $activeTheme = $settings['active_theme'] ?? 'magazine';

        return view('home', compact(
            'heroStrip', 'editorsPick', 'posts',
            'trending', 'categories',
            'sidebarWidgets', 'homeTopWidgets', 'homeBottomWidgets',
            'widgetData', 'homepageSections', 'activeTheme',
            'editorLayout', 'postsLayout'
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
            ->visibleTo(auth()->user())
            ->whereIn('author_id', $followingIds)
            ->latest('published_at')
            ->paginate(12);

        if (request()->ajax() || request('ajax')) {
            return view('partials.posts-feed', compact('posts'));
        }

        return view('following-feed', compact('posts'));
    }
}
