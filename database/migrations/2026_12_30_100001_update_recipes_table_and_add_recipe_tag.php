<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the long-dormant `recipes` table up to date so the dedicated Recipe module can be
 * revived: a rich-text `body` for cooking instructions (replacing the old plain `steps` JSON
 * array, which the Post-backed composer never used — instructions have been a TinyMCE field
 * since), `notes` for a separate "chef's notes" field, and `category_id` so recipes can file
 * into a site-wide Topic the same way Events and Reels now do.
 *
 * prep_time/cook_time/servings go from integer to a short free-text string, because the
 * current (Post-backed) composer already collects them as free text (e.g. "30 mins",
 * "4-6") and changing them back to integers would risk losing anything not purely numeric.
 *
 * `steps` and the old `tags` JSON column are left in place, unused: recipe_tag (below) is
 * the real tag store now, matching event_tag/reel_tag.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->longText('body')->nullable()->after('description');
            $table->text('notes')->nullable()->after('body');
            $table->foreignId('category_id')->nullable()->after('notes')->constrained('categories')->nullOnDelete();
        });

        // Raw SQL, not ->change(), so this doesn't depend on doctrine/dbal being installed.
        DB::statement('ALTER TABLE recipes MODIFY prep_time VARCHAR(50) NULL');
        DB::statement('ALTER TABLE recipes MODIFY cook_time VARCHAR(50) NULL');
        DB::statement('ALTER TABLE recipes MODIFY servings VARCHAR(50) NULL DEFAULT NULL');

        Schema::create('recipe_tag', function (Blueprint $table) {
            $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['recipe_id', 'tag_id']);
        });

        // Matches ft_posts_title_excerpt, so search can MATCH(title, description) the same way.
        DB::statement('ALTER TABLE recipes ADD FULLTEXT INDEX ft_recipes_title_description (title, description)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE recipes DROP INDEX ft_recipes_title_description');
        Schema::dropIfExists('recipe_tag');

        Schema::table('recipes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn(['body', 'notes']);
        });

        DB::statement('ALTER TABLE recipes MODIFY prep_time INT NULL');
        DB::statement('ALTER TABLE recipes MODIFY cook_time INT NULL');
        DB::statement('ALTER TABLE recipes MODIFY servings INT NOT NULL DEFAULT 2');
    }
};
