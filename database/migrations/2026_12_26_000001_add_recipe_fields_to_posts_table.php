<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('recipe_cuisine_type', 100)->nullable();
            $table->string('recipe_meal_type', 50)->nullable();
            $table->string('recipe_difficulty', 20)->nullable();
            $table->string('recipe_prep_time', 50)->nullable();
            $table->string('recipe_cook_time', 50)->nullable();
            $table->string('recipe_servings', 50)->nullable();
            $table->json('recipe_ingredients')->nullable();
            $table->text('recipe_notes')->nullable();
            $table->decimal('recipe_rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('recipe_ratings_count')->default(0);
        });

        Schema::create('post_recipe_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->tinyInteger('rating');
            $table->text('review')->nullable();
            $table->timestamps();
            $table->unique(['post_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_recipe_ratings');
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn([
                'recipe_cuisine_type', 'recipe_meal_type', 'recipe_difficulty',
                'recipe_prep_time', 'recipe_cook_time', 'recipe_servings',
                'recipe_ingredients', 'recipe_notes', 'recipe_rating_avg', 'recipe_ratings_count',
            ]);
        });
    }
};
