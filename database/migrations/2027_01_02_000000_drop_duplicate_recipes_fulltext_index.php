<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * 2026_09_10_000001 and 2026_12_30_100001 each added a FULLTEXT index over the same
     * (title, description) columns on recipes, under different names. MySQL only ever uses
     * one, so the other is pure overhead on every recipe insert/update. Keep the newer name
     * (ft_recipes_title_description, the one later code might reasonably assume exists) and
     * drop the older duplicate.
     */
    public function up(): void
    {
        $exists = collect(DB::select("SHOW INDEX FROM recipes WHERE Key_name = 'ft_recipes_title_desc'"))->isNotEmpty();
        if ($exists) {
            DB::statement('ALTER TABLE recipes DROP INDEX ft_recipes_title_desc');
        }
    }

    public function down(): void
    {
        $exists = collect(DB::select("SHOW INDEX FROM recipes WHERE Key_name = 'ft_recipes_title_desc'"))->isNotEmpty();
        if (!$exists) {
            DB::statement('ALTER TABLE recipes ADD FULLTEXT INDEX ft_recipes_title_desc (title, description)');
        }
    }
};
