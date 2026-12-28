<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Switches on the three Ministry of Employment and Labor feeds, at the owner's request.
 * The scheduler then tests them by collecting. Notices go to the admin list only.
 * A source the admin has already tested, collected or removed is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sources = DB::table('information_sources')->where('key', 'like', 'moel\_%')->where('adapter', 'rss')
            ->whereNotNull('endpoint_url')->whereNull('deleted_at')->whereNull('last_checked_at')->where('enabled', false)->get();

        foreach ($sources as $source) {
            DB::table('information_sources')->where('id', $source->id)->update(['enabled' => true, 'updated_at' => now()]);
            DB::table('gov_activity_logs')->insert([
                'action' => 'enabled', 'source_id' => $source->id, 'source_name' => $source->name_en ?: $source->name_ko, 'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('information_sources')->where('key', 'like', 'moel\_%')->update(['enabled' => false]);
    }
};
