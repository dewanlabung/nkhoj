<?php

namespace App\Domains\Samaj\Services;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajChapter;

/**
 * Catches near-duplicate chapter names before they fragment a city into two dead chapters
 * ("Ansan" vs "Ansan-si") — an exact match is already rejected outright by storeChapter();
 * this is for the close-but-not-identical case, which exact matching can't catch. Compares
 * on a normalized form (lowercased, common Korean administrative suffixes stripped) with
 * Levenshtein distance, not a full NLP similarity library — chapter names are short
 * (max 80 chars) and this only needs to catch typos/variants, not general fuzzy search.
 */
class ChapterNameSimilarity
{
    private const MAX_DISTANCE = 2;

    /**
     * Strip common Korean administrative suffixes so "Ansan" and "Ansan-si" normalize the
     * same. Public so SamajRecommendations can reuse it for "you're in a chapter in the
     * same city" matching across Samaj, without a second copy of this normalization.
     */
    public static function normalize(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = preg_replace('/(-si|-gu|-dong|-eup|-myeon|시|구|동|읍|면)$/u', '', $name);

        return trim($name);
    }

    /**
     * Returns the closest existing chapter in this Samaj within MAX_DISTANCE edits of
     * $name (after normalizing), or null if none is close enough to warn about. An exact
     * normalized match (distance 0) is still returned here — storeChapter() checks the raw
     * name for an exact duplicate separately, so this only ever gets asked about names that
     * differ somehow, but the caller shouldn't assume distance > 0.
     */
    public static function closestMatch(Samaj $samaj, string $name): ?SamajChapter
    {
        $normalizedNew = self::normalize($name);
        if ($normalizedNew === '') {
            return null;
        }

        $closest = null;
        $closestDistance = self::MAX_DISTANCE + 1;

        foreach ($samaj->chapters()->get(['id', 'name', 'samaj_id']) as $chapter) {
            $distance = levenshtein($normalizedNew, self::normalize($chapter->name));
            if ($distance < $closestDistance) {
                $closest = $chapter;
                $closestDistance = $distance;
            }
        }

        return $closestDistance <= self::MAX_DISTANCE ? $closest : null;
    }
}
