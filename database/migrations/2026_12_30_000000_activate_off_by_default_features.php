<?php

use App\Models\Core\Badge;
use App\Services\SiteSettingsService;
use Illuminate\Database\Migrations\Migration;

// The owner asked for these to be switched on. Runs once; each can be switched off again in Admin.
return new class extends Migration {
    public function up(): void
    {
        foreach (config('badges.starter') as $i => $badge) {
            $row = Badge::firstOrCreate(['name' => $badge['name']], $badge + ['is_active' => true, 'sort_order' => $i + 1]);
            if (!$row->is_active) {
                $row->update(['is_active' => true]);
            }
        }

        $service = app(SiteSettingsService::class);
        $settings = $service->get();

        $service->merge([
            'premium_enabled' => true,
            'security' => array_merge($settings['security'] ?? [], ['security_headers_enabled' => true]),
            'topics'   => array_merge($settings['topics'] ?? [], ['file_old_posts' => true]),
        ]);
    }

    public function down(): void
    {
        // Settings the owner may since have changed are left alone.
    }
};
