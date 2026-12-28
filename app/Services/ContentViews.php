<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Dedupes repeat page views within a short window, so a refresh-spammed post/question
 * doesn't inflate its own view_count/views_count, and "trending" doesn't just reward
 * whichever item is old enough to have accumulated the most raw views.
 */
class ContentViews
{
    public const DEDUP_MINUTES = 30;

    /** True (and logs the view) if this is a new view within the dedup window; false if it's a repeat. */
    public static function record(string $type, int $id, Request $request): bool
    {
        $viewerKey = self::viewerKey($request);

        $seenRecently = DB::table('content_views')
            ->where('viewable_type', $type)
            ->where('viewable_id', $id)
            ->where('viewer_key', $viewerKey)
            ->where('created_at', '>=', now()->subMinutes(self::DEDUP_MINUTES))
            ->exists();

        if ($seenRecently) {
            return false;
        }

        DB::table('content_views')->insert([
            'viewable_type' => $type,
            'viewable_id'   => $id,
            'viewer_key'    => $viewerKey,
            'created_at'    => now(),
        ]);

        return true;
    }

    /** Distinct-viewer count for one item within the last $days (used for windowed trending). */
    public static function windowCount(string $type, int $id, int $days): int
    {
        return DB::table('content_views')
            ->where('viewable_type', $type)
            ->where('viewable_id', $id)
            ->where('created_at', '>=', now()->subDays($days))
            ->count();
    }

    private static function viewerKey(Request $request): string
    {
        if ($userId = $request->user()?->id) {
            return "user:{$userId}";
        }

        return 'guest:' . hash('sha256', $request->ip() . '|' . (string) $request->userAgent());
    }
}
