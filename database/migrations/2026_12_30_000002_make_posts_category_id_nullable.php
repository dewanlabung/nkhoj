<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a blog post have no topic, so "Optional"/"Off" topic requirements and
 * the No Topic admin screen have somewhere to put posts. Written as raw SQL
 * because doctrine/dbal (needed for Blueprint::change()) isn't installed.
 */
return new class extends Migration {
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $this->dropCategoryForeignKey();
            DB::statement('ALTER TABLE posts MODIFY category_id BIGINT UNSIGNED NULL');
            DB::statement('ALTER TABLE posts ADD CONSTRAINT posts_category_id_foreign FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL');
            return;
        }

        if ($driver === 'sqlite') {
            // SQLite has no MODIFY COLUMN, and rebuilding the whole posts table here
            // would risk silently dropping columns this migration doesn't know about.
            throw new \RuntimeException('Making category_id nullable on SQLite is not automated by this migration; use MySQL, or hand-adjust the posts table for local SQLite testing.');
        }

        throw new \RuntimeException("Unsupported database driver [$driver] for this migration.");
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement('UPDATE posts SET category_id = (SELECT id FROM categories ORDER BY id LIMIT 1) WHERE category_id IS NULL');
            $this->dropCategoryForeignKey();
            DB::statement('ALTER TABLE posts MODIFY category_id BIGINT UNSIGNED NOT NULL');
            DB::statement('ALTER TABLE posts ADD CONSTRAINT posts_category_id_foreign FOREIGN KEY (category_id) REFERENCES categories(id)');
        }
    }

    private function dropCategoryForeignKey(): void
    {
        $fk = DB::selectOne("
            SELECT CONSTRAINT_NAME AS name FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts' AND COLUMN_NAME = 'category_id'
              AND REFERENCED_TABLE_NAME IS NOT NULL LIMIT 1
        ");

        if ($fk) {
            DB::statement("ALTER TABLE posts DROP FOREIGN KEY `{$fk->name}`");
        }
    }
};
