<?php

namespace App\Services;

/**
 * The one store of AI API keys, set in Admin > Settings > AI and shared by every
 * feature: AI content (posts, recipes, questions, thumbnails, comment replies),
 * the visa and government tools, and AI Spam Guard.
 *
 * Keys are kept encrypted under `ai_keys.{provider}` in the site settings.
 * Keys saved before this store existed (`gemini_api_key`, or a Spam Guard
 * provider key) are still read until the migration moves them here.
 */
class AiKeys
{
    public static function get(string $provider): ?string
    {
        $s = app(SiteSettingsService::class)->get();

        if ($key = self::decrypt($s['ai_keys'][$provider] ?? null)) {
            return $key;
        }
        if ($provider === 'gemini' && filled($s['gemini_api_key'] ?? null)) {
            return trim($s['gemini_api_key']);
        }
        if ($key = self::decrypt($s['spam_guard']['providers'][$provider]['api_key'] ?? null)) {
            return $key;
        }
        if ($provider === 'gemini' && filled($env = env('GEMINI_API_KEY'))) {
            return $env;
        }

        return null;
    }

    public static function has(string $provider): bool
    {
        return self::get($provider) !== null;
    }

    /** Saves a key, or removes it with null. Older copies are cleared so a removed key stays removed. */
    public static function set(string $provider, ?string $key): void
    {
        $settings = app(SiteSettingsService::class);
        $s = $settings->get();

        $key = $key === null ? null : trim($key);
        $s['ai_keys'][$provider] = filled($key) ? encrypt($key) : null;

        if ($provider === 'gemini') {
            unset($s['gemini_api_key']);
        }
        if (isset($s['spam_guard']['providers'][$provider])) {
            $s['spam_guard']['providers'][$provider]['api_key'] = null;
        }

        $settings->save($s);
    }

    private static function decrypt(?string $value): ?string
    {
        if (!filled($value)) {
            return null;
        }
        try {
            $key = trim((string) decrypt($value));
        } catch (\Throwable) {
            return null;
        }

        return $key !== '' ? $key : null;
    }
}
