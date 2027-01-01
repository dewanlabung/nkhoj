<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The owner wants AI articles mostly in Nepali: topics set to "both" (an English
 * article plus a Nepali one each run) now write Nepali only. Topics set to English
 * only are left alone, and the language can still be changed per topic.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_post_topics')) {
            DB::table('ai_post_topics')->where('language', 'both')->update(['language' => 'ne', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Not reversible: which topics were "both" before is not recorded.
    }
};
