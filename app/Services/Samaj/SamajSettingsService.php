<?php

namespace App\Services\Samaj;

use App\Services\SiteSettingsService;

/**
 * Site-wide defaults for new Samaj, editable at Admin → Samaj → Advanced settings.
 * Each Samaj's own admin can still override every one of these for their own Samaj
 * at creation and later in Settings — these are only what a brand-new Samaj starts
 * with. Stored the same way AI Spam Guard stores its settings: a namespaced key
 * inside SiteSettingsService's JSON blob, not its own table.
 */
class SamajSettingsService
{
    public function defaults(): array
    {
        $stored = app(SiteSettingsService::class)->get()['samaj'] ?? [];

        return $stored + [
            'default_module_qna'                 => true,
            'default_module_articles'            => true,
            'default_module_timeline'            => true,
            'default_module_proposals'           => true,
            'default_module_events'               => false,
            'default_module_aid'                  => false,
            'default_module_resources'            => false,
            'default_module_chapters'             => false,
            'default_member_post_limit_per_day'  => 3,
        ];
    }

    public function save(array $settings): void
    {
        $current = $this->defaults();
        app(SiteSettingsService::class)->merge(['samaj' => array_merge($current, $settings)]);
    }
}
