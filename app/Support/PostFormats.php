<?php

namespace App\Support;

use App\Services\SiteSettingsService;

/**
 * The post format switches on Admin > Content settings > Post Formats.
 * A switched-off format is hidden from the create menu and refused on its own
 * create page and save, in the website and the app API. Article is always on.
 */
class PostFormats
{
    public static function on(string $format): bool
    {
        if ($format === 'article') {
            return true;
        }
        $enabled = app(SiteSettingsService::class)->get()['formats_enabled'] ?? null;

        return !is_array($enabled) || !empty($enabled[$format]);
    }

    /** Stops a request for a switched-off format with a 403 that says why. */
    public static function require(string $format): void
    {
        abort_unless(self::on($format), 403, 'This kind of post is turned off.');
    }
}
