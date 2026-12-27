<?php

namespace App\Domains\Blog\Http\Controllers;

use App\Http\Controllers\Controller;

use App\Models\Blog\Tag;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TrendingController extends Controller
{
    public function index()
    {
        $trending = $this->getTrending();
        return view('trending.index', compact('trending'));
    }

    public function widget()
    {
        return $this->getTrending();
    }

    /**
     * Site-wide by default (posts, events, reels and questions combined); pass a post_format
     * (e.g. 'recipe') to scope trending hashtags to one Post content type only.
     */
    public static function getTrending(int $limit = 15, ?string $postFormat = null): \Illuminate\Support\Collection
    {
        $cacheKey = $postFormat ? "trending_topics_{$postFormat}" : 'trending_topics';

        return Cache::remember($cacheKey, 600, function () use ($limit, $postFormat) {
            if ($postFormat) {
                return DB::table('tags')
                    ->join('post_tag', 'tags.id', '=', 'post_tag.tag_id')
                    ->join('posts', 'post_tag.post_id', '=', 'posts.id')
                    ->where('posts.created_at', '>=', now()->subHours(24))
                    ->where('posts.post_format', $postFormat)
                    ->select('tags.id', 'tags.slug', 'tags.name_en', DB::raw('COUNT(post_tag.post_id) as post_count'))
                    ->groupBy('tags.id', 'tags.slug', 'tags.name_en')
                    ->orderByDesc('post_count')
                    ->limit($limit)
                    ->get()
                    ->map(fn($t) => (object)['id' => $t->id, 'slug' => $t->slug, 'name' => $t->name_en ?: '#' . $t->slug, 'count' => $t->post_count]);
            }

            $since = now()->subHours(24);
            $counts = DB::table('post_tag')->select('tag_id')
                ->join('posts', 'posts.id', '=', 'post_tag.post_id')->where('posts.created_at', '>=', $since)
                ->unionAll(DB::table('event_tag')->select('tag_id')
                    ->join('events', 'events.id', '=', 'event_tag.event_id')->where('events.created_at', '>=', $since))
                ->unionAll(DB::table('reel_tag')->select('tag_id')
                    ->join('reels', 'reels.id', '=', 'reel_tag.reel_id')->where('reels.created_at', '>=', $since))
                ->unionAll(DB::table('question_tag')->select('tag_id')
                    ->join('questions', 'questions.id', '=', 'question_tag.question_id')->where('questions.created_at', '>=', $since));

            return DB::table('tags')
                ->joinSub($counts, 'tag_counts', 'tag_counts.tag_id', '=', 'tags.id')
                ->select('tags.id', 'tags.slug', 'tags.name_en', DB::raw('COUNT(*) as post_count'))
                ->groupBy('tags.id', 'tags.slug', 'tags.name_en')
                ->orderByDesc('post_count')
                ->limit($limit)
                ->get()
                ->map(fn($t) => (object)['id' => $t->id, 'slug' => $t->slug, 'name' => $t->name_en ?: '#' . $t->slug, 'count' => $t->post_count]);
        });
    }
}
