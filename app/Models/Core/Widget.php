<?php

namespace App\Models\Core;

use App\Domains\Blog\Models\Category;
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

    /**
     * Content-activity score per Topic (category_id), used to sort category_grid
     * tiles when a widget is set to "Trending" rather than a fixed manual order.
     * Short-lived cache so the ranking actually reshuffles over time instead of
     * staying frozen at whatever was trending when it was first computed.
     */
    public static function topicTrendingScores(int $days = 7): array
    {
        return Cache::remember("widget_topic_trending_{$days}d", 900, function () use ($days) {
            $since = now()->subDays($days);

            return Category::query()
                ->withCount([
                    'posts'     => fn ($q) => $q->where('created_at', '>=', $since),
                    'questions' => fn ($q) => $q->where('created_at', '>=', $since),
                    'events'    => fn ($q) => $q->where('created_at', '>=', $since),
                    'recipes'   => fn ($q) => $q->where('created_at', '>=', $since),
                ])
                ->get(['id'])
                ->mapWithKeys(fn ($c) => [
                    $c->id => $c->posts_count + $c->questions_count + $c->events_count + $c->recipes_count,
                ])
                ->all();
        });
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
            $tiles = array_merge($pinned, $rest);
        }

        $tiles = array_slice($tiles, 0, $limit);

        return array_map(function ($tile) use ($presets) {
            $preset = $presets[$tile['color_key'] ?? null] ?? null;

            return [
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
     */
    public const LIST_WIDGET_DEFAULTS = [
        'popular_posts'      => 5,
        'popular_tags'       => 15,
        'recommended_posts'  => 5,
        'trending_now'       => 5,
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

    /** Pre-fetches whatever data the given widgets need, shared by every page that renders widgets. */
    public static function dataFor(\Illuminate\Support\Collection $widgets): array
    {
        $types = $widgets->pluck('type')->unique();
        $data = [];

        if ($types->contains('popular_posts')) {
            $limit = self::limitFor($widgets, 'popular_posts');
            $data['popular_posts'] = Cache::remember("widget_popular_posts_{$limit}", 600, fn () =>
                Post::withoutBody()->with(['author', 'category'])->published()->orderByDesc('view_count')->limit($limit)->get());
        }
        if ($types->contains('popular_tags') || $types->contains('related_searches')) {
            $limit = max(self::limitFor($widgets, 'popular_tags'), self::limitFor($widgets, 'related_searches'));
            $data['popular_tags'] = Cache::remember("widget_popular_tags_{$limit}", 900, fn () =>
                Tag::withCount(['posts' => fn ($q) => $q->published()])
                    ->having('posts_count', '>', 0)->orderByDesc('posts_count')->limit($limit)->get());
        }
        if ($types->contains('recommended_posts')) {
            $limit = self::limitFor($widgets, 'recommended_posts');
            $data['recommended_posts'] = Cache::remember("widget_recommended_posts_{$limit}", 600, fn () =>
                Post::withoutBody()->with(['author', 'category'])->published()->latest('published_at')->limit($limit)->get());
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
            $limit = self::limitFor($widgets, 'trending_now');
            $data['trending_now'] = Cache::remember("widget_trending_now_{$limit}", 300, fn () =>
                Post::withoutBody()->with(['author', 'category'])
                    ->published()
                    ->where('published_at', '>=', now()->subHours(24))
                    ->orderByDesc('view_count')
                    ->limit($limit)
                    ->get()
                    ->whenEmpty(fn () => Post::withoutBody()->with(['author', 'category'])->published()->orderByDesc('view_count')->limit($limit)->get()));
        }
        if ($types->contains('comment_highlights')) {
            $limit = self::limitFor($widgets, 'comment_highlights');
            $data['comment_highlights'] = Cache::remember("widget_comment_highlights_{$limit}", 300, fn () =>
                Comment::with(['post:id,slug,title', 'author:id,name,username'])
                    ->approved()
                    ->whereNotNull('body')
                    ->where('body', '!=', '')
                    ->latest()
                    ->limit($limit)
                    ->get());
        }

        return $data;
    }
}
