<?php

namespace App\Domains\Blog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Blog\Tag;
use App\Services\EngagementRanking;
use Illuminate\Support\Collection;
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
     * A post's own view count understates it next to events/reels/questions/recipes, which
     * already fold in likes/RSVPs/answers above their raw view count -- two posts with equal
     * views but very different comment and reaction counts shouldn't score the same. Counted
     * with correlated subqueries rather than a denormalized column: posts carries no
     * comments_count/reactions_count of its own (unlike reels/recipes, which do).
     *
     * Public: Hashtags::discover()'s own "Trending this week" score reuses this so a post's
     * contribution to a tag's trend score means the same thing in both places.
     */
    public static function postScore(): string
    {
        $comments = '(SELECT COUNT(*) FROM comments WHERE comments.post_id = posts.id AND comments.is_approved = 1)';
        $reactions = '(SELECT COUNT(*) FROM reactions WHERE reactions.post_id = posts.id)';

        return "posts.view_count + {$reactions} * 3 + {$comments} * 5";
    }

    /**
     * Site-wide by default (posts, events, reels and questions combined); pass a post_format
     * (e.g. 'recipe') to scope trending hashtags to one Post content type only.
     *
     * Ranks tags by decayed engagement, not a raw count of recent uses: each tagged item
     * contributes its own engagement (views, RSVPs, likes/comments, answers) divided by its
     * age, so a handful of genuinely popular items outrank a flood of barely-touched ones,
     * and old items fade out gradually instead of vanishing at a hard 24h cutoff.
     */
    public static function getTrending(int $limit = 15, ?string $postFormat = null): Collection
    {
        $cacheKey = $postFormat ? "trending_topics_{$postFormat}" : 'trending_topics';

        return Cache::remember($cacheKey, 600, function () use ($limit, $postFormat) {
            $since = now()->subDays(7);

            if ($postFormat === 'recipe') {
                $score = EngagementRanking::decayedScoreSql('recipes.views_count', 'recipes.created_at');

                return DB::table('tags')
                    ->join('recipe_tag', 'tags.id', '=', 'recipe_tag.tag_id')
                    ->join('recipes', 'recipe_tag.recipe_id', '=', 'recipes.id')
                    ->where('recipes.created_at', '>=', $since)
                    ->select('tags.id', 'tags.slug', 'tags.name_en', DB::raw("SUM({$score}) as score"))
                    ->groupBy('tags.id', 'tags.slug', 'tags.name_en')
                    ->orderByDesc('score')
                    ->limit($limit)
                    ->get()
                    ->map(fn ($t) => (object) ['id' => $t->id, 'slug' => $t->slug, 'name' => $t->name_en ?: '#'.$t->slug, 'count' => round($t->score, 2)]);
            }

            if ($postFormat) {
                $score = EngagementRanking::decayedScoreSql(self::postScore(), 'posts.created_at');

                return DB::table('tags')
                    ->join('post_tag', 'tags.id', '=', 'post_tag.tag_id')
                    ->join('posts', 'post_tag.post_id', '=', 'posts.id')
                    ->where('posts.created_at', '>=', $since)
                    ->where('posts.post_format', $postFormat)
                    ->select('tags.id', 'tags.slug', 'tags.name_en', DB::raw("SUM({$score}) as score"))
                    ->groupBy('tags.id', 'tags.slug', 'tags.name_en')
                    ->orderByDesc('score')
                    ->limit($limit)
                    ->get()
                    ->map(fn ($t) => (object) ['id' => $t->id, 'slug' => $t->slug, 'name' => $t->name_en ?: '#'.$t->slug, 'count' => round($t->score, 2)]);
            }

            $postScore = EngagementRanking::decayedScoreSql(self::postScore(), 'posts.created_at');
            $eventScore = EngagementRanking::decayedScoreSql('events.going_count * 3 + events.interested_count', 'events.created_at');
            $reelScore = EngagementRanking::decayedScoreSql('reels.views_count + reels.likes_count * 3 + reels.comments_count * 5', 'reels.created_at');
            $questionScore = EngagementRanking::decayedScoreSql('questions.views_count + questions.answers_count * 5', 'questions.created_at');
            $recipeScore = EngagementRanking::decayedScoreSql('recipes.views_count + recipes.likes_count * 3', 'recipes.created_at');

            $scores = DB::table('post_tag')->select('tag_id', DB::raw("{$postScore} as score"))
                ->join('posts', 'posts.id', '=', 'post_tag.post_id')->where('posts.created_at', '>=', $since)
                ->unionAll(DB::table('event_tag')->select('tag_id', DB::raw("{$eventScore} as score"))
                    ->join('events', 'events.id', '=', 'event_tag.event_id')->where('events.created_at', '>=', $since))
                ->unionAll(DB::table('reel_tag')->select('tag_id', DB::raw("{$reelScore} as score"))
                    ->join('reels', 'reels.id', '=', 'reel_tag.reel_id')->where('reels.created_at', '>=', $since))
                ->unionAll(DB::table('question_tag')->select('tag_id', DB::raw("{$questionScore} as score"))
                    ->join('questions', 'questions.id', '=', 'question_tag.question_id')->where('questions.created_at', '>=', $since))
                ->unionAll(DB::table('recipe_tag')->select('tag_id', DB::raw("{$recipeScore} as score"))
                    ->join('recipes', 'recipes.id', '=', 'recipe_tag.recipe_id')->where('recipes.created_at', '>=', $since));

            return DB::table('tags')
                ->joinSub($scores, 'tag_scores', 'tag_scores.tag_id', '=', 'tags.id')
                ->select('tags.id', 'tags.slug', 'tags.name_en', DB::raw('SUM(tag_scores.score) as score'))
                ->groupBy('tags.id', 'tags.slug', 'tags.name_en')
                ->orderByDesc('score')
                ->limit($limit)
                ->get()
                ->map(fn ($t) => (object) ['id' => $t->id, 'slug' => $t->slug, 'name' => $t->name_en ?: '#'.$t->slug, 'count' => round($t->score, 2)]);
        });
    }
}
