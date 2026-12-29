<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Place\Models\SocialPage;
use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Services\Hashtags;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** The same Hamropatro-style blog hub shown at /blog on the website, for the apps. */
class BlogController extends ContentController
{
    public function index(Request $request)
    {
        $topics = Cache::remember('blog_topics_bar', 600, fn () =>
            Category::enabled()->orderBy('sort_order')->get(['id', 'name_en', 'name_ne', 'slug']));

        $activeTopic = $request->filled('topic') ? $topics->firstWhere('slug', $request->query('topic')) : null;

        $postFields = ['id', 'title', 'slug', 'excerpt', 'thumbnail_url', 'view_count', 'author_id', 'category_id', 'published_at'];

        $base = fn () => Post::withoutBody()
            ->with(['author:id,name,username,avatar_url', 'category:id,name_en,name_ne,slug'])
            ->select($postFields)
            ->published()
            ->when($activeTopic, fn ($q) => $q->where('category_id', $activeTopic->id));

        $cacheKey = 'api_blog_top_picks_' . ($activeTopic->slug ?? 'all');

        // Cached sitewide (one key per topic, not per viewer) — public only.
        [$topStories, $picks] = Cache::remember($cacheKey, 300, fn () => [
            $base()->where('audience', \App\Core\Services\AudienceVisibility::PUBLIC_)
                ->orderByDesc('is_featured')->orderByDesc('view_count')->limit(3)->get(),
            $base()->where('audience', \App\Core\Services\AudienceVisibility::PUBLIC_)
                ->orderByDesc('view_count')->offset(3)->limit(5)->get(),
        ]);

        // Not cached — safe to personalize per viewer.
        $latest = $base()
            ->visibleTo($request->user())
            ->whereNotIn('id', $topStories->pluck('id')->merge($picks->pluck('id')))
            ->latest('published_at')->paginate(20)->withQueryString();

        $topAuthors = Cache::remember('blog_top_authors', 900, fn () =>
            User::withCount('followers')->where('role', '!=', 'reader')
                ->orderByDesc('followers_count')->limit(12)->get(['id', 'name', 'username', 'avatar_url']));

        $popularPages = Cache::remember('blog_popular_pages', 900, fn () =>
            SocialPage::where('is_active', true)->orderByDesc('followers_count')
                ->limit(12)->get(['id', 'name', 'slug', 'avatar_url', 'followers_count']));

        $trendingTags = Cache::remember('blog_trending_tags', 600, fn () =>
            app(Hashtags::class)->withNumbers()->where('is_blocked', false)
                ->orderByDesc('week_total')->limit(12)->get()->where('week_total', '>', 0)->values());

        return response()->json([
            'data' => [
                'topics' => $topics,
                'active_topic' => $activeTopic ? [
                    'id' => $activeTopic->id, 'slug' => $activeTopic->slug,
                    'name_en' => $activeTopic->name_en, 'name_ne' => $activeTopic->name_ne,
                ] : null,
                'top_authors' => $topAuthors,
                'popular_pages' => $popularPages,
                'trending_tags' => $trendingTags->map(fn ($tag) => [
                    'id' => $tag->id, 'slug' => $tag->slug, 'name' => $tag->name, 'week_total' => $tag->week_total,
                ])->values(),
                'top_stories' => $topStories,
                'picks' => $picks,
                'latest' => $latest->items(),
            ],
            'meta' => [
                'current_page' => $latest->currentPage(),
                'last_page'    => $latest->lastPage(),
                'per_page'     => $latest->perPage(),
                'total'        => $latest->total(),
            ],
        ]);
    }
}
