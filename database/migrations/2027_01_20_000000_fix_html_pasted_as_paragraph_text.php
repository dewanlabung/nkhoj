<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use App\Support\TrustedHtml;

/**
 * Pasting a full HTML article into the plain-text post composer used to explode it line by line
 * into escaped `paragraph` blocks (see SavesPostContent::textToBlocks before this fix), so every
 * <h2>/<p>/<ol> tag printed as literal, visible text on the post page instead of being rendered.
 *
 * This walks every post (draft and published, not just one content vertical) and, where any
 * paragraph block's content still carries raw block-level tags, joins all of that post's block
 * content back into one HTML string (restoring the original line breaks) and re-saves it as a
 * single trusted `html` block, matching the format textToBlocks() now produces going forward.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::table('posts')->orderBy('id')->chunkById(100, function ($posts) {
            foreach ($posts as $post) {
                $blocks = json_decode((string) $post->body, true);
                if (!is_array($blocks)) {
                    continue;
                }

                $broken = collect($blocks)->contains(
                    fn ($b) => is_string($b['content'] ?? null) && TrustedHtml::looksLikeHtml($b['content'])
                );
                if (!$broken) {
                    continue;
                }

                $html = collect($blocks)->pluck('content')->filter(fn ($c) => is_string($c))->implode("\n");
                $fixed = [['type' => 'html', 'content' => TrustedHtml::sanitize(trim($html))]];

                DB::table('posts')->where('id', $post->id)->update(['body' => json_encode($fixed)]);
            }
        });
    }

    public function down(): void
    {
        // No-op: re-exploding the restored HTML back into escaped per-line blocks would make no sense.
    }
};
