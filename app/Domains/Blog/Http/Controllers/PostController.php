<?php

namespace App\Domains\Blog\Http\Controllers;

use App\Http\Controllers\Controller;

use App\Domains\Blog\Models\ReactionType;
use App\Models\Blog\Comment;
use App\Models\LoggingAnalytics\DailyAnalytic;
use App\Models\Blog\Post;
use App\Models\Blog\Tag;
use App\Models\Core\Widget;
use App\Services\ContentViews;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class PostController extends Controller
{
    public function show(Request $request, string $slug)
    {
        $post = Post::with(['author', 'category', 'tags', 'series'])->published()->where('slug', $slug)->firstOrFail();

        abort_unless($post->isVisibleTo(auth()->user()), 404);

        // Recipes moved to their own module; an old post-backed recipe now lives at /recipe/{slug}.
        if ($post->post_format === 'recipe' && \App\Domains\Recipes\Models\Recipe::where('slug', $slug)->where('is_published', true)->exists()) {
            return redirect("/recipe/{$slug}", 301);
        }

        if (ContentViews::record('post', $post->id, $request)) {
            $post->increment('view_count');
        }
        request()->attributes->set('page_cache_view', ['posts', $post->id]);
        try { DailyAnalytic::incrementPageView(); } catch (\Throwable) {}

        $related = Post::with(['author'])
            ->published()
            ->visibleTo(auth()->user())
            ->where('category_id', $post->category_id)
            ->where('id', '!=', $post->id)
            ->latest('published_at')
            ->limit(\App\Services\SiteOption::limit('related_posts_limit', 4, 50))
            ->get();

        // Tag-based recommendations: posts sharing the most tags with this post
        $tagIds = $post->tags->pluck('id');
        $tagRecommended = collect();
        if ($tagIds->isNotEmpty()) {
            $tagRecommended = Post::with(['author', 'category'])
                ->published()
                ->visibleTo(auth()->user())
                ->where('id', '!=', $post->id)
                ->whereNotIn('id', $related->pluck('id'))
                ->whereHas('tags', fn($q) => $q->whereIn('tags.id', $tagIds))
                ->withCount(['tags as shared_tags' => fn($q) => $q->whereIn('tags.id', $tagIds)])
                ->orderByDesc('shared_tags')
                ->orderByDesc('view_count')
                ->limit(4)
                ->get();
        }

        $comments = $post->comments()
            ->with(['author', 'children.author'])
            ->approved()
            ->topLevel()
            ->latest()
            ->get();

        $reactionCounts = $post->reactionCounts();
        $reactionTypes  = ReactionType::options();
        $customFields   = collect();

        $userReaction = null;
        if (auth()->check()) {
            $userReaction = $post->reactions()->where('user_id', auth()->id())->value('emoji');
        }

        // Load sidebar widgets for post page
        $sidebarWidgets = Widget::forPosition('sidebar')->merge(Widget::forPosition('post_sidebar'));
        $widgetTypes    = $sidebarWidgets->pluck('type')->unique();
        $widgetData     = [];

        if ($widgetTypes->contains('popular_posts')) {
            $widgetData['popular_posts'] = Post::with(['author','category'])
                ->published()->visibleTo(auth()->user())->orderByDesc('view_count')->limit(\App\Services\SiteOption::limit('popular_posts_limit', 5, 50))->get();
        }
        if ($widgetTypes->contains('popular_tags') || $widgetTypes->contains('related_searches')) {
            $widgetData['popular_tags'] = Tag::withCount(['posts' => fn($q) => $q->published()])
                ->having('posts_count', '>', 0)->orderByDesc('posts_count')->limit(15)->get();
        }
        if ($widgetTypes->contains('recommended_posts')) {
            $widgetData['recommended_posts'] = Post::with(['author','category'])
                ->published()->visibleTo(auth()->user())->latest('published_at')->limit(5)->get();
        }
        if ($widgetTypes->contains('trending_now')) {
            $widgetData['trending_now'] = Post::with(['author','category'])
                ->published()->visibleTo(auth()->user())->where('published_at', '>=', now()->subHours(24))
                ->orderByDesc('view_count')->limit(5)->get()
                ->whenEmpty(fn() => Post::with(['author','category'])->published()->visibleTo(auth()->user())->orderByDesc('view_count')->limit(5)->get());
        }
        if ($widgetTypes->contains('comment_highlights')) {
            $widgetData['comment_highlights'] = Comment::with(['post:id,slug,title','author:id,name,username'])
                ->approved()->whereNotNull('body')->where('body','!=','')
                ->whereHas('post', fn ($q) => $q->visibleTo(auth()->user()))
                ->latest()->limit(4)->get();
        }
        if ($widgetTypes->contains('follow_us') || $widgetTypes->contains('about_us') || $widgetTypes->contains('social_proof')) {
            $path = storage_path('app/site_settings.json');
            $widgetData['settings'] = File::exists($path) ? (json_decode(File::get($path), true) ?? []) : [];
        }

        return view('posts.show', compact('post', 'related', 'tagRecommended', 'comments', 'reactionCounts', 'reactionTypes', 'userReaction', 'sidebarWidgets', 'widgetData', 'customFields'));
    }

    public function share(string $slug)
    {
        $post = Post::published()->where('slug', $slug)->firstOrFail();
        abort_unless($post->isVisibleTo(auth()->user()), 404);
        $post->increment('share_count');
        return response()->json(['share_count' => $post->share_count]);
    }
}
