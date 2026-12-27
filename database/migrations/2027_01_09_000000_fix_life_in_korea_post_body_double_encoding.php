<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The 2027_01_08 seed migration saved `body` through Post::create(), which casts
 * `body` to array and JSON-encodes whatever it's given — but that migration passed
 * an already-encoded JSON string, so it got encoded a second time. The posts table
 * ended up with a JSON string containing the block array as *text* instead of the
 * block array itself, so posts/show.blade.php's `is_array($post->body)` check failed
 * and the raw JSON was printed on the page instead of rendered paragraphs.
 *
 * This decodes that outer layer once for the affected rows, restoring a normal,
 * single-encoded block array.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::table('posts')->where('slug', 'like', 'life-in-korea-%')
            ->get(['id', 'body'])
            ->each(function ($post) {
                $decoded = json_decode((string) $post->body, true);

                // Already fixed, or not actually double-encoded (e.g. re-run after the up() fix) — leave it alone.
                if (!is_string($decoded)) {
                    return;
                }

                $blocks = json_decode($decoded, true);
                if (!is_array($blocks)) {
                    return;
                }

                DB::table('posts')->where('id', $post->id)->update(['body' => json_encode($blocks)]);
            });
    }

    public function down(): void
    {
        // No-op: re-introducing the double-encoding bug on rollback would make no sense.
    }
};
