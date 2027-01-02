<?php

namespace Tests\Feature;

use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Post::isVisibleTo/scopeVisibleTo used to check only a post's own `audience` column
 * (public/friends/only_me), never the author's account-level `is_private` flag — so a
 * private account's public-audience post was just as visible to a stranger as anyone
 * else's, even though the whole point of a private account is that nothing about it
 * reaches a non-approved follower. Now the account-level gate always wins over a more
 * permissive per-post audience, mirroring User::isVisibleTo's own account gate.
 */
class PrivateAccountPostVisibilityTest extends TestCase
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
            'status' => 'published', 'published_at' => now(), 'audience' => 'public',
        ]);
    }

    private function follow(User $follower, User $following, string $status): void
    {
        DB::table('followers')->insert([
            'follower_id' => $follower->id, 'following_id' => $following->id,
            'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_private_accounts_public_post_404s_for_a_guest(): void
    {
        $bob = $this->user(['is_private' => true]);
        $post = $this->post_($bob, ['title' => 'Bobs public-audience update']);

        $this->assertFalse($post->fresh()->isVisibleTo(null));
        $this->get("/posts/{$post->slug}")->assertStatus(404);
    }

    public function test_a_private_accounts_public_post_404s_for_a_stranger(): void
    {
        $bob = $this->user(['is_private' => true]);
        $alice = $this->user();
        $post = $this->post_($bob, ['title' => 'Bobs public-audience update']);

        $this->assertFalse($post->fresh()->isVisibleTo($alice));
        $this->actingAs($alice)->get("/posts/{$post->slug}")->assertStatus(404);
        $this->actingAs($alice)->get('/')->assertOk()->assertDontSee('Bobs public-audience update');
    }

    public function test_a_private_accounts_public_post_is_visible_to_an_approved_follower(): void
    {
        $bob = $this->user(['is_private' => true]);
        $alice = $this->user();
        $post = $this->post_($bob, ['title' => 'Bobs public-audience update']);
        $this->follow($alice, $bob, 'accepted');

        $this->assertTrue($post->fresh()->isVisibleTo($alice));
        $this->actingAs($alice)->get("/posts/{$post->slug}")->assertOk()->assertSee('Bobs public-audience update');
    }

    public function test_a_private_accounts_public_post_is_not_visible_to_a_pending_follower(): void
    {
        $bob = $this->user(['is_private' => true]);
        $alice = $this->user();
        $post = $this->post_($bob, ['title' => 'Bobs public-audience update']);
        $this->follow($alice, $bob, 'pending');

        $this->assertFalse($post->fresh()->isVisibleTo($alice));
        $this->actingAs($alice)->get("/posts/{$post->slug}")->assertStatus(404);
    }

    public function test_a_private_accounts_public_post_is_always_visible_to_its_own_author(): void
    {
        $bob = $this->user(['is_private' => true]);
        $post = $this->post_($bob, ['title' => 'Bobs public-audience update']);

        $this->assertTrue($post->fresh()->isVisibleTo($bob));
        $this->actingAs($bob)->get("/posts/{$post->slug}")->assertOk()->assertSee('Bobs public-audience update');
    }

    public function test_a_public_accounts_public_post_is_unaffected(): void
    {
        $bob = $this->user();
        $post = $this->post_($bob, ['title' => 'Bobs public-audience update']);

        $this->assertTrue($post->fresh()->isVisibleTo(null));
        $this->get("/posts/{$post->slug}")->assertOk()->assertSee('Bobs public-audience update');
    }
}
