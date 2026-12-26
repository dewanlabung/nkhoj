<?php

namespace Tests\Feature;

use App\Models\SocialPages\SocialAccount;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Tests\TestCase;

class SignInGapsTest extends TestCase
{
    use DatabaseTransactions;

    private array $saved;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Queue::fake();
        $this->saved = app(SiteSettingsService::class)->get();
        $this->auth([]);
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
    }

    protected function tearDown(): void
    {
        app(SiteSettingsService::class)->save($this->saved);
        parent::tearDown();
    }

    private function auth(array $auth): void
    {
        app(SiteSettingsService::class)->save(array_merge($this->saved, ['auth' => $auth]));
    }

    private function member(array $extra = []): User
    {
        $n = Str::random(8);

        return User::forceCreate(array_merge(['uuid' => Str::uuid(), 'name' => 'M', 'username' => 'm' . $n,
            'email' => "m$n@example.com", 'password' => bcrypt('secret-pass-123'), 'role' => 'author',
            'email_verified_at' => now()], $extra));
    }

    private function google(string $email, string $id = 'g-1', array $raw = ['email_verified' => true])
    {
        $u = (new \Laravel\Socialite\Two\User())->setRaw($raw)->map(['id' => $id, 'name' => 'G Person', 'email' => $email]);
        $u->token = 't';
        $driver = \Mockery::mock();
        $driver->shouldReceive('user')->andReturn($u);
        Socialite::shouldReceive('driver')->andReturn($driver);

        return $this->get('/auth/google/callback');
    }

    public function test_provider_is_not_joined_to_a_password_account_by_email(): void
    {
        $m = $this->member();
        $this->google($m->email)->assertRedirect('/login')->assertSessionHas('error');
        $this->assertGuest();
        $this->assertSame(0, SocialAccount::where('user_id', $m->id)->count());
    }

    public function test_signed_in_member_can_connect_then_sign_in(): void
    {
        $m = $this->member();
        $this->actingAs($m);
        $this->google($m->email)->assertRedirect('/account/linked-apps');
        $this->assertSame(1, SocialAccount::where('user_id', $m->id)->count());
        Auth::logout();
        $this->google($m->email)->assertRedirect();
        $this->assertAuthenticatedAs($m);
    }

    public function test_provider_account_cannot_move_between_members(): void
    {
        $a = $this->member();
        $this->actingAs($a);
        $this->google($a->email);
        $this->actingAs($this->member());
        $this->google($a->email)->assertSessionHas('error');
    }

    public function test_two_factor_is_still_asked_for(): void
    {
        $m = $this->member(['two_factor_enabled' => true]);
        SocialAccount::create(['user_id' => $m->id, 'provider' => 'google', 'provider_id' => 'g-2fa']);
        $this->google($m->email, 'g-2fa')->assertRedirect('/two-factor-challenge')->assertSessionHas('2fa_user_id', $m->id);
        $this->assertGuest();
    }

    public function test_new_social_accounts_follow_sign_up_rules(): void
    {
        foreach ([['disable_registration' => true], ['domain_blacklist' => "spam.com\nbad.com"], ['social_login_require_account' => true]] as $i => $rule) {
            $this->auth($rule);
            $this->google("new$i@bad.com", "g-new$i")->assertRedirect('/login')->assertSessionHas('error');
            $this->assertNull(User::where('email', "new$i@bad.com")->first());
        }
        $this->auth([]);
        $this->google('fresh@example.org', 'g-fresh');
        $this->assertAuthenticated();
    }

    public function test_missing_or_unconfirmed_email_is_refused(): void
    {
        $this->google('', 'g-none')->assertSessionHas('error');
        $this->google('x@example.org', 'g-unv', ['email_verified' => false])->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_unconfirmed_member_cannot_sign_in_when_required(): void
    {
        $this->auth(['require_email_confirmation' => true]);
        $m = $this->member(['email_verified_at' => null]);
        $this->post('/login', ['email' => $m->email, 'password' => 'secret-pass-123'])->assertRedirect('/verify-email');
        $this->assertGuest();
        $this->postJson('/api/v1/auth/token', ['email' => $m->email, 'password' => 'secret-pass-123', 'device_name' => 'p'])->assertStatus(403);

        $this->auth([]);
        $this->post('/login', ['email' => $m->email, 'password' => 'secret-pass-123'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($m);
    }

    public function test_app_registration_follows_the_rules(): void
    {
        $data = ['name' => 'A', 'username' => 'apiuser1', 'email' => 'a1@bad.com', 'password' => 'secret-pass-123',
            'password_confirmation' => 'secret-pass-123', 'device_name' => 'p'];
        $this->auth(['domain_blacklist' => 'bad.com']);
        $this->postJson('/api/v1/auth/register', $data)->assertStatus(403);
        $this->auth(['require_email_confirmation' => true]);
        $this->postJson('/api/v1/auth/register', $data)->assertStatus(201)->assertJsonMissingPath('token')->assertJson(['verification_required' => true]);
        $this->auth([]);
        $this->postJson('/api/v1/auth/register', ['username' => 'apiuser2', 'email' => 'a2@example.org'] + $data)->assertStatus(201)->assertJsonStructure(['token']);
    }

    public function test_old_confirmation_link_does_not_sign_in(): void
    {
        $m = $this->member();
        $url = \URL::temporarySignedRoute('verify-email.link', now()->addHour(), ['id' => $m->id, 'hash' => sha1($m->email)]);
        $this->get($url)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_buttons_show_only_for_configured_providers(): void
    {
        config(['services.facebook.client_id' => null]);
        $this->get('/login')->assertSee('/auth/google/redirect')->assertDontSee('/auth/facebook/redirect');
    }

    public function test_no_buttons_or_divider_without_keys(): void
    {
        config(['services.google.client_id' => null, 'services.facebook.client_id' => null]);
        $this->get('/login')->assertDontSee('/auth/google/redirect')->assertDontSee('or sign in with email');
        $this->get('/auth/google/redirect')->assertNotFound();
    }
}
