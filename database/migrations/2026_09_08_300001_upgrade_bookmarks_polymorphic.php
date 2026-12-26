<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // 1. Add polymorphic columns if missing (MySQL 8.0 IF NOT EXISTS)
        DB::statement('ALTER TABLE bookmarks ADD COLUMN IF NOT EXISTS bookmarkable_type VARCHAR(255) NULL AFTER user_id');
        DB::statement('ALTER TABLE bookmarks ADD COLUMN IF NOT EXISTS bookmarkable_id BIGINT UNSIGNED NULL AFTER bookmarkable_type');
        DB::statement('ALTER TABLE bookmarks ADD COLUMN IF NOT EXISTS collection VARCHAR(255) NULL AFTER bookmarkable_id');

        // 2. Migrate any un-converted rows — skip if post_id column is already gone
        try {
            DB::statement("
                UPDATE bookmarks
                SET bookmarkable_type = 'App\\\\Models\\\\Post',
                    bookmarkable_id   = post_id
                WHERE bookmarkable_type IS NULL
                  AND post_id IS NOT NULL
            ");
        } catch (\Exception $e) {
            // post_id column already dropped — nothing to migrate
        }

        // 3. Add the new unique index first: the user_id foreign key needs an index
        //    to remain once the old (user_id, post_id) one is dropped.
        DB::statement('
            CREATE UNIQUE INDEX IF NOT EXISTS bookmarks_unique
            ON bookmarks (user_id, bookmarkable_type, bookmarkable_id)
        ');

        // 4. Drop post_id along with its foreign key and old unique index
        if (Schema::hasColumn('bookmarks', 'post_id')) {
            $hasForeignKey = collect(Schema::getForeignKeys('bookmarks'))
                ->contains(fn($key) => $key['columns'] === ['post_id']);

            if ($hasForeignKey) {
                Schema::table('bookmarks', fn(Blueprint $table) => $table->dropForeign(['post_id']));
            }

            DB::statement('ALTER TABLE bookmarks DROP INDEX IF EXISTS bookmarks_user_id_post_id_unique');
            DB::statement('ALTER TABLE bookmarks DROP COLUMN post_id');
        }

        // 5. Add lookup index if missing
        DB::statement('
            CREATE INDEX IF NOT EXISTS bookmarks_bookmarkable_type_bookmarkable_id_index
            ON bookmarks (bookmarkable_type, bookmarkable_id)
        ');

        // 6. Make polymorphic columns NOT NULL now that data is migrated
        DB::statement('ALTER TABLE bookmarks MODIFY bookmarkable_type VARCHAR(255) NOT NULL');
        DB::statement('ALTER TABLE bookmarks MODIFY bookmarkable_id BIGINT UNSIGNED NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE bookmarks DROP INDEX IF EXISTS bookmarks_unique');
        DB::statement('ALTER TABLE bookmarks DROP INDEX IF EXISTS bookmarks_bookmarkable_type_bookmarkable_id_index');
        DB::statement('ALTER TABLE bookmarks DROP COLUMN IF EXISTS bookmarkable_type');
        DB::statement('ALTER TABLE bookmarks DROP COLUMN IF EXISTS bookmarkable_id');
        DB::statement('ALTER TABLE bookmarks DROP COLUMN IF EXISTS collection');
    }
};
