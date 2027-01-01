<?php

namespace App\Domains\Samaj\Services;

use App\Domains\Samaj\Models\Samaj;
use App\Models\UserEngagement\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Most helpful this month" — a per-Samaj, rolling 30-day ranking shown on the About card,
 * separate from the site-wide Badges system (see BadgeService::METRICS['samaj_helpfulness'],
 * which counts the same two actions all-time for a badge an admin can configure — badges
 * there are cumulative/lifetime by design, so this month-window ranking lives here instead
 * of being bolted onto that generic rule engine). Counts two concrete, visible ways a
 * member helps others in this Samaj: responding to a mutual-aid "need" post, and having a
 * resource-directory submission approved.
 */
class SamajHelpfulness
{
    public static function topForMonth(Samaj $samaj, int $limit = 3): Collection
    {
        $since = now()->subDays(30);

        $responseCounts = DB::table('samaj_aid_responses')
            ->join('samaj_aid_posts', 'samaj_aid_posts.id', '=', 'samaj_aid_responses.aid_post_id')
            ->where('samaj_aid_posts.samaj_id', $samaj->id)
            ->where('samaj_aid_responses.created_at', '>=', $since)
            ->selectRaw('samaj_aid_responses.user_id, count(*) as cnt')
            ->groupBy('samaj_aid_responses.user_id')
            ->pluck('cnt', 'user_id');

        $resourceCounts = DB::table('samaj_resources')
            ->where('samaj_id', $samaj->id)
            ->where('status', 'approved')
            ->where('updated_at', '>=', $since)
            ->selectRaw('submitted_by_id as user_id, count(*) as cnt')
            ->groupBy('submitted_by_id')
            ->pluck('cnt', 'user_id');

        $totals = collect();
        foreach ($responseCounts as $userId => $cnt) {
            $totals[$userId] = ($totals[$userId] ?? 0) + $cnt;
        }
        foreach ($resourceCounts as $userId => $cnt) {
            $totals[$userId] = ($totals[$userId] ?? 0) + $cnt;
        }

        if ($totals->isEmpty()) {
            return collect();
        }

        $topIds = $totals->sortDesc()->take($limit);
        $users = User::whereIn('id', $topIds->keys())->get()->keyBy('id');

        return $topIds->map(fn ($count, $userId) => [
            'user'  => $users->get($userId),
            'count' => $count,
        ])->filter(fn ($row) => $row['user'])->values();
    }
}
