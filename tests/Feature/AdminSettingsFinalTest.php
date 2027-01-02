<?php

namespace Tests\Feature;

use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Last items of the admin settings audit: posts per page, format switches, ads and consent, video limit, sitemap. */
class AdminSettingsFinalTest extends TestCase
{
    use RefreshDatabase;

    private function settings(array $settings): void
    {
        $this->mock(SiteSettingsService::class, function ($m) use ($settings) {
            $m->shouldReceive('get')->andReturn($settings);
            $m->shouldIgnoreMissing();
        });
    }

    private function user(string $role = 'author'): User
    {
        $name = 'u' . uniqid();

        return User::create([
            'name' => $name, 'username' => $name, 'uuid' => (string) Str::uuid(),
            'email' => "$name@example.com", 'password' => bcrypt('right-password-1'), 'role' => $role,
        ]);
    }

    private function posts(int $count): void
    {
        $author = $this->user();
        $category = DB::table('categories')->insertGetId(['name_en' => 'News', 'slug' => 'news-' . uniqid()]);
        for ($i = 0; $i < $count; $i++) {
            Post::create([
                'uuid' => (string) Str::uuid(), 'title' => "Story $i", 'body' => 'Text', 'author_id' => $author->id,
                'category_id' => $category, 'slug' => "story-$i-" . uniqid(), 'status' => 'published',
                'published_at' => now()->subMinutes($i + 1), 'audience' => 'public',
            ]);
        }
    }

    public function test_posts_per_page_sets_the_blog_list(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\GuestPageCache::class);
        $this->posts(5);

        $this->settings(['posts_per_page' => 4]);
        $this->assertSame(4, $this->get('/blog')->assertOk()->viewData('latest')->perPage());

        $this->settings([]);
        $this->assertSame(12, $this->get('/blog')->assertOk()->viewData('latest')->perPage());
    }

    public function test_switched_off_formats_are_refused_on_their_own_pages(): void
    {
        $this->settings(['formats_enabled' => ['poll' => false, 'recipe' => false, 'event' => false]]);
        $member = $this->user();

        $this->actingAs($member)->get('/posts/create?format=poll')->assertRedirect('/posts/create?format=article');
        $this->actingAs($member)->get('/posts/create?format=article')->assertOk();
        $this->actingAs($member)->get('/recipe/create')->assertForbidden();
        $this->actingAs($member)->post('/recipe', ['title' => 'Momo'])->assertForbidden();
        $this->actingAs($member)->get('/events/create')->assertForbidden();
        $this->actingAs($member)->post('/events', ['title' => 'Meetup'])->assertForbidden();

        $this->settings(['formats_enabled' => ['recipe' => true, 'event' => true]]);
        $this->actingAs($member)->get('/recipe/create')->assertOk();
        $this->actingAs($member)->get('/events/create')->assertOk();
    }

    public function test_ad_zones_wait_for_consent_while_the_cookie_banner_is_on(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\GuestPageCache::class);
        \App\Models\Configuration\AdZone::create(['name' => 'top', 'position' => 'header', 'code' => '<b>ad-header</b>', 'is_active' => true]);

        $this->settings([]);
        $this->get('/')->assertOk()->assertSee('<b>ad-header</b>', false)->assertDontSee('data-consent-ad', false);

        $this->settings(['localized' => ['en' => ['cookies_enabled' => true]]]);
        $this->get('/')->assertOk()->assertSee('<template data-consent-ad><b>ad-header</b></template>', false);
    }

    public function test_the_video_size_limit_is_applied_to_reel_uploads(): void
    {
        $this->settings(['max_video_size' => 1]);
        $member = $this->user();

        $this->actingAs($member)->post('/reels', ['video' => UploadedFile::fake()->create('clip.mp4', 2048, 'video/mp4')])
            ->assertSessionHasErrors('video');

        $before = glob(public_path('uploads/reels/*')) ?: [];
        $this->settings(['max_video_size' => 5]);
        $this->actingAs($member)->post('/reels', ['video' => UploadedFile::fake()->create('clip.mp4', 2048, 'video/mp4')])
            ->assertSessionDoesntHaveErrors('video');
        foreach (array_diff(glob(public_path('uploads/reels/*')) ?: [], $before) as $file) {
            @unlink($file);
        }
    }

    public function test_sitemap_frequency_and_last_modified_follow_the_settings(): void
    {
        $this->posts(1);

        $this->settings(['sitemap_frequency' => 'none', 'sitemap_lastmod' => 'none']);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('<changefreq>', false)->assertDontSee('<lastmod>', false);

        $this->settings(['sitemap_frequency' => 'auto', 'sitemap_lastmod' => 'auto']);
        $this->get('/sitemap.xml')->assertOk()->assertSee('<changefreq>', false)->assertSee('<lastmod>', false);
    }
}
