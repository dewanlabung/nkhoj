<?php

namespace App\Support;

use App\Services\SiteSettingsService;

/** The switches for members' pages, set in Admin → Pages. */
class PageSettings
{
    public const SORTS = ['popular' => 'Most followed', 'newest' => 'Newest', 'rating' => 'Top rated', 'name' => 'Name A–Z'];

    public static function all(): array
    {
        $saved = app(SiteSettingsService::class)->get()['pages_module'] ?? [];

        return $saved + [
            'messages'       => true,
            'reviews'        => true,
            'review_changes' => true,
            'country_filter' => true,
            'default_sort'   => 'popular',
            'per_page'       => 24,
        ];
    }

    public static function save(array $values): void
    {
        app(SiteSettingsService::class)->merge(['pages_module' => $values]);
    }

    /** Apply a sort chosen by the visitor, falling back to the admin's default. */
    public static function sort($query, ?string $sort): string
    {
        $sort = isset(self::SORTS[$sort]) ? $sort : self::all()['default_sort'];

        match ($sort) {
            'newest' => $query->orderByDesc('created_at'),
            'rating' => $query->orderByDesc('rating_avg')->orderByDesc('reviews_count'),
            'name'   => $query->orderBy('name'),
            default  => $query->orderByDesc('followers_count'),
        };
        $query->orderByDesc('id');

        return $sort;
    }
}
