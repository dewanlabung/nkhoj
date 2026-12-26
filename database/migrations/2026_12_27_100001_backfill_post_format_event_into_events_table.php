<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The dashboard composer could briefly create Posts with post_format='event' before
 * events were moved to their own table. Copy any such posts over to events so nothing
 * created that way is lost; the source posts are left untouched.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!DB::getSchemaBuilder()->hasColumn('posts', 'event_start_at')) {
            return;
        }

        $posts = DB::table('posts')->where('post_format', 'event')->get();

        foreach ($posts as $post) {
            $slug = $post->slug ?: Str::slug($post->title) ?: 'event';
            $base = $slug;
            $i = 1;
            while (DB::table('events')->where('slug', $slug)->exists()) {
                $slug = "{$base}-{$i}";
                $i++;
            }

            DB::table('events')->insert([
                'uuid'             => (string) Str::uuid(),
                'user_id'          => $post->author_id,
                'title'            => $post->title,
                'slug'             => $slug,
                'description'      => $post->excerpt,
                'event_type'       => 'in-person',
                'starts_at'        => $post->event_start_at,
                'ends_at'          => $post->event_end_at,
                'venue'            => $post->event_venue,
                'location'         => $post->event_address,
                'organizer'        => $post->event_organizer,
                'thumbnail_url'    => $post->thumbnail_url,
                'is_published'     => $post->status === 'published',
                'is_featured'      => false,
                'created_at'       => $post->created_at,
                'updated_at'       => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Backfill only; nothing to reverse.
    }
};
