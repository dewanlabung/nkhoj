<?php

namespace App\Models\Core;

use App\Domains\Blog\Models\Category;
use App\Domains\QnA\Models\Question;
use App\Domains\Recipes\Models\Recipe;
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
            'sidebar'          => 'Sidebar (all pages)',
            'post_sidebar'     => 'Post Page Sidebar',
            'recipe_sidebar'   => 'Recipe Page Sidebar',
            'event_sidebar'    => 'Event Page Sidebar',
            'question_sidebar' => 'Question Page Sidebar',
            'page_sidebar'     => 'Static Page Sidebar',
            'category_page'    => 'Category Page Sidebar',
            'home_top'         => 'Homepage — Top',
            'home_bottom'      => 'Homepage — Bottom',
            'latest_posts'     => 'Latest Posts Section',
            'footer'           => 'Footer',
        ];
    }

    /**
     * Preset color themes for category_grid tiles, kept to a fixed palette so the
     * admin UI can only ever select classes already compiled into the Tailwind
     * build (tailwind.config.js content globs scan this file).
     */
    public static function colorPresets(): array
    {
        return [
            'blue'    => ['bg' => 'bg-blue-50 dark:bg-blue-900/20 hover:bg-blue-100 dark:hover:bg-blue-900/40', 'text' => 'text-blue-700 dark:text-blue-300'],
            'purple'  => ['bg' => 'bg-purple-50 dark:bg-purple-900/20 hover:bg-purple-100 dark:hover:bg-purple-900/40', 'text' => 'text-purple-700 dark:text-purple-300'],
            'gray'    => ['bg' => 'bg-gray-50 dark:bg-gray-700/50 hover:bg-gray-100 dark:hover:bg-gray-700', 'text' => 'text-gray-700 dark:text-gray-300'],
            'red'     => ['bg' => 'bg-red-50 dark:bg-red-900/20 hover:bg-red-100 dark:hover:bg-red-900/40', 'text' => 'text-red-700 dark:text-red-300'],
            'green'   => ['bg' => 'bg-green-50 dark:bg-green-900/20 hover:bg-green-100 dark:hover:bg-green-900/40', 'text' => 'text-green-700 dark:text-green-300'],
            'orange'  => ['bg' => 'bg-orange-50 dark:bg-orange-900/20 hover:bg-orange-100 dark:hover:bg-orange-900/40', 'text' => 'text-orange-700 dark:text-orange-300'],
            'indigo'  => ['bg' => 'bg-indigo-50 dark:bg-indigo-900/20 hover:bg-indigo-100 dark:hover:bg-indigo-900/40', 'text' => 'text-indigo-700 dark:text-indigo-300'],
            'yellow'  => ['bg' => 'bg-yellow-50 dark:bg-yellow-900/20 hover:bg-yellow-100 dark:hover:bg-yellow-900/40', 'text' => 'text-yellow-700 dark:text-yellow-300'],
            'cyan'    => ['bg' => 'bg-cyan-50 dark:bg-cyan-900/20 hover:bg-cyan-100 dark:hover:bg-cyan-900/40', 'text' => 'text-cyan-700 dark:text-cyan-300'],
            'pink'    => ['bg' => 'bg-pink-50 dark:bg-pink-900/20 hover:bg-pink-100 dark:hover:bg-pink-900/40', 'text' => 'text-pink-700 dark:text-pink-300'],
            'teal'    => ['bg' => 'bg-teal-50 dark:bg-teal-900/20 hover:bg-teal-100 dark:hover:bg-teal-900/40', 'text' => 'text-teal-700 dark:text-teal-300'],
            'emerald' => ['bg' => 'bg-emerald-50 dark:bg-emerald-900/20 hover:bg-emerald-100 dark:hover:bg-emerald-900/40', 'text' => 'text-emerald-700 dark:text-emerald-300'],
            'rose'    => ['bg' => 'bg-rose-50 dark:bg-rose-900/20 hover:bg-rose-100 dark:hover:bg-rose-900/40', 'text' => 'text-rose-700 dark:text-rose-300'],
            'violet'  => ['bg' => 'bg-violet-50 dark:bg-violet-900/20 hover:bg-violet-100 dark:hover:bg-violet-900/40', 'text' => 'text-violet-700 dark:text-violet-300'],
            'amber'   => ['bg' => 'bg-amber-50 dark:bg-amber-900/20 hover:bg-amber-100 dark:hover:bg-amber-900/40', 'text' => 'text-amber-700 dark:text-amber-300'],
            'sky'     => ['bg' => 'bg-sky-50 dark:bg-sky-900/20 hover:bg-sky-100 dark:hover:bg-sky-900/40', 'text' => 'text-sky-700 dark:text-sky-300'],
        ];
    }

    /**
     * Preset visual themes for the newsletter widget's box, kept to a fixed set
     * of classes already compiled into the Tailwind build (tailwind.config.js
     * content globs scan this file), the same approach as colorPresets().
     */
    public static function newsletterThemes(): array
    {
        return [
            'gradient' => [
                'label'  => 'Brand Gradient',
                'box'    => 'bg-gradient-to-br from-brand-500 to-brand-600 dark:from-brand-600 dark:to-brand-700 text-white',
                'desc'   => 'text-brand-100',
                'input'  => 'text-gray-900 placeholder-gray-600 focus:ring-2 focus:ring-white',
                'button' => 'bg-white hover:bg-brand-50 text-brand-600',
                'note'   => 'text-brand-200',
            ],
            'card' => [
                'label'  => 'Light Card',
                'box'    => 'bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 text-gray-900 dark:text-white',
                'desc'   => 'text-gray-400 dark:text-gray-500',
                'input'  => 'bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 dark:text-white focus:ring-2 focus:ring-brand-500',
                'button' => 'bg-brand-500 hover:bg-brand-600 text-white',
                'note'   => 'text-gray-400 dark:text-gray-500',
            ],
            'dark' => [
                'label'  => 'Dark',
                'box'    => 'bg-gray-900 dark:bg-black text-white',
                'desc'   => 'text-gray-300',
                'input'  => 'bg-gray-800 border border-gray-700 text-white placeholder-gray-500 focus:ring-2 focus:ring-brand-400',
                'button' => 'bg-brand-500 hover:bg-brand-600 text-white',
                'note'   => 'text-gray-400',
            ],
        ];
    }

    public static function forPosition(string $position): \Illuminate\Database\Eloquent\Collection
    {
        return static::where('where_to_display', $position)
            ->where('is_active', true)
            ->orderBy('display_order')
            ->get();
    }

    /** The example tiles shown for a brand new category_grid widget that has no saved config at all. */
    public static function defaultCategoryGridTiles(): array
    {
        return [
            ['icon' => '🔬', 'label' => 'Science', 'link' => '/category/science', 'color_key' => 'blue'],
            ['icon' => '💻', 'label' => 'IT', 'link' => '/category/it', 'color_key' => 'purple'],
            ['icon' => '⚙️', 'label' => 'Technology', 'link' => '/category/technology', 'color_key' => 'gray'],
            ['icon' => '🏥', 'label' => 'Health', 'link' => '/category/health', 'color_key' => 'red'],
            ['icon' => '💰', 'label' => 'Finance', 'link' => '/category/finance', 'color_key' => 'green'],
            ['icon' => '⚽', 'label' => 'Sports', 'link' => '/category/sports', 'color_key' => 'orange'],
            ['icon' => '🏛️', 'label' => 'Politics', 'link' => '/category/politics', 'color_key' => 'indigo'],
            ['icon' => '📚', 'label' => 'Education', 'link' => '/category/education', 'color_key' => 'yellow'],
            ['icon' => '✈️', 'label' => 'Travel', 'link' => '/category/travel', 'color_key' => 'cyan'],
        ];
    }

    /** Days after which points are worth half. */
    public const TOPIC_HALF_LIFE_DAYS = 14;

    /**
     * Popularity of each topic, shared by the topic tiles, the homepage topic tabs, the blog hub and /topics.
     *
     * Publishing earns 5 points plus the item's views. What readers do earns points on the day they do it:
     * comment 3, reaction 2, answer 4, question up-vote 1, recipe like 2, event sign-up 3, topic follow 3.
     * Points halve every two weeks, so a topic rises while it is busy and sinks when it goes quiet.
     * A sub-topic's points count for its parent too. A topic with nothing scores nothing.
     *
     * "week" and "before" are the same points without views (views carry no date) for the last seven days
     * and the seven before them; they drive the rising and falling marks.
     *
     * @return array<int, array{score: float, week: float, before: float}>
     */
    public static function topicStats(): array
    {
        return Cache::remember('widget_topic_trending_7d', 600, function () {
            $now = now();
            $db = fn (string $table) => \Illuminate\Support\Facades\DB::table($table);
            $posts = fn () => $db('posts as p')->where('p.status', 'published')->whereNull('p.deleted_at')
                ->where('p.audience', \App\Core\Services\AudienceVisibility::PUBLIC_)
                ->where(fn ($w) => $w->whereNull('p.published_at')->orWhere('p.published_at', '<=', $now));
            $questions = fn () => $db('questions as q')->whereNull('q.deleted_at');
            $recipes = fn () => $db('recipes as r')->where('r.is_published', true);
            $events = fn () => $db('events as e')->where('e.is_published', true);
            $samajs = fn () => $db('samajs as cm')->whereNull('cm.deleted_at')->where('cm.privacy', 'public');

            // [query, topic column, date column, points, extra points that carry no date (views)]
            $sources = [
                [$posts(), 'p.category_id', 'COALESCE(p.published_at, p.created_at)', 5, 'p.view_count'],
                [$questions(), 'q.category_id', 'q.created_at', 5, 'q.views_count'],
                [$recipes(), 'r.category_id', 'r.created_at', 5, 'r.views_count'],
                [$events(), 'e.category_id', 'e.created_at', 5, '0'],
                [$samajs(), 'cm.category_id', 'cm.created_at', 5, '0'],
                [$posts()->join('comments as c', 'c.post_id', '=', 'p.id')->where('c.is_approved', true)->whereNull('c.deleted_at'), 'p.category_id', 'c.created_at', 3, '0'],
                [$posts()->join('reactions as x', 'x.post_id', '=', 'p.id'), 'p.category_id', 'x.created_at', 2, '0'],
                [$questions()->join('answers as a', 'a.question_id', '=', 'q.id')->where('a.is_spam_hidden', false), 'q.category_id', 'a.created_at', 4, '0'],
                [$questions()->join('question_votes as v', 'v.question_id', '=', 'q.id')->where('v.vote', '>', 0), 'q.category_id', 'v.created_at', 1, '0'],
                [$recipes()->join('recipe_likes as l', 'l.recipe_id', '=', 'r.id'), 'r.category_id', 'l.created_at', 2, '0'],
                [$events()->join('event_attendees as t', 't.event_id', '=', 'e.id'), 'e.category_id', 't.created_at', 3, '0'],
                [$db('topic_follows as f'), 'f.category_id', 'f.created_at', 3, '0'],
            ];

            $week = $now->copy()->subDays(7);
            $fortnight = $now->copy()->subDays(14);
            $stats = [];
            foreach ($sources as [$query, $topic, $date, $points, $extra]) {
                // Events and recipes gained a topic column later than the rest.
                [$alias, $column] = explode('.', $topic);
                $table = ['p' => 'posts', 'q' => 'questions', 'r' => 'recipes', 'e' => 'events', 'cm' => 'samajs', 'f' => 'topic_follows'][$alias];
                if (!\Illuminate\Support\Facades\Schema::hasColumn($table, $column)) {
                    continue;
                }
                $rows = $query->whereNotNull($topic)->groupBy($topic)->selectRaw(
                    "{$topic} as topic,
                     SUM(({$points} + {$extra}) * POW(0.5, GREATEST(TIMESTAMPDIFF(DAY, {$date}, ?), 0) / ?)) as score,
                     SUM(CASE WHEN {$date} >= ? THEN {$points} ELSE 0 END) as week,
                     SUM(CASE WHEN {$date} >= ? AND {$date} < ? THEN {$points} ELSE 0 END) as earlier",
                    [$now, self::TOPIC_HALF_LIFE_DAYS, $week, $fortnight, $week]
                )->get();
                foreach ($rows as $row) {
                    $was = $stats[$row->topic] ?? ['score' => 0, 'week' => 0, 'before' => 0];
                    $stats[$row->topic] = ['score' => $was['score'] + (float) $row->score,
                        'week' => $was['week'] + (float) $row->week, 'before' => $was['before'] + (float) $row->earlier];
                }
            }

            foreach (Category::whereNotNull('parent_id')->pluck('parent_id', 'id') as $child => $parent) {
                if (isset($stats[$child])) {
                    foreach ($stats[$child] as $key => $value) {
                        $stats[$parent][$key] = ($stats[$parent][$key] ?? 0) + $value;
                    }
                }
            }

            return $stats;
        });
    }

    /** @return array<int, float> */
    public static function topicTrendingScores(): array
    {
        return array_map(fn ($s) => $s['score'], self::topicStats());
    }

    /** 'new', 'up', 'down' or null: how this week's activity compares with the week before. */
    public static function topicMovement(?int $topicId): ?string
    {
        $s = self::topicStats()[$topicId] ?? null;

        return match (true) {
            !$s || $s['week'] == $s['before'] => null,
            $s['before'] == 0 => 'new',
            $s['week'] > $s['before'] => 'up',
            default => 'down',
        };
    }

    /**
     * Resolves this widget's category_grid tiles into their final, render-ready
     * shape: picks the tile source (hand-curated list, or every active Topic),
     * applies manual or trending order (pinned tiles always lead, unpinned ones
     * are ranked by topicTrendingScores() when sort_mode is "trending"), then
     * trims to the configured display limit.
     */
    public function resolveCategoryGridTiles(): array
    {
        $cfg = $this->config ?? [];
        $tileSource = $cfg['tile_source'] ?? 'manual';
        $sortMode = $cfg['sort_mode'] ?? 'manual';
        $limit = max(1, (int) ($cfg['limit'] ?? 9));
        $presets = self::colorPresets();
        $presetKeys = array_keys($presets);

        if ($tileSource === 'topics') {
            $topics = Cache::remember('widget_all_topics', 600, fn () =>
                Category::where('is_active', true)->orderBy('sort_order')->orderBy('name_en')->get());

            $tiles = $topics->map(function ($t) use ($presetKeys) {
                return [
                    'icon'          => $t->icon ?: '🔖',
                    'label'         => $t->name_en,
                    'link'          => '/topics/' . $t->slug,
                    'color_key'     => $presetKeys[abs(crc32($t->slug)) % count($presetKeys)],
                    'pinned'        => false,
                    '_category_id'  => $t->id,
                ];
            })->all();
        } else {
            $tiles = $cfg['categories'] ?? self::defaultCategoryGridTiles();
        }

        if ($sortMode === 'trending') {
            $scores = self::topicTrendingScores();
            $slugToId = Cache::remember('widget_topic_slug_ids', 600, fn () => Category::pluck('id', 'slug')->all());

            $scoreFor = function (array $tile) use ($scores, $slugToId) {
                $categoryId = $tile['_category_id'] ?? null;
                if (!$categoryId && !empty($tile['link']) && preg_match('#^/(?:topics|category)/([a-z0-9\-]+)#', $tile['link'], $m)) {
                    $categoryId = $slugToId[$m[1]] ?? null;
                }

                return $categoryId ? ($scores[$categoryId] ?? 0) : 0;
            };

            $pinned = [];
            $rest = [];
            foreach ($tiles as $tile) {
                if (!empty($tile['pinned'])) {
                    $pinned[] = $tile;
                } else {
                    $rest[] = $tile;
                }
            }
            usort($rest, fn ($a, $b) => $scoreFor($b) <=> $scoreFor($a));
            // Topics nobody has published in drop out, unless that would leave the box empty.
            $live = array_values(array_filter($rest, fn ($tile) => $scoreFor($tile) > 0));
            if ($live) {
                $rest = $live;
            }
            $tiles = array_merge($pinned, $rest);

            // Optional: the last few places rotate hourly among the topics that did not make it.
            $spots = min(max(0, (int) ($cfg['discover'] ?? 0)), max(0, $limit - count($pinned) - 1));
            if ($spots > 0 && count($tiles) > $limit) {
                $others = array_slice($tiles, $limit - $spots);
                $hour = now()->format('YmdH');
                usort($others, fn ($a, $b) => crc32($hour . ($a['link'] ?? $a['label'])) <=> crc32($hour . ($b['link'] ?? $b['label'])));
                $tiles = array_merge(array_slice($tiles, 0, $limit - $spots), array_slice($others, 0, $spots));
            }
        }

        $tiles = array_slice($tiles, 0, $limit);
        $slugs = Cache::remember('widget_topic_slug_ids', 600, fn () => Category::pluck('id', 'slug')->all());

        return array_map(function ($tile) use ($presets, $sortMode, $slugs) {
            $topicId = $tile['_category_id'] ?? null;
            if (!$topicId && preg_match('#^/(?:topics|category)/([a-z0-9\-]+)#', $tile['link'] ?? '', $m)) {
                $topicId = $slugs[$m[1]] ?? null;
            }
            $preset = $presets[$tile['color_key'] ?? null] ?? null;

            return [
                'move'  => $sortMode === 'trending' ? self::topicMovement($topicId) : null,
                'icon'  => $tile['icon'] ?? '🔖',
                'label' => $tile['label'] ?? '',
                'href'  => $tile['link'] ?? (isset($tile['slug']) ? '/category/' . $tile['slug'] : '#'),
                'bg'    => $preset['bg'] ?? ($tile['color'] ?? 'bg-gray-50 dark:bg-gray-700/50 hover:bg-gray-100 dark:hover:bg-gray-700'),
                'text'  => $preset['text'] ?? ($tile['text'] ?? 'text-gray-700 dark:text-gray-300'),
            ];
        }, $tiles);
    }

    /**
     * The widget-editable item count for a list-type widget, and its fallback when
     * no widget instance of that type sets one (or none is configured at all).
     * trending_now isn't here — its own editor controls post_types/window_hours/
     * limit together, resolved per-instance by resolveTrendingNow() below.
     */
    public const LIST_WIDGET_DEFAULTS = [
        'popular_posts'      => 5,
        'popular_tags'       => 15,
        'recommended_posts'  => 5,
        'comment_highlights' => 4,
        'related_searches'   => 12,
    ];

    /**
     * The query limit to use for a list-type widget's shared data fetch: the
     * largest `config.limit` set across every widget instance of that type (so one
     * widget asking for more doesn't starve another asking for fewer), or the
     * type's default when none set one.
     */
    private static function limitFor(\Illuminate\Support\Collection $widgets, string $type): int
    {
        $default = self::LIST_WIDGET_DEFAULTS[$type];
        $max = $widgets->where('type', $type)->map(fn ($w) => (int) ($w->config['limit'] ?? 0))->max();

        return $max > 0 ? min(24, $max) : $default;
    }

    /**
     * Resolves this widget's trending_now items: ranked by views across whichever
     * content types the admin picked (post/recipe/question — events carry no view
     * count, so they're not an option here), within a configurable time window,
     * falling back to all-time if nothing was published in that window.
     */
    /**
     * $forceTypes overrides the widget's own saved post_types — used by pages
     * (e.g. the Blog hub) that must only ever show Posts regardless of how
     * this widget instance is configured elsewhere.
     */
    public function resolveTrendingNow(?array $forceTypes = null): \Illuminate\Support\Collection
    {
        $cfg = $this->config ?? [];
        $types = $forceTypes ?? array_values(array_intersect($cfg['post_types'] ?? ['post'], ['post', 'recipe', 'question']));
        if (empty($types)) {
            $types = ['post'];
        }
        $windowHours = max(1, (int) ($cfg['window_hours'] ?? 24));
        $limit = max(1, (int) ($cfg['limit'] ?? 5));

        $cacheKey = "widget_trending_now_{$this->id}_" . implode('-', $types);

        return Cache::remember($cacheKey, 300, function () use ($types, $windowHours, $limit) {
            $items = self::trendingItemsSince($types, now()->subHours($windowHours), $limit);
            if ($items->isEmpty()) {
                $items = self::trendingItemsSince($types, null, $limit);
            }

            return self::diversifyTrending($items, $limit);
        });
    }

    /**
     * A pure view-count sort lets whichever type naturally gets more traffic
     * (recipes, say) crowd every slot, so "Trending" stops actually being mixed
     * once the site has enough volume. The fix isn't user-facing tabs — it's a
     * quiet floor: each represented type's single best item is guaranteed a
     * slot (so a type present in the pool never gets shut out entirely), and
     * every other slot is still awarded by raw views, highest first. The final
     * list is then re-sorted by views, so it still reads as one honest ranking —
     * the floor only changes which items are eligible, not the display order.
     */
    private static function diversifyTrending(\Illuminate\Support\Collection $items, int $limit): \Illuminate\Support\Collection
    {
        $ranked = $items->sortByDesc('views')->values();

        $floor = $ranked->groupBy('type')->map(fn ($typeItems) => $typeItems->first())
            ->values()->sortByDesc('views')->take($limit);

        if ($floor->count() < $limit) {
            $floorKeys = $floor->map(fn ($i) => $i['type'] . '|' . $i['url'])->all();
            $rest = $ranked->reject(fn ($i) => in_array($i['type'] . '|' . $i['url'], $floorKeys, true));
            $floor = $floor->concat($rest->take($limit - $floor->count()));
        }

        return $floor->sortByDesc('views')->values();
    }

    private static function trendingItemsSince(array $types, $since, int $limit): \Illuminate\Support\Collection
    {
        $items = collect();

        if (in_array('post', $types)) {
            // Cached sitewide (not per-viewer) — public only.
            $q = Post::withoutBody()->published()->visibleTo(null);
            if ($since) {
                $q->where('published_at', '>=', $since);
            }
            $items = $items->merge($q->orderByDesc('view_count')->limit($limit)->get()->map(fn ($p) => [
                'type' => 'post', 'title' => $p->title, 'url' => '/posts/' . $p->slug,
                'views' => (int) $p->view_count, 'at' => $p->published_at,
            ]));
        }

        if (in_array('recipe', $types)) {
            $q = Recipe::published();
            if ($since) {
                $q->where('created_at', '>=', $since);
            }
            $items = $items->merge($q->orderByDesc('views_count')->limit($limit)->get()->map(fn ($r) => [
                'type' => 'recipe', 'title' => $r->title, 'url' => '/recipe/' . $r->slug,
                'views' => (int) $r->views_count, 'at' => $r->created_at,
            ]));
        }

        if (in_array('question', $types)) {
            $q = Question::where('status', '!=', 'pending')->where('is_private', false);
            if ($since) {
                $q->where('created_at', '>=', $since);
            }
            $items = $items->merge($q->orderByDesc('views_count')->limit($limit)->get()->map(fn ($qq) => [
                'type' => 'question', 'title' => $qq->title, 'url' => '/questions/' . $qq->slug,
                'views' => (int) $qq->views_count, 'at' => $qq->created_at,
            ]));
        }

        return $items;
    }

    /** Known social platforms for the social_proof widget: label, brand color, and an icon path. */
    public static function socialPlatformPresets(): array
    {
        return [
            'facebook'   => ['label' => 'Facebook',   'color' => '#1877F2', 'icon' => 'M18 2h-3a5 5 0 00-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 011-1h3z'],
            'twitter'    => ['label' => 'Twitter/X',  'color' => '#000000', 'icon' => 'M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-4.714-6.231-5.401 6.231H2.744l7.737-8.835L2.25 2.25H9.08l4.261 5.634 4.903-5.634zm-1.161 17.52h1.833L7.084 4.126H5.117z'],
            'instagram'  => ['label' => 'Instagram',  'color' => '#E1306C', 'icon' => 'M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z'],
            'youtube'    => ['label' => 'YouTube',    'color' => '#FF0000', 'icon' => 'M19.615 3.184c-3.604-.246-11.631-.245-15.23 0-3.897.266-4.356 2.62-4.385 8.816.029 6.185.484 8.549 4.385 8.816 3.6.245 11.626.246 15.23 0 3.897-.266 4.356-2.62 4.385-8.816-.029-6.185-.484-8.549-4.385-8.816zm-10.615 12.816v-8l8 3.993-8 4.007z'],
            'tiktok'     => ['label' => 'TikTok',     'color' => '#010101', 'icon' => 'M19.59 6.69a4.83 4.83 0 01-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 01-2.88 2.5 2.89 2.89 0 01-2.89-2.89 2.89 2.89 0 012.89-2.89c.28 0 .54.04.79.1V9.01a6.33 6.33 0 00-.79-.05 6.34 6.34 0 00-6.34 6.34 6.34 6.34 0 006.34 6.34 6.34 6.34 0 006.33-6.34V8.69a8.28 8.28 0 004.84 1.55V6.79a4.85 4.85 0 01-1.07-.1z'],
            'linkedin'   => ['label' => 'LinkedIn',   'color' => '#0A66C2', 'icon' => 'M16 8a6 6 0 016 6v7h-4v-7a2 2 0 00-2-2 2 2 0 00-2 2v7h-4v-7a6 6 0 016-6zM2 9h4v12H2z M4 6a2 2 0 100-4 2 2 0 000 4z'],
            'newsletter' => ['label' => 'Newsletter', 'color' => '#6B7280', 'icon' => 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
        ];
    }

    private const GENERIC_LINK_ICON = 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1';

    /**
     * Resolves this widget's social links: new widgets store {platform,url,followers}
     * rows directly in config.social_links; a widget saved before that existed falls
     * back to the flat social_* keys in site_settings.json (urls only, no follower
     * counts, exactly what it rendered before).
     */
    public function resolveSocialLinks(array $legacySettings = []): array
    {
        $cfg = $this->config ?? [];
        $links = $cfg['social_links'] ?? null;

        if ($links === null) {
            $links = collect(self::socialPlatformPresets())->keys()
                ->map(fn ($key) => ['platform' => $key, 'url' => $legacySettings['social_' . $key] ?? null, 'followers' => null])
                ->filter(fn ($l) => !empty($l['url']))
                ->values()->all();
        }

        $presets = self::socialPlatformPresets();

        return collect($links)
            ->filter(fn ($l) => !empty($l['url']))
            ->map(function ($l) use ($presets) {
                $preset = $presets[$l['platform']] ?? null;

                return [
                    'url'       => $l['url'],
                    'followers' => $l['followers'] ?? null,
                    'label'     => $preset['label'] ?? ($l['platform'] ? ucfirst($l['platform']) : 'Link'),
                    'color'     => $preset['color'] ?? '#6B7280',
                    'icon'      => $preset['icon'] ?? self::GENERIC_LINK_ICON,
                ];
            })
            ->values()->all();
    }

    /** The poll a Voting Poll widget shows: a chosen one, a random one, or the newest. Public polls only. */
    public function poll(array $data = []): ?\Illuminate\Database\Eloquent\Model
    {
        $open = fn () => Poll::with('options')->where('audience', 'public')
            ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()));

        return match ($this->config['poll_mode'] ?? 'latest') {
            'chosen' => Poll::with('options')->where('audience', 'public')->find($this->config['poll_id'] ?? 0),
            'random' => $open()->inRandomOrder()->first(),
            default => $data['voting_poll'] ?? $open()->latest()->first(),
        };
    }

    /** Pre-fetches whatever data the given widgets need, shared by every page that renders widgets. */
    public static function dataFor(\Illuminate\Support\Collection $widgets): array
    {
        $types = $widgets->pluck('type')->unique();
        $data = [];

        if ($types->contains('popular_posts')) {
            $limit = self::limitFor($widgets, 'popular_posts');
            // Cached sitewide (not per-viewer) — public only.
            $data['popular_posts'] = Cache::remember("widget_popular_posts_{$limit}", 600, fn () =>
                Post::withoutBody()->with(['author', 'category'])->published()
                    ->visibleTo(null)
                    ->orderByDesc('view_count')->limit($limit)->get());
        }
        if ($types->contains('popular_tags') || $types->contains('related_searches')) {
            $limit = max(self::limitFor($widgets, 'popular_tags'), self::limitFor($widgets, 'related_searches'));
            $data['popular_tags'] = Cache::remember("widget_popular_tags_{$limit}", 900, fn () =>
                Tag::withCount(['posts' => fn ($q) => $q->published()])
                    ->having('posts_count', '>', 0)->orderByDesc('posts_count')->limit($limit)->get());
        }
        if ($types->contains('recommended_posts')) {
            $limit = self::limitFor($widgets, 'recommended_posts');
            // Cached sitewide (not per-viewer) — public only.
            $data['recommended_posts'] = Cache::remember("widget_recommended_posts_{$limit}", 600, fn () =>
                Post::withoutBody()->with(['author', 'category'])->published()
                    ->visibleTo(null)
                    ->latest('published_at')->limit($limit)->get());
        }
        if ($types->contains('voting_poll')) {
            $data['voting_poll'] = Cache::remember('widget_voting_poll', 300, fn () =>
                Poll::with('options')->where('audience', 'public')->latest()->first());
        }
        if ($types->contains('follow_us') || $types->contains('about_us') || $types->contains('social_proof')) {
            $path = storage_path('app/site_settings.json');
            $data['settings'] = File::exists($path) ? (json_decode(File::get($path), true) ?? []) : [];
        }
        if ($types->contains('comment_highlights')) {
            $limit = self::limitFor($widgets, 'comment_highlights');
            // Cached sitewide — a comment on a friends-only/only-me post must not surface here
            // (it would leak that post's title/slug to every visitor via this widget).
            $data['comment_highlights'] = Cache::remember("widget_comment_highlights_{$limit}", 300, fn () =>
                Comment::with(['post:id,slug,title', 'author:id,name,username'])
                    ->approved()
                    ->whereNotNull('body')
                    ->where('body', '!=', '')
                    ->whereHas('post', fn ($q) => $q->visibleTo(null))
                    ->latest()
                    ->limit($limit)
                    ->get());
        }

        return $data;
    }
}
