<?php

namespace App\Services;

use App\Domains\Blog\Http\Controllers\TrendingController;
use App\Jobs\CreateNotification;
use App\Models\Blog\Post;
use App\Models\Blog\Tag;
use App\Models\UserEngagement\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Hashtags are the existing post tags, with follows, mutes and summaries on top. */
class Hashtags
{
    public function settings(): array
    {
        return (app(SiteSettingsService::class)->get()['hashtags'] ?? []) + [
            'limit' => 100, 'replace_tag_page' => true, 'card' => true, 'welcome' => 'new',
            'discover' => ['featured', 'trending', 'followed', 'yours'],
            'summary' => true, 'daily' => true, 'weekly' => true, 'default' => 'weekly', 'email' => true,
        ];
    }

    public function saveSettings(array $settings): void
    {
        app(SiteSettingsService::class)->merge(['hashtags' => $settings]);
    }

    /** Str::slug drops Devanagari, so names with other scripts keep their own letters. */
    public static function slug(string $name): string
    {
        $name = trim($name, "# \t\n");
        if (preg_match('/^[\x20-\x7E]*$/', $name)) return Str::slug($name);

        return mb_strtolower(trim(preg_replace('/[^\p{L}\p{M}\p{N}_]+/u', '-', $name), '-'));
    }

    /** #words written in a piece of text. */
    public static function inText(string $text): array
    {
        preg_match_all('/(?<![\p{L}\p{N}&\/#])#([\p{L}_][\p{L}\p{M}\p{N}_]{1,49})/u', $text, $m);

        return array_slice(array_values(array_unique($m[1])), 0, 15);
    }

    /** Escapes $text, then turns #hashtags into /tag/{slug} links and bare URLs into clickable links. */
    public static function linkify(string $text): string
    {
        $escaped = e($text);

        return preg_replace_callback(
            '/(https?:\/\/[^\s<]+)|(?<![\p{L}\p{N}&\/#])#([\p{L}_][\p{L}\p{M}\p{N}_]{1,49})/u',
            function ($m) {
                if ($m[1] !== '') {
                    return '<a href="' . $m[1] . '" target="_blank" rel="noopener nofollow ugc" class="underline">' . $m[1] . '</a>';
                }
                return '<a href="/tag/' . self::slug($m[2]) . '">#' . $m[2] . '</a>';
            },
            $escaped
        );
    }

    public static function findOrCreate(string $name): ?Tag
    {
        $name = trim($name, "# \t\n");
        if (($slug = self::slug($name)) === '') return null;

        return Tag::where('name_en', $name)->orWhere('slug', $slug)->first()
            ?? Tag::create(['slug' => $slug, 'name_en' => $name, 'name_ne' => $name]);
    }

    /** Changes the shown name; the slug stays so links keep working. Returns an error message or null. */
    public static function rename(Tag $tag, string $en, ?string $ne): ?string
    {
        $en = trim($en, "# \t\n");
        if (self::slug($en) === '') return 'Use letters or numbers in the name.';
        if (Tag::where('id', '!=', $tag->id)->where('name_en', $en)->exists()) return "Another tag is already called {$en}.";
        $tag->update(['name_en' => $en, 'name_ne' => trim((string) $ne) ?: null]);

        return null;
    }

    // ── Follows ──────────────────────────────────────────────────

    public function followedIds(int $userId): array
    {
        return DB::table('tag_follows')->where('user_id', $userId)->pluck('tag_id')->all();
    }

    public function mutedIds(int $userId): array
    {
        return DB::table('tag_mutes')->where('user_id', $userId)->pluck('tag_id')->all();
    }

    /** Returns an error message, or null when the hashtag is now followed. */
    public function follow(int $userId, Tag $tag): ?string
    {
        if ($tag->is_blocked) return 'This hashtag cannot be followed.';
        $limit = $this->settings()['limit'];
        if (DB::table('tag_follows')->where('user_id', $userId)->count() >= $limit) {
            return "You can follow up to {$limit} hashtags.";
        }
        DB::table('tag_follows')->insertOrIgnore(['user_id' => $userId, 'tag_id' => $tag->id, 'created_at' => now()]);
        DB::table('tag_mutes')->where('user_id', $userId)->where('tag_id', $tag->id)->delete();

        return null;
    }

    public function unfollow(int $userId, int $tagId): void
    {
        DB::table('tag_follows')->where('user_id', $userId)->where('tag_id', $tagId)->delete();
    }

    /** New members start with the hashtags an admin marked "auto follow". */
    public function welcomeNewMember(User $user): void
    {
        foreach (Tag::where('auto_follow', true)->where('is_blocked', false)->get() as $tag) {
            $this->follow($user->id, $tag);
        }
    }

    // ── Reading ──────────────────────────────────────────────────

    /**
     * Published posts in the followed hashtags, minus anything muted -- ranked by the same
     * decayed engagement score /trending and "Trending this week" use (see
     * TrendingController::postScore()), recency as the tiebreaker. A big story can outrank a
     * quiet post from ten minutes ago, the way a followed Facebook feed orders by more than
     * just publish time, while two similarly-engaged posts still read newest first.
     */
    public function feed(int $userId)
    {
        $followed = $this->followedIds($userId);
        $muted = $this->mutedIds($userId);
        $score = EngagementRanking::decayedScoreSql(TrendingController::postScore(), 'posts.published_at');

        return Post::with(['author', 'category', 'tags'])->published()
            ->visibleTo(\App\Models\UserEngagement\User::find($userId))
            ->whereHas('tags', fn ($q) => $q->whereIn('tags.id', $followed))
            ->whereDoesntHave('tags', fn ($q) => $q->whereIn('tags.id', $muted))
            ->orderByRaw("{$score} DESC")
            ->latest('published_at');
    }

    /** Hashtags with their follower, post and this-week numbers, counted across posts, events, reels and questions. */
    public function withNumbers()
    {
        return Tag::query()->select('tags.*')
            ->selectSub(DB::table('tag_follows')->whereColumn('tag_id', 'tags.id')->selectRaw('count(*)'), 'followers_total')
            ->selectRaw('(' . $this->crossModuleCountSql() . ') as posts_total')
            ->selectRaw('(' . $this->crossModuleCountSql(sinceDays: 7) . ') as week_total');
    }

    /** Correlated-subquery sum of how many posts/events/reels/questions/recipes carry tags.id, optionally within the last N days. */
    private function crossModuleCountSql(?int $sinceDays = null): string
    {
        $postWindow     = $sinceDays ? "AND posts.published_at >= NOW() - INTERVAL {$sinceDays} DAY" : '';
        $eventWindow    = $sinceDays ? "AND events.created_at >= NOW() - INTERVAL {$sinceDays} DAY" : '';
        $reelWindow     = $sinceDays ? "AND reels.created_at >= NOW() - INTERVAL {$sinceDays} DAY" : '';
        $questionWindow = $sinceDays ? "AND questions.created_at >= NOW() - INTERVAL {$sinceDays} DAY" : '';
        $recipeWindow   = $sinceDays ? "AND recipes.created_at >= NOW() - INTERVAL {$sinceDays} DAY" : '';

        return "
            (SELECT COUNT(*) FROM post_tag JOIN posts ON posts.id = post_tag.post_id WHERE post_tag.tag_id = tags.id AND posts.status = 'published' AND posts.deleted_at IS NULL {$postWindow})
            + (SELECT COUNT(*) FROM event_tag JOIN events ON events.id = event_tag.event_id WHERE event_tag.tag_id = tags.id AND events.is_published = 1 {$eventWindow})
            + (SELECT COUNT(*) FROM reel_tag JOIN reels ON reels.id = reel_tag.reel_id WHERE reel_tag.tag_id = tags.id AND reels.is_published = 1 {$reelWindow})
            + (SELECT COUNT(*) FROM question_tag JOIN questions ON questions.id = question_tag.question_id WHERE question_tag.tag_id = tags.id AND questions.is_private = 0 {$questionWindow})
            + (SELECT COUNT(*) FROM recipe_tag JOIN recipes ON recipes.id = recipe_tag.recipe_id WHERE recipe_tag.tag_id = tags.id AND recipes.is_published = 1 {$recipeWindow})
        ";
    }

    /**
     * Same idea as crossModuleCountSql(), but the last 7 days' items summed by their own
     * time-decayed engagement score (the same formula and weights the site-wide /trending
     * page uses — see TrendingController::postScore() and EngagementRanking) instead of a flat
     * row count, so a handful of genuinely popular posts outrank a flood of barely-touched
     * ones and "Trending this week" means the same thing everywhere it appears.
     */
    private function crossModuleEngagementScoreSql(): string
    {
        $postScore = TrendingController::postScore();
        $postScoreSql = EngagementRanking::decayedScoreSql($postScore, 'posts.created_at');
        $eventScoreSql = EngagementRanking::decayedScoreSql('events.going_count * 3 + events.interested_count', 'events.created_at');
        $reelScoreSql = EngagementRanking::decayedScoreSql('reels.views_count + reels.likes_count * 3 + reels.comments_count * 5', 'reels.created_at');
        $questionScoreSql = EngagementRanking::decayedScoreSql('questions.views_count + questions.answers_count * 5', 'questions.created_at');
        $recipeScoreSql = EngagementRanking::decayedScoreSql('recipes.views_count + recipes.likes_count * 3', 'recipes.created_at');

        return "
            COALESCE((SELECT SUM({$postScoreSql}) FROM post_tag JOIN posts ON posts.id = post_tag.post_id WHERE post_tag.tag_id = tags.id AND posts.status = 'published' AND posts.deleted_at IS NULL AND posts.published_at >= NOW() - INTERVAL 7 DAY), 0)
            + COALESCE((SELECT SUM({$eventScoreSql}) FROM event_tag JOIN events ON events.id = event_tag.event_id WHERE event_tag.tag_id = tags.id AND events.is_published = 1 AND events.created_at >= NOW() - INTERVAL 7 DAY), 0)
            + COALESCE((SELECT SUM({$reelScoreSql}) FROM reel_tag JOIN reels ON reels.id = reel_tag.reel_id WHERE reel_tag.tag_id = tags.id AND reels.is_published = 1 AND reels.created_at >= NOW() - INTERVAL 7 DAY), 0)
            + COALESCE((SELECT SUM({$questionScoreSql}) FROM question_tag JOIN questions ON questions.id = question_tag.question_id WHERE question_tag.tag_id = tags.id AND questions.is_private = 0 AND questions.created_at >= NOW() - INTERVAL 7 DAY), 0)
            + COALESCE((SELECT SUM({$recipeScoreSql}) FROM recipe_tag JOIN recipes ON recipes.id = recipe_tag.recipe_id WHERE recipe_tag.tag_id = tags.id AND recipes.is_published = 1 AND recipes.created_at >= NOW() - INTERVAL 7 DAY), 0)
        ";
    }

    public function discover(?User $user): array
    {
        $show = $this->settings()['discover'];
        $skip = $user ? $this->mutedIds($user->id) : [];
        $base = fn () => $this->withNumbers()->where('is_blocked', false)->whereNotIn('tags.id', $skip);
        $lists = [];

        if (in_array('featured', $show)) {
            $lists['Featured'] = $base()->where('is_featured', true)->orderByDesc('followers_total')->limit(12)->get();
        }
        if (in_array('trending', $show)) {
            // Ranked by decayed engagement (the /trending page's own formula), not the raw
            // week_total row count still shown as the caption -- a tag with a couple of
            // genuinely popular items outranks one with many barely-touched ones.
            $engagementScoreSql = $this->crossModuleEngagementScoreSql();
            $lists['Trending this week'] = $base()
                ->selectRaw("({$engagementScoreSql}) as week_score")
                ->orderByDesc('week_score')->limit(9)->get()->where('week_total', '>', 0);
        }
        if (in_array('followed', $show)) {
            $lists['Most followed'] = $base()->orderByDesc('followers_total')->limit(9)->get()->where('followers_total', '>', 0);
        }
        if (in_array('yours', $show) && $user) {
            $mine = Post::where('author_id', $user->id)->latest('id')->limit(50)->pluck('id');
            $ids = DB::table('post_tag')->whereIn('post_id', $mine)->pluck('tag_id')->diff($this->followedIds($user->id));
            $lists['From your posts'] = $base()->whereIn('tags.id', $ids)->limit(9)->get();
        }

        return array_filter($lists, fn ($list) => $list->isNotEmpty());
    }

    // ── Summaries ────────────────────────────────────────────────

    /** One notification per member with the number of new posts; nothing new sends nothing. */
    public function sendSummaries(): int
    {
        $s = $this->settings();
        if (!$s['summary']) return 0;
        $sent = 0;

        DB::table('tag_follows')->select('user_id')->distinct()->orderBy('user_id')->pluck('user_id')
            ->each(function ($userId) use ($s, &$sent) {
                $pref = DB::table('tag_digests')->where('user_id', $userId)->first();
                $frequency = $pref?->frequency ?: $s['default'];
                if ($frequency === 'off' || empty($s[$frequency])) return;

                $period = $frequency === 'daily' ? now()->subDay() : now()->subWeek();
                $last = $pref?->last_sent_at ? \Carbon\Carbon::parse($pref->last_sent_at) : null;
                // The half hour of slack stops the send time drifting later with each hourly run.
                if ($last && $last->gt($period->copy()->addMinutes(30))) return;

                $tags = DB::table('tag_follows')->where('user_id', $userId)->where('notify', true)->pluck('tag_id');
                $count = $tags->isEmpty() ? 0 : $this->feed($userId)
                    ->whereHas('tags', fn ($q) => $q->whereIn('tags.id', $tags))
                    ->where('author_id', '!=', $userId)
                    ->where('published_at', '>', $last ?? $period)->count();

                DB::table('tag_digests')->updateOrInsert(['user_id' => $userId], ['last_sent_at' => now()]);
                if (!$count) return;

                try {
                    CreateNotification::dispatch($userId, 'hashtags', [
                        'title' => 'New in your hashtags',
                        'message' => $count . ' new ' . Str::plural('post', $count) . ' in the hashtags you follow.',
                        'url' => '/hashtags',
                    ]);
                    $sent++;
                } catch (\Throwable $e) {
                    report($e);
                }
            });

        return $sent;
    }
}
