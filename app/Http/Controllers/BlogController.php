<?php

namespace App\Http\Controllers;

use App\Domains\Place\Models\SocialPage;
use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\Core\Widget;
use App\Models\UserEngagement\User;
use App\Services\Hashtags;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** The Hamropatro-style blog hub: topic tabs, popular authors/pages/tags, then the post feed. */
class BlogController extends Controller
{
    public function index(Request $request)
    {
        $topics = Cache::remember('blog_topics_bar', 600, fn () =>
            Category::enabled()->orderBy('sort_order')->get());

        $activeTopic = $request->filled('topic') ? $topics->firstWhere('slug', $request->query('topic')) : null;

        // A made-up topic shows the unfiltered page; do not keep a copy under its address.
        if ($request->filled('topic') && !$activeTopic) {
            $request->attributes->set('page_cache_skip', true);
        }

        $base = fn () => Post::withoutBody()->with(['author', 'category'])->published()
            ->when($activeTopic, fn ($q) => $q->where('category_id', $activeTopic->id));

        $cacheKey = 'blog_top_picks_' . ($activeTopic->slug ?? 'all');

        [$topStories, $picks] = Cache::remember($cacheKey, 300, fn () => [
            $base()->orderByDesc('is_featured')->orderByDesc('view_count')->limit(3)->get(),
            $base()->orderByDesc('view_count')->offset(3)->limit(5)->get(),
        ]);

        $latest = $base()
            ->whereNotIn('id', $topStories->pluck('id')->merge($picks->pluck('id')))
            ->latest('published_at')->paginate(12)->withQueryString();

        $topAuthors = Cache::remember('blog_top_authors', 900, fn () =>
            User::withCount('followers')->where('role', '!=', 'reader')
                ->orderByDesc('followers_count')->limit(12)->get());

        $popularPages = Cache::remember('blog_popular_pages', 900, fn () =>
            SocialPage::where('is_active', true)->orderByDesc('followers_count')->limit(12)->get());

        $trendingTags = Cache::remember('blog_trending_tags', 600, fn () =>
            app(Hashtags::class)->withNumbers()->where('is_blocked', false)
                ->orderByDesc('week_total')->limit(12)->get()->where('week_total', '>', 0)->values());

        $sidebarWidgets = Widget::forPosition('sidebar');
        $widgetData = Widget::dataFor($sidebarWidgets->pluck('type')->unique());

        return view('blog.index', compact(
            'topics', 'activeTopic', 'topStories', 'picks', 'latest',
            'topAuthors', 'popularPages', 'trendingTags',
            'sidebarWidgets', 'widgetData'
        ));
    }
}
