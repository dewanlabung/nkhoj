<?php

namespace App\Http\Controllers;

use App\Domains\Place\Models\SocialPage;
use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\Core\Widget;
use App\Models\UserEngagement\User;
use App\Services\Hashtags;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** The Hamropatro-style blog hub: topic tabs, popular authors/pages/tags, then the post feed. */
class BlogController extends Controller
{
    private static array $defaultSections = [
        ['key' => 'topic_tabs',     'label' => 'Topic Tabs',      'enabled' => true],
        ['key' => 'sources_strip',  'label' => 'Sources Strip',   'enabled' => true],
        ['key' => 'top_stories',    'label' => 'Top Stories',     'enabled' => true],
        ['key' => 'picks_for_you',  'label' => 'Picks For You',   'enabled' => true],
        ['key' => 'trending_tags',  'label' => 'Trending Tags',   'enabled' => true],
        ['key' => 'your_topics',    'label' => 'Your Topics',     'enabled' => true],
        ['key' => 'latest_feed',    'label' => 'Latest Feed',     'enabled' => true],
        ['key' => 'extra_widgets',  'label' => 'Extra Widgets',   'enabled' => true],
    ];

    public static function getDefaultSections(): array
    {
        return self::$defaultSections;
    }

    public function index(Request $request)
    {
        $topics = Cache::remember('blog_topics_bar', 600, fn () =>
            Category::enabled()->orderBy('sort_order')->get());

        $activeTopic = $request->filled('topic') ? $topics->firstWhere('slug', $request->query('topic')) : null;

        // A made-up topic shows the unfiltered page; do not keep a copy under its address.
        if ($request->filled('topic') && !$activeTopic) {
            $request->attributes->set('page_cache_skip', true);
        }

        $base = fn () => Post::withoutBody()->with(['author', 'category'])->withCount('comments')->published()
            ->when($activeTopic, fn ($q) => $q->where('category_id', $activeTopic->id));

        $cacheKey = 'blog_top_picks_' . ($activeTopic->slug ?? 'all');

        // $topStories/$picks are cached sitewide (one key per topic, not per viewer) — public only,
        // same reasoning as the homepage's hero strip/editor's pick.
        [$topStories, $picks] = Cache::remember($cacheKey, 300, fn () => [
            $base()->where('audience', \App\Core\Services\AudienceVisibility::PUBLIC_)
                ->orderByDesc('is_featured')->orderByDesc('view_count')->limit(5)->get(),
            $base()->where('audience', \App\Core\Services\AudienceVisibility::PUBLIC_)
                ->orderByDesc('view_count')->offset(5)->limit(5)->get(),
        ]);

        // Not cached — safe to personalize per viewer.
        $latest = $base()
            ->visibleTo(auth()->user())
            ->whereNotIn('id', $topStories->pluck('id')->merge($picks->pluck('id')))
            ->latest('published_at')->paginate(\App\Services\SiteOption::limit('posts_per_page', 12))->withQueryString();

        $topAuthors = Cache::remember('blog_top_authors', 900, fn () =>
            User::withCount('followers')->where('role', '!=', 'reader')
                ->orderByDesc('followers_count')->limit(12)->get());

        $popularPages = Cache::remember('blog_popular_pages', 900, fn () =>
            SocialPage::where('is_active', true)->orderByDesc('followers_count')->limit(12)->get());

        // One combined strip of "sources" (authors + pages), Hamropatro-style.
        $sources = $topAuthors->map(fn ($a) => [
                'href' => '/profile/' . $a->username, 'name' => $a->name, 'avatar' => $a->avatar_url,
            ])
            ->concat($popularPages->map(fn ($p) => [
                'href' => '/pages/' . $p->slug, 'name' => $p->name, 'avatar' => $p->avatar_url,
            ]));

        $trendingTags = Cache::remember('blog_trending_tags', 600, fn () =>
            app(Hashtags::class)->withNumbers()->where('is_blocked', false)
                ->orderByDesc('week_total')->limit(12)->get()->where('week_total', '>', 0)->values());

        // Grouped mini-feeds per trending topic — Posts only, same as everything else on this hub.
        // Only shown on the unfiltered "All" view; a single topic's own feed is already the point of that page.
        $yourTopics = collect();
        if (!$activeTopic) {
            $yourTopics = Cache::remember('blog_your_topics', 600, function () use ($topics) {
                $scores = Widget::topicTrendingScores();
                $ranked = $topics->sortByDesc(fn ($t) => $scores[$t->id] ?? 0)
                    ->filter(fn ($t) => ($scores[$t->id] ?? 0) > 0)
                    ->take(4);

                return $ranked->map(fn ($topic) => [
                    'topic' => $topic,
                    // Cached sitewide, so public only — same reasoning as $topStories/$picks above.
                    'posts' => Post::withoutBody()->with('author')->published()
                        ->where('audience', \App\Core\Services\AudienceVisibility::PUBLIC_)
                        ->where('category_id', $topic->id)
                        ->latest('published_at')->limit(3)->get(),
                ])->filter(fn ($group) => $group['posts']->isNotEmpty())->values();
            });
        }

        $sidebarWidgets = Widget::forPosition('sidebar');
        $widgetData = Widget::dataFor($sidebarWidgets);

        // Load blog section order and visibility from settings
        $settings = app(SiteSettingsService::class)->get();
        $blogSections = !empty($settings['blog_sections'])
            ? $settings['blog_sections']
            : self::$defaultSections;

        return view('blog.index', compact(
            'topics', 'activeTopic', 'topStories', 'picks', 'latest',
            'sources', 'trendingTags', 'yourTopics',
            'sidebarWidgets', 'widgetData', 'blogSections'
        ));
    }
}
