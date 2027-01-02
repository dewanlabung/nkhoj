<?php

namespace Tests\Feature;

use App\Domains\Place\Models\PagePost;
use App\Domains\Place\Models\SocialPage;
use App\Models\UserEngagement\User;
use App\Services\Captcha;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Settings audit, last batch: dead settings removed, storage pinned to local, captcha keys, page post approval. */
class AdminSettingsBatchFourTest extends TestCase
{
    use RefreshDatabase;

    private array $saved = [];

    private function settings(array $settings): void
    {
        $this->saved = $settings;
        $this->mock(SiteSettingsService::class, function ($m) {
            $m->shouldReceive('get')->andReturnUsing(fn () => $this->saved);
            $m->shouldReceive('save')->andReturnUsing(function (array $s) { $this->saved = $s; });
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

    private function page(User $owner): SocialPage
    {
        return SocialPage::create([
            'uuid' => Str::uuid(), 'user_id' => $owner->id, 'name' => 'Test Biz',
            'slug' => 'test-biz-' . uniqid(), 'status' => 'active', 'is_active' => true,
        ]);
    }

    public function test_removed_content_settings_are_gone_from_the_page_and_not_saved(): void
    {
        $this->settings([]);
        $admin = $this->user('admin');

        $this->actingAs($admin)->get('/admin/content-settings?tab=posts')->assertOk()
            ->assertDontSee('Post URL Structure')->assertDontSee('Bulk Post Upload')->assertDontSee('Audio Download Button')
            ->assertDontSee('Delete Images Along with Post')->assertDontSee('Redirect RSS Posts')
            ->assertDontSee('Featured Content Settings')->assertDontSee('Auto Post Deletion')
            ->assertSee('Require Admin Approval for New Posts');

        $this->actingAs($admin)->post('/admin/content-settings?tab=posts', [
            'tab' => 'posts', 'post_url_structure' => 'id', 'bulk_upload_authors' => '1', 'restrict_rss' => '1',
            'require_approval_new' => '1',
        ])->assertRedirect();
        $this->assertTrue($this->saved['require_approval_new']);
        foreach (['post_url_structure', 'bulk_upload_authors', 'restrict_rss'] as $key) {
            $this->assertArrayNotHasKey($key, $this->saved);
        }

        $this->actingAs($admin)->post('/admin/content-settings/auto-delete', ['auto_delete_enabled' => '1'])->assertStatus(404);
        $this->assertArrayNotHasKey('auto_delete_enabled', $this->saved);
    }

    public function test_localization_keeps_only_the_app_name_and_cookie_banner(): void
    {
        $this->settings([]);
        $admin = $this->user('admin');

        $this->actingAs($admin)->get('/admin/localized-settings')->assertOk()
            ->assertSee('Application Name')->assertSee('Cookies Warning')
            ->assertDontSee('Contact Settings')->assertDontSee('Footer About Section');

        $this->actingAs($admin)->post('/admin/localized-settings/contact', ['contact_email' => 'a@example.com'])->assertStatus(404);
        $this->actingAs($admin)->post('/admin/localized-settings/social', [])->assertStatus(404);
    }

    public function test_storage_always_stays_local(): void
    {
        $this->settings(['active_storage' => 'local']);
        $admin = $this->user('admin');

        $this->actingAs($admin)->get('/admin/storage')->assertOk()->assertSee('Switching to S3, R2 or B2 is turned off');
        $this->actingAs($admin)->post('/admin/storage', ['active_storage' => 's3'])->assertRedirect();
        $this->assertSame('local', $this->saved['active_storage']);
    }

    public function test_the_captcha_cannot_be_switched_on_without_both_keys(): void
    {
        $this->settings([]);
        $admin = $this->user('admin');

        $this->actingAs($admin)->post('/admin/security/captcha', ['captcha_enabled' => '1', 'captcha_provider' => 'turnstile', 'captcha_site_key' => 'site'])
            ->assertSessionHasErrors('captcha_secret');
        $this->assertArrayNotHasKey('captcha', $this->saved);

        $this->actingAs($admin)->post('/admin/security/captcha', ['captcha_enabled' => '1', 'captcha_provider' => 'turnstile', 'captcha_site_key' => 'site', 'captcha_secret' => 'secret'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull(Captcha::config());
        $this->actingAs($admin)->get('/admin/security')->assertOk()->assertSee('Active on sign-up');

        $this->saved['captcha'] = ['enabled' => true, 'provider' => 'turnstile', 'site_key' => '', 'secret' => ''];
        $this->actingAs($admin)->get('/admin/security')->assertOk()->assertSee('a key is missing');
    }

    public function test_page_posts_wait_for_approval_when_it_is_on(): void
    {
        $this->settings(['require_approval_new' => true]);
        $owner = $this->user();
        $page  = $this->page($owner);

        $this->actingAs($owner)->post("/pages/{$page->slug}/posts", ['type' => 'text', 'body' => 'Opening hours change next week'])
            ->assertRedirect()->assertSessionHas('success', 'Your post is waiting for an admin to approve it.');
        $post = PagePost::firstOrFail();
        $this->assertSame('pending', $post->status);

        $this->actingAs($this->user())->get("/pages/{$page->slug}")->assertOk()->assertDontSee('Opening hours change next week');
        $this->actingAs($owner)->get("/pages/{$page->slug}")->assertOk()->assertSee('Opening hours change next week')->assertSee('Waiting for an admin to approve');
        $this->getJson("/api/v1/pages/{$page->slug}/posts")->assertOk()->assertDontSee('Opening hours change next week');

        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/admin/social-pages')->assertOk()->assertSee('Page Posts Waiting for Approval');
        $this->actingAs($admin)->post("/admin/social-pages/posts/{$post->id}/action", ['action' => 'approve'])->assertRedirect();
        $this->assertSame('published', $post->fresh()->status);
        $this->actingAs($this->user())->get("/pages/{$page->slug}")->assertOk()->assertSee('Opening hours change next week');
    }

    public function test_page_posts_publish_at_once_when_approval_is_off(): void
    {
        $this->settings([]);
        $owner = $this->user();
        $page  = $this->page($owner);

        $this->actingAs($owner)->post("/pages/{$page->slug}/posts", ['type' => 'text', 'body' => 'Hello everyone'])
            ->assertRedirect()->assertSessionHas('success', 'Post published!');
        $this->assertSame('published', PagePost::firstOrFail()->status);
    }
}
