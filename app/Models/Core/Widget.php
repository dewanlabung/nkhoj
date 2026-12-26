<?php

namespace App\Models\Core;

use App\Models\Blog\Comment;
use App\Models\Blog\Post;
use App\Models\Blog\Tag;
use App\Models\MediaContent\Poll;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

class Widget extends Model
{
    protected $fillable = ['type', 'title', 'where_to_display', 'display_order', 'is_active', 'config'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'config'    => 'array',
        ];
    }

    public static function types(): array
    {
        return [
            'popular_posts'      => 'Popular Posts',
            'popular_tags'       => 'Popular Tags',
            'recommended_posts'  => 'Recommended Posts',
            'voting_poll'        => 'Voting Poll',
            'follow_us'          => 'Follow Us',
            'newsletter'         => 'Newsletter Signup',
            'about_us'           => 'About Us',
            'category_grid'      => 'Category Grid (Icon Tiles)',
            'social_proof'       => 'Social Proof (Reader Stats)',
            'breaking_ticker'    => 'Breaking News Ticker',
            'author_spotlight'   => 'Author Spotlight',
            'trending_now'       => 'Trending Now (24h)',
            'related_searches'   => 'Related Searches / Topics',
            'comment_highlights' => 'Comment Highlights',
            'dark_mode_toggle'   => 'Dark Mode Toggle',
            'custom_html'        => 'Custom HTML/Text',
        ];
    }

    public static function positions(): array
    {
        return [
            'sidebar'       => 'Sidebar (all pages)',
            'post_sidebar'  => 'Post Page Sidebar',
            'category_page' => 'Category Page Sidebar',
            'home_top'      => 'Homepage — Top',
            'home_bottom'   => 'Homepage — Bottom',
            'latest_posts'  => 'Latest Posts Section',
            'footer'        => 'Footer',
        ];
    }

    public static function forPosition(string $position): \Illuminate\Database\Eloquent\Collection
    {
        return static::where('where_to_display', $position)
            ->where('is_active', true)
            ->orderBy('display_order')
            ->get();
    }

    /** Pre-fetches whatever data the given widget types need, shared by every page that renders widgets. */
    public static function dataFor(\Illuminate\Support\Collection $types): array
    {
        $data = [];

        if ($types->contains('popular_posts')) {
            $data['popular_posts'] = Cache::remember('widget_popular_posts', 600, fn () =>
                Post::withoutBody()->with(['author', 'category'])->published()->orderByDesc('view_count')->limit(5)->get());
        }
        if ($types->contains('popular_tags')) {
            $data['popular_tags'] = Cache::remember('widget_popular_tags', 900, fn () =>
                Tag::withCount(['posts' => fn ($q) => $q->published()])
                    ->having('posts_count', '>', 0)->orderByDesc('posts_count')->limit(15)->get());
        }
        if ($types->contains('recommended_posts')) {
            $data['recommended_posts'] = Cache::remember('widget_recommended_posts', 600, fn () =>
                Post::withoutBody()->with(['author', 'category'])->published()->latest('published_at')->limit(5)->get());
        }
        if ($types->contains('voting_poll')) {
            $data['voting_poll'] = Cache::remember('widget_voting_poll', 300, fn () =>
                Poll::with('options')->latest()->first());
        }
        if ($types->contains('follow_us') || $types->contains('about_us') || $types->contains('social_proof')) {
            $path = storage_path('app/site_settings.json');
            $data['settings'] = File::exists($path) ? (json_decode(File::get($path), true) ?? []) : [];
        }
        if ($types->contains('trending_now')) {
            $data['trending_now'] = Cache::remember('widget_trending_now', 300, fn () =>
                Post::withoutBody()->with(['author', 'category'])
                    ->published()
                    ->where('published_at', '>=', now()->subHours(24))
                    ->orderByDesc('view_count')
                    ->limit(5)
                    ->get()
                    ->whenEmpty(fn () => Post::withoutBody()->with(['author', 'category'])->published()->orderByDesc('view_count')->limit(5)->get()));
        }
        if ($types->contains('comment_highlights')) {
            $data['comment_highlights'] = Cache::remember('widget_comment_highlights', 300, fn () =>
                Comment::with(['post:id,slug,title', 'author:id,name,username'])
                    ->approved()
                    ->whereNotNull('body')
                    ->where('body', '!=', '')
                    ->latest()
                    ->limit(4)
                    ->get());
        }
        if ($types->contains('related_searches') && !isset($data['popular_tags'])) {
            $data['popular_tags'] = Cache::remember('widget_related_tags', 900, fn () =>
                Tag::withCount(['posts' => fn ($q) => $q->published()])
                    ->having('posts_count', '>', 0)->orderByDesc('posts_count')->limit(12)->get());
        }

        return $data;
    }
}
