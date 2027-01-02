<?php

namespace Tests\Feature;

use App\Models\Blog\Category;
use App\Models\Blog\Tag;
use App\Models\UserEngagement\User;
use App\Services\Hashtags;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * "Trending this week" on /hashtags?tab=discover used to rank by a flat row count of the
 * last 7 days' posts/events/reels/questions/recipes -- a tag with five barely-touched posts
 * beat one with a single genuinely popular post. It now ranks by the same time-decayed
 * engagement score the site-wide /trending page uses (see Hashtags::crossModuleEngagementScoreSql()
 * and TrendingController::postScore()), while the "N this week" caption keeps showing the
 * plain count.
 */
class HashtagTrendingTest extends TestCase
{
    use RefreshDatabase;

    private function author(): User
    {
        return User::create([
            'uuid' => Str::uuid(), 'name' => 'a', 'username' => 'a'.Str::random(8),
            'email' => Str::random(10).'@example.com', 'password' => bcrypt('right-password-1'), 'role' => 'author',
        ]);
    }

    private function recentPublishedPost(Tag $tag, int $views, int $comments, int $reactions, ?Carbon $publishedAt = null): int
    {
        $publishedAt ??= now()->subHours(6);
        $category = Category::forceCreate(['name_en' => 'General', 'slug' => 'general-'.Str::random(6), 'is_active' => true]);

        $postId = DB::table('posts')->insertGetId([
            'uuid' => Str::uuid(), 'author_id' => $this->author()->id, 'category_id' => $category->id,
            'title' => 't', 'slug' => Str::random(20), 'body' => '[]', 'status' => 'published',
            'view_count' => $views, 'published_at' => $publishedAt,
            'created_at' => $publishedAt, 'updated_at' => now(),
        ]);
        DB::table('post_tag')->insert(['post_id' => $postId, 'tag_id' => $tag->id]);

        for ($i = 0; $i < $comments; $i++) {
            DB::table('comments')->insert(['post_id' => $postId, 'body' => 'c', 'is_approved' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        for ($i = 0; $i < $reactions; $i++) {
            DB::table('reactions')->insert(['post_id' => $postId, 'session_key' => Str::random(16), 'emoji' => 'heart', 'created_at' => now()]);
        }

        return $postId;
    }

    public function test_one_popular_post_outranks_several_barely_touched_ones(): void
    {
        $onePopular = Tag::create(['slug' => 'one-popular', 'name_en' => 'One popular']);
        $manyPosts = Tag::create(['slug' => 'many-posts', 'name_en' => 'Many posts']);

        $this->recentPublishedPost($onePopular, views: 500, comments: 40, reactions: 60);
        for ($i = 0; $i < 5; $i++) {
            $this->recentPublishedPost($manyPosts, views: 1, comments: 0, reactions: 0);
        }

        $lists = app(Hashtags::class)->discover(null);

        $this->assertArrayHasKey('Trending this week', $lists);
        $names = $lists['Trending this week']->pluck('name')->all();
        $this->assertSame(['One popular', 'Many posts'], $names);

        // The caption's raw count is untouched by the ranking change.
        $byName = $lists['Trending this week']->keyBy('name');
        $this->assertSame(1, (int) $byName['One popular']->week_total);
        $this->assertSame(5, (int) $byName['Many posts']->week_total);
    }

    public function test_discover_tab_renders_the_trending_order(): void
    {
        $onePopular = Tag::create(['slug' => 'one-popular', 'name_en' => 'One popular']);
        $manyPosts = Tag::create(['slug' => 'many-posts', 'name_en' => 'Many posts']);

        $this->recentPublishedPost($onePopular, views: 500, comments: 40, reactions: 60);
        for ($i = 0; $i < 5; $i++) {
            $this->recentPublishedPost($manyPosts, views: 1, comments: 0, reactions: 0);
        }

        $this->get('/hashtags?tab=discover')
            ->assertOk()
            ->assertSeeInOrder(['Trending this week', 'One popular', 'Many posts']);
    }

    public function test_followed_feed_ranks_a_big_story_above_a_newer_quiet_one(): void
    {
        $reader = $this->author();
        $tag = Tag::create(['slug' => 'nepal-korea', 'name_en' => 'Nepal Korea']);
        DB::table('tag_follows')->insert(['user_id' => $reader->id, 'tag_id' => $tag->id, 'created_at' => now()]);

        $bigStory = $this->recentPublishedPost($tag, views: 500, comments: 40, reactions: 60, publishedAt: now()->subDay());
        $quietAndNewer = $this->recentPublishedPost($tag, views: 1, comments: 0, reactions: 0, publishedAt: now()->subMinutes(10));

        $ids = app(Hashtags::class)->feed($reader->id)->pluck('id')->all();

        $this->assertSame([$bigStory, $quietAndNewer], $ids);
    }

    public function test_followed_feed_breaks_a_tie_in_engagement_by_recency(): void
    {
        $reader = $this->author();
        $tag = Tag::create(['slug' => 'nepal-korea', 'name_en' => 'Nepal Korea']);
        DB::table('tag_follows')->insert(['user_id' => $reader->id, 'tag_id' => $tag->id, 'created_at' => now()]);

        $older = $this->recentPublishedPost($tag, views: 0, comments: 0, reactions: 0, publishedAt: now()->subHours(3));
        $newer = $this->recentPublishedPost($tag, views: 0, comments: 0, reactions: 0, publishedAt: now()->subHour());

        $ids = app(Hashtags::class)->feed($reader->id)->pluck('id')->all();

        $this->assertSame([$newer, $older], $ids);
    }
}
