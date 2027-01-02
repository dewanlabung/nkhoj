<?php

use App\Services\SiteSettingsService;
use Illuminate\Database\Migrations\Migration;

/**
 * Moves every saved AI key into the one encrypted store of Settings > AI (`ai_keys`):
 * the Gemini key from AI content, the AI Spam Guard provider keys, and a key saved in
 * the old AI card of Content settings that nothing read. Nothing breaks if this has
 * not run yet: AiKeys still reads the old places.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing') || !file_exists(storage_path('app/site_settings.json'))) {
            return;
        }

        $settings = app(SiteSettingsService::class);
        $s = $settings->get();
        $keys = $s['ai_keys'] ?? [];
        $put = function (string $provider, ?string $key) use (&$keys): bool {
            $key = trim((string) $key);
            if ($key === '' || !empty($keys[$provider])) {
                return false;
            }
            $keys[$provider] = encrypt($key);
            return true;
        };

        if ($put('gemini', $s['gemini_api_key'] ?? null) || !empty($keys['gemini'])) {
            unset($s['gemini_api_key']);
        }

        foreach ($s['spam_guard']['providers'] ?? [] as $provider => $config) {
            if (empty($config['api_key'])) {
                continue;
            }
            try {
                $plain = decrypt($config['api_key']);
            } catch (\Throwable) {
                continue;
            }
            $same = false;
            try {
                $same = isset($keys[$provider]) && decrypt($keys[$provider]) === $plain;
            } catch (\Throwable) {
            }
            if ($put($provider, $plain) || $same) {
                $s['spam_guard']['providers'][$provider]['api_key'] = null;
            }
        }

        $old = ($s['ai_provider'] ?? 'gemini') === 'chatgpt' ? 'openai' : 'gemini';
        $put($old, $s['ai_api_key'] ?? null);
        unset($s['ai_enabled'], $s['ai_provider'], $s['ai_api_key'], $s['ai_model'], $s['ai_model_chatgpt']);

        $s['ai_keys'] = $keys;
        $settings->save($s);
    }

    public function down(): void
    {
        if (app()->environment('testing') || !file_exists(storage_path('app/site_settings.json'))) {
            return;
        }

        $settings = app(SiteSettingsService::class);
        $s = $settings->get();
        if (empty($s['gemini_api_key']) && !empty($s['ai_keys']['gemini'])) {
            try {
                $s['gemini_api_key'] = decrypt($s['ai_keys']['gemini']);
                $settings->save($s);
            } catch (\Throwable) {
            }
        }
    }
};
