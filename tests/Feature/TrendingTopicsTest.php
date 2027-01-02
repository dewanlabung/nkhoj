<?php

namespace Tests\Feature;

use App\Models\Blog\Category;
use App\Models\Blog\Tag;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * /trending once linked each topic to /tags/{slug}, a URL nothing ever routed
 * (only /admin/content/tags exists there) -- every click 404ed. The real
 * public pages are /tag/{slug} (redirects to /hashtags/{slug} unless an
 * admin has turned hashtag pages off) and /hashtags/{slug} itself.
 */
class TrendingTopicsTest extends TestCase
{
    use RefreshDatabase;

    private function settings(array $data): void
    {
        $this->mock(SiteSettingsService::class)->shouldReceive('get')->andReturn($data);
    }

    private function publishedPostWithTag(Tag $tag, int $views = 50): void
    {
        $author = User::create([
            'uuid' => Str::uuid(), 'name' => 'a', 'username' => 'a'.Str::random(8),
            'email' => Str::random(10).'@example.com', 'password' => bcrypt('right-password-1'), 'role' => 'author',
        ]);
        $category = Category::forceCreate(['name_en' => 'General', 'slug' => 'general-'.Str::random(6), 'is_active' => true]);

        $postId = DB::table('posts')->insertGetId([
            'uuid' => Str::uuid(), 'author_id' => $author->id, 'category_id' => $category->id,
            'title' => 't', 'slug' => Str::random(20), 'body' => '[]', 'status' => 'published',
            'view_count' => $views, 'published_at' => now()->subHour(),
            'created_at' => now()->subHour(), 'updated_at' => now(),
        ]);
        DB::table('post_tag')->insert(['post_id' => $postId, 'tag_id' => $tag->id]);
    }

    public function test_trending_page_links_to_the_hashtag_page_not_a_dead_tags_url(): void
    {
        $tag = Tag::create(['slug' => 'nepal-korea', 'name_en' => 'Nepal Korea']);
        $this->publishedPostWithTag($tag);
        Cache::flush();

        $response = $this->get('/trending');

        $response->assertOk();
        $response->assertSee('href="/hashtags/nepal-korea"', false);
        $response->assertDontSee('href="/tags/nepal-korea"', false);
    }

    public function test_clicking_a_trending_topic_opens_the_hashtag_page_not_a_404(): void
    {
        $tag = Tag::create(['slug' => 'nepal-korea', 'name_en' => 'Nepal Korea']);
        $this->publishedPostWithTag($tag);
        Cache::flush();

        $this->get('/trending')->assertOk();
        $this->get('/hashtags/nepal-korea')->assertOk()->assertSee('Nepal Korea');
    }

    public function test_singular_tag_url_redirects_to_the_hashtag_page_by_default(): void
    {
        $tag = Tag::create(['slug' => 'nepal-korea', 'name_en' => 'Nepal Korea']);

        $this->get('/tag/nepal-korea')->assertRedirect('/hashtags/nepal-korea');
    }

    public function test_singular_tag_url_serves_the_classic_archive_when_hashtag_pages_are_off(): void
    {
        $this->settings(['hashtags' => ['replace_tag_page' => false]]);
        $tag = Tag::create(['slug' => 'nepal-korea', 'name_en' => 'Nepal Korea']);
        $this->publishedPostWithTag($tag);

        $this->get('/tag/nepal-korea')->assertOk()->assertViewIs('tags.show')->assertSee('Nepal Korea');
    }
}
