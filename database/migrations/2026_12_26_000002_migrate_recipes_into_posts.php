<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * One-way data copy: the dedicated `recipes` module is retired in favour of
 * Post with post_format='recipe'. Old rows are copied forward; `recipes`,
 * `recipe_likes` and `recipe_ratings` are left in place, untouched, so
 * nothing is lost if anything here needs to be checked against them later.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('recipes')) {
            return;
        }

        $postIdByRecipeId = [];

        foreach (DB::table('recipes')->get() as $recipe) {
            $slug = $recipe->slug;
            if (DB::table('posts')->where('slug', $slug)->exists()) {
                $base = $slug;
                for ($i = 1; DB::table('posts')->where('slug', $slug)->exists(); $i++) {
                    $slug = "{$base}-{$i}";
                }
            }

            $steps = json_decode($recipe->steps ?? 'null', true) ?: [];
            $body = [];
            if (!empty($recipe->description)) {
                $body[] = ['type' => 'paragraph', 'content' => $recipe->description];
            }
            foreach ($steps as $idx => $step) {
                if (trim((string) $step) !== '') {
                    $body[] = ['type' => 'paragraph', 'content' => ($idx + 1) . '. ' . $step];
                }
            }

            $oldIngredients = json_decode($recipe->ingredients ?? 'null', true) ?: [];
            $ingredients = array_values(array_map(
                fn ($line) => ['amount' => '', 'item' => (string) $line],
                array_filter($oldIngredients, fn ($line) => trim((string) $line) !== '')
            ));

            $postId = DB::table('posts')->insertGetId([
                'uuid'                 => (string) Str::uuid(),
                'author_id'            => $recipe->user_id,
                'category_id'          => null,
                'slug'                 => $slug,
                'title'                => $recipe->title,
                'excerpt'              => $recipe->description ? Str::limit($recipe->description, 300) : null,
                'body'                 => json_encode($body),
                'status'               => $recipe->is_published ? 'published' : 'draft',
                'is_featured'          => (bool) $recipe->is_featured,
                'view_count'           => $recipe->views_count,
                'published_at'         => $recipe->is_published ? $recipe->created_at : null,
                'thumbnail_url'        => $recipe->thumbnail_url,
                'post_format'          => 'recipe',
                'recipe_cuisine_type'  => $recipe->cuisine_type,
                'recipe_meal_type'     => $recipe->meal_type,
                'recipe_difficulty'    => $recipe->difficulty,
                'recipe_prep_time'     => $recipe->prep_time !== null ? "{$recipe->prep_time} mins" : null,
                'recipe_cook_time'     => $recipe->cook_time !== null ? "{$recipe->cook_time} mins" : null,
                'recipe_servings'      => $recipe->servings !== null ? (string) $recipe->servings : null,
                'recipe_ingredients'   => json_encode($ingredients),
                'recipe_rating_avg'    => $recipe->rating_avg ?? 0,
                'recipe_ratings_count' => $recipe->ratings_count ?? 0,
                'created_at'           => $recipe->created_at,
                'updated_at'           => $recipe->updated_at,
            ]);

            $postIdByRecipeId[$recipe->id] = $postId;
        }

        if (Schema::hasTable('recipe_ratings')) {
            foreach (DB::table('recipe_ratings')->get() as $rating) {
                if (!isset($postIdByRecipeId[$rating->recipe_id])) {
                    continue;
                }
                DB::table('post_recipe_ratings')->insert([
                    'post_id'    => $postIdByRecipeId[$rating->recipe_id],
                    'user_id'    => $rating->user_id,
                    'rating'     => $rating->rating,
                    'review'     => $rating->review,
                    'created_at' => $rating->created_at,
                    'updated_at' => $rating->updated_at,
                ]);
            }
        }

        if (Schema::hasTable('recipe_likes')) {
            foreach (DB::table('recipe_likes')->get() as $like) {
                if (!isset($postIdByRecipeId[$like->recipe_id])) {
                    continue;
                }
                $postId = $postIdByRecipeId[$like->recipe_id];
                $exists = DB::table('reactions')->where('post_id', $postId)->where('user_id', $like->user_id)->exists();
                if (!$exists) {
                    DB::table('reactions')->insert([
                        'post_id'    => $postId,
                        'user_id'    => $like->user_id,
                        'emoji'      => 'heart',
                        'created_at' => $like->created_at,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // One-way data copy: not reversible here. If this needs to be undone,
        // restore from a database backup taken before it ran.
    }
};
