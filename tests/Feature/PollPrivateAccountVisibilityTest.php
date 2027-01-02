<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\Poll;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Poll::canBeSeenBy only checked AudienceVisibility::canView (the audience column),
 * never the author's account-level is_private flag — the same gap just fixed on
 * Post::isVisibleTo. A private account's public-audience poll must need an approved
 * follower (or the author/admin), not be open to a stranger.
 */
class PollPrivateAccountVisibilityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(array $extra = []): User
    {
        $name = Str::random(8);
        $user = User::forceCreate(['uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => Str::random(10) . '@example.com', 'password' => bcrypt('secret-pass-123'),
            'role' => 'author', 'email_verified_at' => now()]);

        return tap($user)->forceFill($extra)->save() ? $user : $user;
    }

    private function poll(User $author): Poll
    {
        $poll = Poll::create(['author_id' => $author->id, 'question' => 'Q ' . Str::random(8), 'audience' => 'public']);
        $poll->options()->create(['text' => 'A', 'votes_count' => 0]);
        $poll->options()->create(['text' => 'B', 'votes_count' => 0]);

        return $poll;
    }

    private function follow(User $follower, User $following, string $status = 'accepted'): void
    {
        DB::table('followers')->insert([
            'follower_id' => $follower->id, 'following_id' => $following->id,
            'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_private_accounts_public_poll_404s_for_a_stranger(): void
    {
        $bob = $this->user(['is_private' => true]);
        $poll = $this->poll($bob);
        $alice = $this->user();

        $this->assertFalse($poll->canBeSeenBy($alice));
        $this->actingAs($alice)->get("/polls/{$poll->id}")->assertNotFound();
    }

    public function test_a_private_accounts_public_poll_is_visible_to_an_approved_follower(): void
    {
        $bob = $this->user(['is_private' => true]);
        $poll = $this->poll($bob);
        $alice = $this->user();
        $this->follow($alice, $bob, 'accepted');

        $this->assertTrue($poll->canBeSeenBy($alice));
        $this->actingAs($alice)->get("/polls/{$poll->id}")->assertOk()->assertSee($poll->question);
    }

    public function test_a_private_accounts_public_poll_is_always_visible_to_its_own_author(): void
    {
        $bob = $this->user(['is_private' => true]);
        $poll = $this->poll($bob);

        $this->assertTrue($poll->canBeSeenBy($bob));
    }

    public function test_an_admin_still_sees_a_private_accounts_poll(): void
    {
        $bob = $this->user(['is_private' => true]);
        $poll = $this->poll($bob);
        $admin = $this->user(['role' => 'admin']);

        $this->assertTrue($poll->canBeSeenBy($admin));
    }
}
