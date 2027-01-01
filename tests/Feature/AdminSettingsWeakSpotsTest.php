<?php

namespace Tests\Feature;

use App\Models\UserEngagement\User;
use App\Services\SecurityRules;
use App\Services\SiteOption;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AdminSettingsWeakSpotsTest extends TestCase
{
    use RefreshDatabase;

    private function settings(array $settings): void
    {
        $this->mock(SiteSettingsService::class, function ($m) use ($settings) {
            $m->shouldReceive('get')->andReturn($settings);
            $m->shouldIgnoreMissing();
        });
    }

    public function test_link_rules_remove_and_new_tab(): void
    {
        $html = '<p><a href="https://example.com">read</a></p>';

        $this->settings(['security' => ['post_links' => 'remove']]);
        $this->assertSame('<p>read</p>', SiteOption::postLinks($html));
        $this->settings(['security' => ['post_links' => 'blank']]);
        $this->assertStringContainsString('target="_blank" rel="noopener"', SiteOption::postLinks($html));
    }

    public function test_a_lockout_ends_after_the_saved_minutes(): void
    {
        $this->settings(['security' => ['max_login_attempts' => 1, 'lockout_time' => 3]]);
        $request = Request::create('/login', 'POST', ['email' => 'a@example.com']);

        SecurityRules::signInFailed($request);
        $this->assertNotNull(SecurityRules::lockoutMessage($request));
        $this->travel(2)->minutes();
        $this->assertNotNull(SecurityRules::lockoutMessage($request));
        $this->travel(2)->minutes();
        $this->assertNull(SecurityRules::lockoutMessage($request));
    }

    public function test_each_saved_rate_limit_is_applied(): void
    {
        $this->settings(['security' => ['rate_limits' => [
            'login_per_minute' => 3, 'comments_per_minute' => 4, 'posts_per_minute' => 5, 'api_per_minute' => 6,
        ]]]);

        foreach (['login' => 3, 'comments' => 4, 'posts' => 5, 'api' => 6] as $name => $limit) {
            $this->assertSame($limit, RateLimiter::limiter("settings-{$name}")(Request::create('/'))->maxAttempts, $name);
        }
    }

    public function test_popular_posts_limit_on_the_post_page(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\GuestPageCache::class);
        $this->settings(['popular_posts_limit' => 3]);
        \App\Models\Core\Widget::create(['type' => 'popular_posts', 'title' => 'Popular', 'where_to_display' => 'post_sidebar',
            'display_order' => 0, 'is_active' => true, 'config' => []]);
        $author = User::create(['name' => 'w', 'username' => 'w' . uniqid(), 'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'email' => uniqid() . '@example.com', 'password' => bcrypt('right-password-1'), 'role' => 'author']);
        $category = \Illuminate\Support\Facades\DB::table('categories')->insertGetId(['name_en' => 'News', 'slug' => 'news-' . uniqid()]);
        foreach (range(1, 6) as $n) {
            $post = \App\Models\Blog\Post::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'title' => "Story $n", 'body' => 'Text',
                'author_id' => $author->id, 'category_id' => $category, 'slug' => "story-$n-" . uniqid(),
                'status' => 'published', 'published_at' => now()->subMinutes($n), 'audience' => 'public']);
        }

        $data = $this->get("/posts/{$post->slug}")->assertOk()->viewData('widgetData');
        $this->assertCount(3, $data['popular_posts']);
    }
}
