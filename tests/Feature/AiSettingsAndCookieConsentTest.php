<?php

namespace Tests\Feature;

use App\Models\UserEngagement\User;
use App\Services\AiKeys;
use App\Services\SiteSettingsService;
use App\Services\SpamGuard\SpamGuardService;
use App\Support\CookieConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** One shared, encrypted place for AI keys (Settings > AI), and the cookie consent banner. */
class AiSettingsAndCookieConsentTest extends TestCase
{
    use RefreshDatabase;

    private array $saved = [];

    private function settings(array $settings): void
    {
        $this->saved = $settings;
        $this->mock(SiteSettingsService::class, function ($m) {
            $m->shouldReceive('get')->andReturnUsing(fn () => $this->saved);
            $m->shouldReceive('save')->andReturnUsing(function (array $s) { $this->saved = $s; });
            $m->shouldReceive('merge')->andReturnUsing(function (array $p) { $this->saved = array_merge($this->saved, $p); });
            $m->shouldIgnoreMissing();
        });
    }

    private function admin(): User
    {
        $name = 'a' . uniqid();

        return User::create([
            'name' => $name, 'username' => $name, 'uuid' => (string) Str::uuid(),
            'email' => "$name@example.com", 'password' => bcrypt('right-password-1'), 'role' => 'admin',
        ]);
    }

    public function test_keys_are_stored_once_encrypted_and_old_places_still_read(): void
    {
        $this->settings(['gemini_api_key' => 'old-plain-key']);
        $this->assertSame('old-plain-key', AiKeys::get('gemini'));

        AiKeys::set('gemini', 'new-key');
        $this->assertArrayNotHasKey('gemini_api_key', $this->saved);
        $this->assertNotSame('new-key', $this->saved['ai_keys']['gemini']);
        $this->assertSame('new-key', decrypt($this->saved['ai_keys']['gemini']));
        $this->assertSame('new-key', AiKeys::get('gemini'));

        $this->saved['spam_guard']['providers']['openai']['api_key'] = encrypt('spam-key');
        $this->assertSame('spam-key', AiKeys::get('openai'));
        AiKeys::set('openai', null);
        $this->assertNull(AiKeys::get('openai'));
    }

    public function test_the_ai_settings_page_saves_a_key_that_every_feature_shares(): void
    {
        $this->settings([]);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/ai-settings')->assertOk()->assertSee('Google Gemini')->assertSee('OpenAI')->assertSee('No API key');

        $this->actingAs($admin)->post('/admin/ai-settings/gemini', ['api_key' => 'AIza-test-key', 'gemini_model' => 'gemini-3.6-flash', 'model' => 'gemini-2.5-flash'])
            ->assertRedirect();
        $this->assertSame('AIza-test-key', AiKeys::get('gemini'));
        $this->assertSame('gemini-3.6-flash', $this->saved['gemini_model']);
        $this->assertTrue(app(SpamGuardService::class)->providerConfig('gemini')['has_key']);

        $this->actingAs($admin)->get('/admin/ai-settings')->assertOk()->assertSee('Key Saved')->assertDontSee('AIza-test-key');
        $this->actingAs($admin)->get('/admin/ai-content')->assertOk()->assertSee('Gemini key saved.')->assertDontSee('AIza-test-key');

        // Saving AI content options no longer touches the key.
        $this->actingAs($admin)->post('/admin/ai-content/settings', ['ai_recipe_enabled' => '1'])->assertRedirect();
        $this->assertSame('AIza-test-key', AiKeys::get('gemini'));

        $this->actingAs($admin)->post('/admin/ai-settings/gemini', ['remove_key' => '1'])->assertRedirect();
        $this->assertFalse(AiKeys::has('gemini'));

        $this->actingAs($admin)->post('/admin/ai-settings/nonsense', ['api_key' => 'x'])->assertNotFound();
        $this->actingAs($admin)->post('/admin/content-settings/ai', ['ai_api_key' => 'x'])->assertStatus(404);
    }

    public function test_the_cookie_banner_is_off_by_default_and_holds_analytics_when_on(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\GuestPageCache::class);
        $this->settings(['ga_id' => 'G-TEST123']);

        $this->get('/')->assertOk()->assertSee('googletagmanager.com/gtag/js?id=G-TEST123', false)->assertDontSee('id="cookie-consent"', false);

        $this->saved['localized']['en'] = ['cookies_enabled' => true, 'cookies_policy_url' => 'javascript:alert(1)'];
        $page = $this->get('/')->assertOk()->assertSee('id="cookie-consent"', false)->assertDontSee('<script async src="https://www.googletagmanager.com', false);
        $page->assertSee('Accept all')->assertDontSee('javascript:alert(1)', false);

        $ne = CookieConsent::forLocale('ne', $this->saved);
        $this->assertSame('सबै स्वीकार्नुहोस्', $ne['accept']);
        $this->assertSame('कुकी सूचना', $ne['title']);
        $this->assertSame('', $ne['policy_url']);
        $this->assertSame('/privacy-policy', CookieConsent::forLocale('en', ['localized' => ['en' => ['cookies_enabled' => true, 'cookies_policy_url' => '/privacy-policy']]])['policy_url']);
        $this->assertNull(CookieConsent::forLocale('en', []));
    }
}
