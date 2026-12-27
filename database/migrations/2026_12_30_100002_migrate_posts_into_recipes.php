<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Reverses the direction of 2026_12_26_000002_migrate_recipes_into_posts.php: Post with
 * post_format='recipe' is retired in favour of the dedicated Recipe module again. This time
 * `posts` is the current, complete source of truth (it has every recipe ever created,
 * including ones made after that earlier migration ran, which the old `recipes` snapshot
 * does not) so the stale rows already sitting in recipes/recipe_likes/recipe_ratings are
 * cleared first, then every post_format='recipe' Post is copied across in full, carrying its
 * tags (post_tag -> recipe_tag), its ratings (post_recipe_ratings -> recipe_ratings), its
 * likes (reactions -> recipe_likes) and its bookmarks (repointed to the new Recipe row so
 * nobody's saved recipes silently break).
 *
 * One-way, like its predecessor: old Post rows are left in place, untouched, just no longer
 * reachable from anywhere recipe-specific.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('posts', 'recipe_cuisine_type')) {
            return;
        }

        DB::table('recipe_ratings')->truncate();
        DB::table('recipe_likes')->truncate();
        DB::table('recipes')->delete();

        $postIdToRecipeId = [];

        foreach (DB::table('posts')->where('post_format', 'recipe')->get() as $post) {
            // posts.body is a JSON array of {type, content} blocks; recipes.body is a plain
            // string, so flatten it back to text the same way the Post editor does.
            $blocks = json_decode($post->body ?? 'null', true) ?: [];
            $body = implode("\n\n", array_column($blocks, 'content'));

            $recipeId = DB::table('recipes')->insertGetId([
                'uuid'           => (string) Str::uuid(),
                'user_id'        => $post->author_id,
                'title'          => $post->title,
                'slug'           => $post->slug,
                'description'    => $post->excerpt,
                'body'           => $body,
                'notes'          => $post->recipe_notes,
                'category_id'    => $post->category_id,
                'cuisine_type'   => $post->recipe_cuisine_type,
                'meal_type'      => $post->recipe_meal_type,
                'difficulty'     => $post->recipe_difficulty ?: 'easy',
                'prep_time'      => $post->recipe_prep_time,
                'cook_time'      => $post->recipe_cook_time,
                'servings'       => $post->recipe_servings,
                'ingredients'    => $post->recipe_ingredients,
                'thumbnail_url'  => $post->thumbnail_url,
                'views_count'    => $post->view_count,
                'rating_avg'     => $post->recipe_rating_avg ?? 0,
                'ratings_count'  => $post->recipe_ratings_count ?? 0,
                'is_published'   => $post->status === 'published',
                'is_featured'    => (bool) $post->is_featured,
                'created_at'     => $post->created_at,
                'updated_at'     => $post->updated_at,
            ]);

            $postIdToRecipeId[$post->id] = $recipeId;
        }

        if (empty($postIdToRecipeId)) {
            return;
        }

        foreach (DB::table('post_recipe_ratings')->whereIn('post_id', array_keys($postIdToRecipeId))->get() as $rating) {
            DB::table('recipe_ratings')->insert([
                'recipe_id'  => $postIdToRecipeId[$rating->post_id],
                'user_id'    => $rating->user_id,
                'rating'     => $rating->rating,
                'review'     => $rating->review,
                'created_at' => $rating->created_at,
                'updated_at' => $rating->updated_at,
            ]);
        }

        foreach (DB::table('post_tag')->whereIn('post_id', array_keys($postIdToRecipeId))->get() as $row) {
            DB::table('recipe_tag')->insertOrIgnore([
                'recipe_id' => $postIdToRecipeId[$row->post_id],
                'tag_id'    => $row->tag_id,
            ]);
        }

        $likeCounts = [];
        foreach (DB::table('reactions')->whereIn('post_id', array_keys($postIdToRecipeId))->whereNotNull('user_id')->get() as $like) {
            $recipeId = $postIdToRecipeId[$like->post_id];
            DB::table('recipe_likes')->insertOrIgnore([
                'recipe_id'  => $recipeId,
                'user_id'    => $like->user_id,
                'created_at' => $like->created_at,
                'updated_at' => $like->created_at,
            ]);
            $likeCounts[$recipeId] = ($likeCounts[$recipeId] ?? 0) + 1;
        }
        foreach ($likeCounts as $recipeId => $count) {
            DB::table('recipes')->where('id', $recipeId)->update(['likes_count' => $count]);
        }

        // Repoint bookmarks of these posts to the new Recipe rows, so saved recipes keep working.
        if (Schema::hasTable('bookmarks')) {
            $saveCounts = [];
            foreach (DB::table('bookmarks')->where('bookmarkable_type', 'App\\Models\\Post')
                ->whereIn('bookmarkable_id', array_keys($postIdToRecipeId))->get() as $bookmark) {
                $recipeId = $postIdToRecipeId[$bookmark->bookmarkable_id];
                $saveCounts[$recipeId] = ($saveCounts[$recipeId] ?? 0) + 1;
            }

            foreach ($postIdToRecipeId as $postId => $recipeId) {
                DB::table('bookmarks')->where('bookmarkable_type', 'App\\Models\\Post')->where('bookmarkable_id', $postId)
                    ->update(['bookmarkable_type' => 'App\\Models\\Recipe', 'bookmarkable_id' => $recipeId]);
            }
            foreach ($saveCounts as $recipeId => $count) {
                DB::table('recipes')->where('id', $recipeId)->update(['saves_count' => $count]);
            }
        }
    }

    public function down(): void
    {
        // One-way, like its predecessor: not reversible here. Restore from a database backup
        // taken before this ran if it needs to be undone.
    }
};
