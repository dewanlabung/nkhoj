<?php

namespace App\Services;

use App\Models\Blog\Tag;
use Illuminate\Support\Facades\DB;

/** How often tags are used on published content, now compared with the period before. */
class TagAnalytics
{
    /** module => [pivot table, its key, date column, published condition] */
    private const SOURCES = [
        'posts'     => ['post_tag', 'post_id', 'published_at', ['status', 'published']],
        'events'    => ['event_tag', 'event_id', 'created_at', ['is_published', 1]],
        'reels'     => ['reel_tag', 'reel_id', 'created_at', ['is_published', 1]],
        'questions' => ['question_tag', 'question_id', 'created_at', ['is_private', 0]],
        'recipes'   => ['recipe_tag', 'recipe_id', 'created_at', ['is_published', 1]],
    ];

    /** One row per time a tag was put on published content: tag_id, used_at. */
    private function usage()
    {
        $union = null;
        foreach (self::SOURCES as $table => [$pivot, $key, $date, [$column, $value]]) {
            $query = DB::table($pivot)
                ->join($table, "$table.id", '=', "$pivot.$key")
                ->where("$table.$column", $value)
                ->when($table === 'posts', fn ($q) => $q->whereNull('posts.deleted_at'))
                ->select("$pivot.tag_id", "$table.$date as used_at");
            $union = $union ? $union->unionAll($query) : $query;
        }

        return DB::query()->fromSub($union, 'usage_rows');
    }

    /** All-time uses of every tag that has any: [tag_id => count]. */
    public function totals()
    {
        return $this->usage()->selectRaw('tag_id, count(*) as total')->groupBy('tag_id')->pluck('total', 'tag_id');
    }

    public function report(int $days): array
    {
        $start  = now()->startOfDay()->subDays($days - 1);
        $before = $start->copy()->subDays($days);

        $rows = $this->usage()
            ->where('used_at', '>=', $before)->where('used_at', '<=', now())
            ->selectRaw('tag_id, DATE(used_at) as day, count(*) as total')
            ->groupBy('tag_id', 'day')->get();

        [$current, $previous] = $rows->partition(fn ($r) => $r->day >= $start->toDateString());
        $now  = $current->groupBy('tag_id')->map->sum('total');
        $then = $previous->groupBy('tag_id')->map->sum('total');

        $byDay = $current->groupBy('day')->map->sum('total');
        $daily = [];
        for ($d = $start->copy(); $d <= now(); $d->addDay()) {
            $daily[$d->format('j M')] = (int) ($byDay[$d->toDateString()] ?? 0);
        }

        // Most used first; on a tie, the one that grew the most.
        $ids = $now->keys()->sortByDesc(fn ($id) => [$now[$id], $now[$id] - ($then[$id] ?? 0)])->take(8)->values();
        $tags = Tag::whereIn('id', $ids)->get()->keyBy('id');

        return [
            'days'     => $days,
            'uses'     => (int) $now->sum(),
            'uses_before' => (int) $then->sum(),
            'active'   => $now->count(),
            'active_before' => $then->count(),
            'follows'  => DB::table('tag_follows')->where('created_at', '>=', $start)->count(),
            'follows_before' => DB::table('tag_follows')->where('created_at', '>=', $before)->where('created_at', '<', $start)->count(),
            'daily'    => $daily,
            'top'      => $ids->filter(fn ($id) => $tags->has($id))->map(fn ($id) => [
                'tag' => $tags[$id], 'now' => (int) $now[$id], 'before' => (int) ($then[$id] ?? 0),
            ]),
        ];
    }
}
