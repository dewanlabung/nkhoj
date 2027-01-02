<?php

namespace Tests\Feature;

use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * "Friends" visibility (a post's audience, or a profile's email/last-seen visibility) is
 * supposed to require an APPROVED mutual follow. User::isMutualFollowOf and
 * Post::scopeVisibleTo's raw follower-existence subqueries used to check only whether a
 * `followers` row existed, never its `status` — so a private account's still-pending
 * (unapproved) follow request already counted as "mutual" as long as the other direction
 * was accepted, leaking friends-only posts and profile fields before any approval.
 */
class FriendsVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $extra = []): User
    {
        $name = Str::random(8);
        $user = User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'author',
        ]);

        return tap($user)->forceFill($extra)->save() ? $user : $user;
    }

    private function post_(User $author, array $extra = []): Post
    {
        $category = DB::table('categories')->value('id') ?? DB::table('categories')->insertGetId(['slug' => 'life', 'name_en' => 'Life']);

        return Post::create($extra + [
            'uuid' => Str::uuid(), 'author_id' => $author->id, 'category_id' => $category, 'slug' => 's-' . Str::random(8),
            'title' => 'Title ' . Str::random(5), 'body' => [['type' => 'paragraph', 'content' => 'words']],
            'status' => 'published', 'published_at' => now(),
        ]);
    }

    private function follow(User $follower, User $following, string $status): void
    {
        DB::table('followers')->insert([
            'follower_id' => $follower->id, 'following_id' => $following->id,
            'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Bob is private and already follows Alice (accepted). Alice then sends Bob a follow
     * request, which sits pending until Bob approves it. Alice must not yet see Bob's
     * friends-only post, email, or last-seen time.
     */
    public function test_a_pending_follow_request_does_not_unlock_friends_only_content(): void
    {
        $bob = $this->user(['is_private' => true, 'email_visibility' => 'friends', 'last_seen_visibility' => 'friends']);
        $alice = $this->user();
        $post = $this->post_($bob, ['title' => 'Friends-only update', 'audience' => 'friends']);

        $this->follow($bob, $alice, 'accepted');
        $this->follow($alice, $bob, 'pending');

        $this->assertFalse($alice->isMutualFollowOf($bob->id));

        $this->actingAs($alice)->get("/posts/{$post->slug}")->assertStatus(404);
        $this->actingAs($alice)->get("/profile/{$bob->username}")->assertOk()
            ->assertDontSee($bob->email);
    }

    /**
     * Same setup, but Bob approves Alice's request: both directions are now accepted, so
     * the content must become visible.
     */
    public function test_an_approved_follow_unlocks_friends_only_content(): void
    {
        $bob = $this->user(['is_private' => true, 'email_visibility' => 'friends']);
        $alice = $this->user();
        $post = $this->post_($bob, ['title' => 'Friends-only update', 'audience' => 'friends']);

        $this->follow($bob, $alice, 'accepted');
        $this->follow($alice, $bob, 'accepted');

        $this->assertTrue($alice->isMutualFollowOf($bob->id));

        $this->actingAs($alice)->get("/posts/{$post->slug}")->assertOk()->assertSee('Friends-only update');
        $this->actingAs($alice)->get("/profile/{$bob->username}")->assertOk()
            ->assertSee($bob->email);
    }

    /**
     * A one-directional pending request with no follow-back at all is not mutual either —
     * the baseline case the bug didn't even need to reach.
     */
    public function test_a_one_sided_pending_request_is_not_mutual(): void
    {
        $bob = $this->user(['is_private' => true]);
        $alice = $this->user();
        $this->follow($alice, $bob, 'pending');

        $this->assertFalse($alice->isMutualFollowOf($bob->id));
    }
}
