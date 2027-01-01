<?php

namespace App\Services;

/** One admin setting. $default is how the site behaved before the setting was ever saved. */
class SiteOption
{
    public static function get(string $key, mixed $default = null): mixed
    {
        return app(SiteSettingsService::class)->get()[$key] ?? $default;
    }

    public static function on(string $key, bool $default = true): bool
    {
        return (bool) self::get($key, $default);
    }

    /** A saved count kept inside sensible bounds, otherwise the default. */
    public static function limit(string $key, int $default, int $max = 100): int
    {
        $value = (int) self::get($key, $default);

        return $value > 0 ? min($value, $max) : $default;
    }

    /** Admin > Security > "Links in posts", applied to already-cleaned body HTML. */
    public static function postLinks(string $html): string
    {
        $rule = self::get('security', [])['post_links'] ?? 'allow';

        return match ($rule) {
            'remove'   => preg_replace('#</?a\b[^>]*>#i', '', $html),
            'nofollow' => preg_replace('#<a\b(?![^>]*\srel=)#i', '<a rel="nofollow ugc"', $html),
            'blank'    => preg_replace('#<a\b(?![^>]*\starget=)#i', '<a target="_blank" rel="noopener"', $html),
            default    => $html,
        };
    }
}
