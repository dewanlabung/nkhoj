<?php

namespace App\Domains\Samaj\Services;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajAdmin;
use App\Domains\Samaj\Models\SamajChapter;
use App\Domains\Samaj\Models\SamajMember;
use App\Models\UserEngagement\User;
use Illuminate\Support\Collection;

/**
 * "Samaj Discover": a ranked recommendation list on the /samaj hub, next to the existing
 * plain-text search. Borrowed from Facebook Groups' "Suggested for You" (topic affinity +
 * mutual members), adapted with a third, NKHOJ-specific signal: sharing a chapter's city
 * with a Samaj you're not in yet matters more here than generic "mutual friends" does for a
 * diaspora community organized around where people actually live in Korea.
 *
 * Scoring (a simple weighted sum, not a learned model — the member counts here don't
 * justify more than that yet):
 *   +3  same topic/category as a Samaj you already belong to
 *   +1 per mutual approved member, capped at 5 (so one very-connected Samaj can't crowd out every other signal)
 *   +2  it has a chapter in the same city as a chapter you're already in, anywhere
 */
class SamajRecommendations
{
    private const CANDIDATE_POOL = 60;
    private const MUTUAL_MEMBER_CAP = 5;

    public static function forUser(User $user, int $limit = 6): Collection
    {
        $myMemberships = SamajMember::where('user_id', $user->id)->where('status', 'approved')->pluck('samaj_id');
        $myAdminSamajIds = SamajAdmin::where('user_id', $user->id)->pluck('samaj_id');
        $myIds = $myMemberships->merge($myAdminSamajIds)->unique();

        $myTopicIds = Samaj::whereIn('id', $myIds)->pluck('category_id')->filter()->unique();

        $myChapterCities = SamajChapter::whereHas('members', fn ($q) => $q->where('user_id', $user->id))
            ->get(['name'])
            ->map(fn ($c) => ChapterNameSimilarity::normalize($c->name))
            ->filter()
            ->unique();

        $coMemberIds = SamajMember::whereIn('samaj_id', $myIds)
            ->where('status', 'approved')
            ->where('user_id', '!=', $user->id)
            ->limit(500)
            ->pluck('user_id')
            ->unique();

        // Exclude Samaj the user created, already belongs to, or already has any
        // membership row for (pending/invited — those already surface on their own tabs).
        $alreadyInvolvedIds = Samaj::where('created_by_id', $user->id)->pluck('id')
            ->merge($myIds)
            ->merge(SamajMember::where('user_id', $user->id)->pluck('samaj_id'))
            ->unique();

        $candidates = Samaj::visibleTo($user)
            ->whereNotIn('id', $alreadyInvolvedIds)
            ->with('topic')
            ->orderByDesc('members_count')
            ->limit(self::CANDIDATE_POOL)
            ->get(['id', 'uuid', 'slug', 'name', 'description', 'category_id', 'members_count', 'cover_url', 'privacy']);

        if ($candidates->isEmpty()) {
            return collect();
        }

        $candidateIds = $candidates->pluck('id');

        $mutualCounts = $coMemberIds->isEmpty() ? collect() : SamajMember::whereIn('samaj_id', $candidateIds)
            ->whereIn('user_id', $coMemberIds)
            ->where('status', 'approved')
            ->selectRaw('samaj_id, count(*) as cnt')
            ->groupBy('samaj_id')
            ->pluck('cnt', 'samaj_id');

        $candidateChapterCities = SamajChapter::whereIn('samaj_id', $candidateIds)
            ->get(['samaj_id', 'name'])
            ->groupBy('samaj_id')
            ->map(fn ($chapters) => $chapters->map(fn ($c) => ChapterNameSimilarity::normalize($c->name)));

        return $candidates
            ->map(function (Samaj $samaj) use ($myTopicIds, $mutualCounts, $candidateChapterCities, $myChapterCities) {
                $score = 0;
                if ($samaj->category_id && $myTopicIds->contains($samaj->category_id)) {
                    $score += 3;
                }
                $score += min($mutualCounts->get($samaj->id, 0), self::MUTUAL_MEMBER_CAP);
                if ($myChapterCities->isNotEmpty() && $candidateChapterCities->get($samaj->id, collect())->intersect($myChapterCities)->isNotEmpty()) {
                    $score += 2;
                }

                $samaj->recommendation_score = $score;

                return $samaj;
            })
            ->filter(fn (Samaj $samaj) => $samaj->recommendation_score > 0)
            ->sortByDesc(fn (Samaj $samaj) => $samaj->recommendation_score * 1000000 + $samaj->members_count)
            ->take($limit)
            ->values();
    }
}
