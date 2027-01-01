<?php

namespace App\Domains\Samaj\Services;

/**
 * A shared time-decayed "hot" score so every engagement-ranked list in a Samaj ages the
 * same way, instead of each feature inventing its own formula. Borrowed from Hacker News's
 * ranking approach (raw score divided by (age_in_hours + 2)^gravity) rather than Reddit's
 * log-based "hot" formula — simpler to express as one SQL expression, and gravity=1.5 decays
 * gently enough that a well-engaged post/resource still has a day or two of visibility
 * instead of dropping off within hours. Without this, a flat "ORDER BY engagement DESC" (the
 * Wall's old "Most relevant" sort, and the Resource directory's vouch-count sort) lets an old
 * high-engagement item outrank everything forever.
 */
class EngagementRanking
{
    private const GRAVITY = 1.5;

    /**
     * A raw SQL expression computing the decayed score, for use in orderByRaw(). $scoreExpr
     * is itself a raw SQL expression for the engagement count (e.g. "likes_count +
     * comments_count", or a withCount() alias like "vouches_count").
     *
     * Age is clamped to >= 0 with GREATEST(): app.timezone is set to Asia/Kathmandu while
     * MySQL's own NOW() runs in UTC, so a just-created row's created_at can read as a few
     * hours ahead of NOW() here — TIMESTAMPDIFF would go negative and POWER(negative, 1.5)
     * is undefined in MySQL ("DOUBLE value out of range"). Clamping avoids depending on the
     * two clocks agreeing, whatever causes the gap.
     */
    public static function decayedScoreSql(string $scoreExpr, string $createdAtColumn = 'created_at'): string
    {
        $gravity = self::GRAVITY;

        return "($scoreExpr) / POWER(GREATEST(TIMESTAMPDIFF(HOUR, $createdAtColumn, NOW()), 0) + 2, $gravity)";
    }
}
