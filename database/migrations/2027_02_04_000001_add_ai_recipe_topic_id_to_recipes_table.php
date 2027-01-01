<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks which recipes came from ai:generate-recipes (and which topic), so the admin
 * "AI Draft Recipes" review list can filter on this instead of bare is_published=false,
 * which would also catch a human recipe an admin unpublished for moderation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->foreignId('ai_recipe_topic_id')->nullable()->after('category_id')
                ->constrained('ai_recipe_topics')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ai_recipe_topic_id');
        });
    }
};
