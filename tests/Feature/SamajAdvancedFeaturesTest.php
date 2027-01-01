<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Models\SamajPost;
use App\Models\UserEngagement\User;
use App\Services\Samaj\SamajSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Phase C: per-Samaj admin-configurable daily post limit (admins/mods exempt),
 * the site-wide "Advanced Samaj settings" admin page that seeds new-Samaj defaults,
 * and admin-only cover photo removal. See CLAUDE.md's Samaj playbook decisions:
 * fixed module columns kept as-is, post limit is per-Samaj not a hardcoded constant.
 */
class SamajAdvancedFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private ?string $settingsBackup = null;
    private string $settingsPath;

    /** SamajSettingsService writes through SiteSettingsService to a real file on disk, not a DB row
     *  (see HomepageLayoutConfigTest) — back it up and restore it so it doesn't leak into other tests. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->settingsPath = storage_path('app/site_settings.json');
        $this->settingsBackup = File::exists($this->settingsPath) ? File::get($this->settingsPath) : null;
    }

    protected function tearDown(): void
    {
        if ($this->settingsBackup === null) {
            File::delete($this->settingsPath);
        } else {
            File::put($this->settingsPath, $this->settingsBackup);
        }
        parent::tearDown();
    }

    private function user(array $overrides = []): User
    {
        $name = Str::random(8);
        return User::create(array_merge([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'author',
        ], $overrides));
    }

    private function makeSamaj(User $owner, array $overrides = []): Samaj
    {
        $this->actingAs($owner);
        $this->post('/samaj', array_merge([
            'name' => 'Advanced Features Group ' . Str::random(4),
            'privacy' => 'public',
        ], $overrides));

        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    private function approveMember(Samaj $samaj, User $user): void
    {
        SamajMember::updateOrCreate(
            ['samaj_id' => $samaj->id, 'user_id' => $user->id],
            ['status' => 'approved']
        );
    }

    // ── Post limit ──────────────────────────────────────────────────────

    public function test_member_is_blocked_after_hitting_the_daily_post_limit(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, ['member_post_limit_per_day' => 2]);

        $member = $this->user();
        $this->approveMember($samaj, $member);
        $this->actingAs($member);

        $this->post("/samaj/{$samaj->slug}/posts", ['body' => 'First post'])->assertRedirect();
        $this->post("/samaj/{$samaj->slug}/posts", ['body' => 'Second post'])->assertRedirect();
        $this->post("/samaj/{$samaj->slug}/posts", ['body' => 'Third post should be blocked'])->assertStatus(429);

        $this->assertSame(2, SamajPost::where('samaj_id', $samaj->id)->where('user_id', $member->id)->count());
    }

    public function test_admin_is_exempt_from_the_daily_post_limit(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, ['member_post_limit_per_day' => 1]);
        $this->actingAs($owner);

        $this->post("/samaj/{$samaj->slug}/posts", ['body' => 'Owner post one'])->assertRedirect();
        $this->post("/samaj/{$samaj->slug}/posts", ['body' => 'Owner post two'])->assertRedirect();
        $this->post("/samaj/{$samaj->slug}/posts", ['body' => 'Owner post three'])->assertRedirect();

        $this->assertSame(3, SamajPost::where('samaj_id', $samaj->id)->where('user_id', $owner->id)->count());
    }

    public function test_zero_post_limit_means_unlimited(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, ['member_post_limit_per_day' => 0]);

        $member = $this->user();
        $this->approveMember($samaj, $member);
        $this->actingAs($member);

        for ($i = 0; $i < 5; $i++) {
            $this->post("/samaj/{$samaj->slug}/posts", ['body' => "Post number $i"])->assertRedirect();
        }

        $this->assertSame(5, SamajPost::where('samaj_id', $samaj->id)->where('user_id', $member->id)->count());
    }

    public function test_post_limit_is_configurable_per_samaj_via_settings(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, ['member_post_limit_per_day' => 3]);
        $this->actingAs($owner);

        $this->put("/samaj/{$samaj->slug}/settings", [
            'name' => $samaj->name,
            'privacy' => 'public',
            'member_post_limit_per_day' => 10,
        ])->assertRedirect();

        $this->assertSame(10, $samaj->fresh()->member_post_limit_per_day);
    }

    public function test_api_storepost_enforces_the_same_daily_limit(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, ['member_post_limit_per_day' => 1]);

        $member = $this->user();
        $this->approveMember($samaj, $member);
        Sanctum::actingAs($member, ['read', 'write']);

        $this->postJson("/api/v1/samaj/{$samaj->slug}/posts", ['body' => 'Api post one'])
            ->assertStatus(201);

        $this->postJson("/api/v1/samaj/{$samaj->slug}/posts", ['body' => 'Api post two'])
            ->assertStatus(429);
    }

    // ── Admin advanced settings (site-wide defaults) ──────────────────────

    public function test_admin_settings_page_is_forbidden_to_non_admins(): void
    {
        $this->actingAs($this->user());
        $this->get('/admin/samaj/settings')->assertStatus(403);
    }

    public function test_admin_can_view_and_update_default_samaj_settings(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get('/admin/samaj/settings')->assertOk()->assertSee('Advanced Samaj settings');

        $this->put('/admin/samaj/settings', [
            'default_module_qna' => '1',
            'default_module_events' => '1',
            'default_member_post_limit_per_day' => 7,
        ])->assertRedirect();

        $defaults = app(SamajSettingsService::class)->defaults();
        $this->assertTrue($defaults['default_module_events']);
        $this->assertSame(7, $defaults['default_member_post_limit_per_day']);
        $this->assertFalse($defaults['default_module_articles']);
    }

    public function test_new_samaj_honors_the_site_wide_defaults_when_not_overridden(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $this->actingAs($admin);
        $this->put('/admin/samaj/settings', [
            'default_module_qna' => '1',
            'default_module_events' => '1',
            'default_member_post_limit_per_day' => 9,
        ]);

        $creator = $this->user();
        $this->actingAs($creator);
        $this->post('/samaj', ['name' => 'Defaults Check ' . Str::random(4), 'privacy' => 'public']);

        $samaj = Samaj::where('created_by_id', $creator->id)->latest('id')->firstOrFail();
        $this->assertTrue($samaj->module_events);
        $this->assertSame(9, $samaj->member_post_limit_per_day);
    }

    public function test_samaj_creator_can_still_override_the_site_default_post_limit(): void
    {
        $creator = $this->user();
        $samaj = $this->makeSamaj($creator, ['member_post_limit_per_day' => 25]);

        $this->assertSame(25, $samaj->member_post_limit_per_day);
    }

    // ── Cover photo removal ────────────────────────────────────────────

    public function test_admin_can_remove_the_cover_photo(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['cover_url' => '/storage/samaj/cover.jpg']);

        $this->actingAs($owner);
        $this->delete("/samaj/{$samaj->slug}/cover")->assertRedirect();

        $this->assertNull($samaj->fresh()->cover_url);
    }

    public function test_non_admin_cannot_remove_the_cover_photo(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['cover_url' => '/storage/samaj/cover.jpg']);

        $member = $this->user();
        $this->approveMember($samaj, $member);

        $this->actingAs($member);
        $this->delete("/samaj/{$samaj->slug}/cover")->assertStatus(403);

        $this->assertNotNull($samaj->fresh()->cover_url);
    }

    // ── Composer module quick-actions ────────────────────────────────────

    public function test_wall_shows_quick_actions_only_for_enabled_modules(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, [
            'module_qna' => true,
            'module_articles' => false,
            'module_proposals' => true,
            'module_timeline' => false,
            'module_events' => false,
        ]);

        $this->actingAs($owner);
        $response = $this->get("/samaj/{$samaj->slug}");

        $response->assertSee('Ask a question');
        $response->assertSee('Propose something');
        $response->assertDontSee('Write an article');
        $response->assertDontSee('Add to timeline');
    }
}
