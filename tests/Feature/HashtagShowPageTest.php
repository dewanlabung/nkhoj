<?php

namespace Tests\Feature;

use App\Models\Blog\Category;
use App\Models\Blog\Tag;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * /hashtags/{slug} shows where a tag currently sits on /trending, if it's in the top
 * list at all (see HashtagController::show()'s $trendingRank) -- the same ranked list
 * TrendingController::getTrending() already computes, so this costs nothing extra.
 */
class HashtagShowPageTest extends TestCase
{
    use RefreshDatabase;

    private function author(): User
    {
        return User::create([
            'uuid' => Str::uuid(), 'name' => 'a', 'username' => 'a'.Str::random(8),
            'email' => Str::random(10).'@example.com', 'password' => bcrypt('right-password-1'), 'role' => 'author',
        ]);
    }

    private function publishedPostWithTag(Tag $tag, int $views = 1, int $comments = 0, int $reactions = 0): void
    {
        $category = Category::forceCreate(['name_en' => 'General', 'slug' => 'general-'.Str::random(6), 'is_active' => true]);

        $postId = DB::table('posts')->insertGetId([
            'uuid' => Str::uuid(), 'author_id' => $this->author()->id, 'category_id' => $category->id,
            'title' => 't', 'slug' => Str::random(20), 'body' => '[]', 'status' => 'published',
            'view_count' => $views, 'published_at' => now()->subHour(),
            'created_at' => now()->subHour(), 'updated_at' => now(),
        ]);
        DB::table('post_tag')->insert(['post_id' => $postId, 'tag_id' => $tag->id]);

        for ($i = 0; $i < $comments; $i++) {
            DB::table('comments')->insert(['post_id' => $postId, 'body' => 'c', 'is_approved' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        for ($i = 0; $i < $reactions; $i++) {
            DB::table('reactions')->insert(['post_id' => $postId, 'session_key' => Str::random(16), 'emoji' => 'heart', 'created_at' => now()]);
        }
    }

    public function test_a_trending_tags_page_shows_its_rank(): void
    {
        $tag = Tag::create(['slug' => 'nepal-korea', 'name_en' => 'Nepal Korea']);
        $this->publishedPostWithTag($tag, views: 500, comments: 40, reactions: 60);

        $this->get('/hashtags/nepal-korea')
            ->assertOk()
            ->assertSee('#1 trending this week', false);
    }

    public function test_a_tag_with_no_content_shows_no_trending_rank(): void
    {
        Tag::create(['slug' => 'quiet-tag', 'name_en' => 'Quiet Tag']);

        $this->get('/hashtags/quiet-tag')
            ->assertOk()
            ->assertDontSee('trending this week');
    }
}
