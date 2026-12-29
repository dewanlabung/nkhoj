<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Automatic topic tile widgets (such as "Learn More") were listing topics in menu order, empty ones included. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('widgets')->where('type', 'category_grid')->get() as $widget) {
            $config = json_decode((string) $widget->config, true) ?: [];
            if (($config['tile_source'] ?? 'manual') === 'topics') {
                DB::table('widgets')->where('id', $widget->id)->update(['config' => json_encode(['sort_mode' => 'trending'] + $config)]);
            }
        }
        foreach (['widgets_sidebar', 'widgets_home_top', 'widgets_home_bottom', 'widget_topic_trending_7d', 'blog_your_topics'] as $key) {
            Cache::forget($key);
        }
    }

    public function down(): void
    {
    }
};
