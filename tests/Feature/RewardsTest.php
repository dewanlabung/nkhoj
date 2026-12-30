<?php

namespace Tests\Feature;

use App\Domains\Rewards\Services\Referrals;
use App\Models\UserEngagement\User;
use App\Models\UserEngagement\UserWallet;
use App\Services\CoinRewards;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class RewardsTest extends TestCase
{
    use DatabaseTransactions;

    private ?string $saved = null;

    protected function setUp(): void
    {
        parent::setUp();
        $path = storage_path('app/site_settings.json');
        $this->saved = File::exists($path) ? File::get($path) : null;
        DB::table('referrals')->delete();
    }

    protected function tearDown(): void
    {
        $path = storage_path('app/site_settings.json');
        $this->saved === null ? File::delete($path) : File::put($path, $this->saved);
        parent::tearDown();
    }

    private function user(string $role = 'author'): User
    {
        return User::forceCreate(['uuid' => Str::uuid(), 'name' => 'Name ' . Str::random(4), 'username' => 'u' . Str::random(10),
            'email' => Str::random(10) . '@example.com', 'password' => bcrypt('secret-pass-123'), 'role' => $role, 'email_verified_at' => now()]);
    }

    private function question(User $by): int
    {
        return DB::table('questions')->insertGetId(['user_id' => $by->id, 'title' => 'q', 'slug' => Str::random(20), 'content' => 'c', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function coins(User $user): int
    {
        return (int) UserWallet::forUser($user->id)->coins;
    }

    public function test_an_invitation_pays_only_after_the_friend_takes_part(): void
    {
        $inviter = $this->user();
        $this->get("/register?ref={$inviter->username}")->assertOk()->assertCookie(Referrals::COOKIE, $inviter->username);
        $this->withCookie(Referrals::COOKIE, $inviter->username)->post('/register', ['name' => 'Friend', 'username' => $name = 'friend' . Str::random(6),
            'email' => Str::random(8) . '@example.com', 'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123', 'country_code' => 'np'])
            ->assertSessionHasNoErrors();
        $friend = User::where('username', $name)->firstOrFail();
        $this->assertSame('pending', DB::table('referrals')->where('referred_id', $friend->id)->value('status'));

        $settle = fn () => app(Referrals::class)->settle();
        $this->question($friend);
        $settle();
        $this->assertSame(0, $this->coins($inviter), 'too new to count');

        $this->travel(25)->hours();
        DB::table('questions')->where('user_id', $friend->id)->delete();
        $settle();
        $this->assertSame(0, $this->coins($inviter), 'has not taken part');

        $this->question($friend);
        $friend->forceFill(['email_verified_at' => now()])->save();
        $this->assertSame(1, $settle());
        $settle();
        $this->assertSame([50, 20], [$this->coins($inviter), $this->coins($friend)]);

        $admin = $this->user('admin');
        $id = DB::table('referrals')->value('id');
        $this->actingAs($inviter)->post("/admin/rewards/referrals/{$id}/revoke")->assertForbidden();
        $this->actingAs($admin)->post("/admin/rewards/referrals/{$id}/revoke")->assertSessionHas('success');
        $this->assertSame([0, 0], [$this->coins($inviter), $this->coins($friend)]);
        $this->actingAs($admin)->post("/admin/rewards/referrals/{$id}/approve")->assertSessionHas('error');
    }

    public function test_look_alike_sign_ups_wait_for_an_admin(): void
    {
        $inviter = $this->user();
        $referrals = app(Referrals::class);
        [$first, $second] = [$this->user(), $this->user()];
        $referrals->record($first, $inviter->username, '203.0.113.9');
        $referrals->record($second, $inviter->username, '203.0.113.9');
        $referrals->record($inviter, $inviter->username, '203.0.113.10');
        $this->assertSame(2, DB::table('referrals')->count(), 'nobody invites themselves');
        $this->assertStringNotContainsString('203.0.113', json_encode(DB::table('referrals')->get()));

        $this->question($first);
        $this->question($second);
        $this->travel(25)->hours();
        $referrals->settle();
        $this->assertSame(['rewarded', 'review'], DB::table('referrals')->orderBy('id')->pluck('status')->all());
        $this->assertSame(50, $this->coins($inviter));

        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/admin/rewards?status=review')->assertOk()->assertSee('same network');
        $id = DB::table('referrals')->where('status', 'review')->value('id');
        $this->actingAs($admin)->post("/admin/rewards/referrals/{$id}/approve")->assertSessionHas('success');
        $this->assertSame(100, $this->coins($inviter));
    }

    public function test_the_admin_sets_values_and_limits(): void
    {
        $admin = $this->user('admin');
        $rules = [];
        foreach (config('coins') as $reason => $rule) {
            $rules[$reason] = ['coins' => $rule['coins'], 'daily' => $rule['daily']];
        }
        $rules['answer'] = ['coins' => 7, 'daily' => 1];
        $this->actingAs($admin)->post('/admin/rewards', ['rules' => $rules])->assertSessionHas('success');
        $this->assertFalse(CoinRewards::settings()['referrals_enabled']);

        $asker = $this->user();
        $helper = $this->user();
        foreach ([$this->question($asker), $this->question($asker), $this->question($helper)] as $question) {
            \App\Models\QnA\Answer::forceCreate(['question_id' => $question, 'user_id' => $helper->id, 'content' => 'a']);
        }
        $this->assertSame(7, $this->coins($helper), 'one a day, and nothing for your own question');

        app(Referrals::class)->record($this->user(), $asker->username, '198.51.100.1');
        $this->assertSame(0, DB::table('referrals')->count(), 'invitations are off');
        $this->actingAs($helper)->get('/wallet')->assertOk()->assertSee('+7')->assertDontSee('Invite friends');
        $this->actingAs($helper, 'sanctum')->getJson('/api/v1/me/rewards')->assertOk()->assertJsonPath('data.coins', 7)->assertJsonPath('data.invite_url', null);
    }
}
