<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The old `tags` JSON column (unused since recipe_tag took over) shadows the
 * Recipe model's tags() relationship: Eloquent returns a real column's raw
 * value before it ever calls a same-named relationship method, so
 * $recipe->tags was always null instead of the tag collection. `steps` is
 * likewise dead, replaced by the `body` column. Dropping both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            if (Schema::hasColumn('recipes', 'tags')) {
                $table->dropColumn('tags');
            }
            if (Schema::hasColumn('recipes', 'steps')) {
                $table->dropColumn('steps');
            }
        });
    }

    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->json('tags')->nullable();
            $table->json('steps')->nullable();
        });
    }
};
