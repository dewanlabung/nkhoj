<?php

namespace Tests\Feature;

use App\Domains\Account\Services\BlockService;
use App\Domains\Account\Services\FollowService;
use App\Models\Blog\Post;
use App\Models\UserEngagement\Conversation;
use App\Models\UserEngagement\ConversationParticipant;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Person-to-person blocking: stored one-directional (only the blocker's row),
 * read as mutual everywhere — feed/search (Post::scopeVisibleTo), single post
 * (Post::isVisibleTo), profile (User::isVisibleTo), comments, reactions,
 * follow, and direct messages. See the social-graph skill's block pattern.
 */
class BlockingTest extends TestCase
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

    private function blockService(): BlockService
    {
        return app(BlockService::class);
    }

    // --- Core symmetric check -------------------------------------------------

    public function test_a_block_is_symmetric_whichever_side_blocked(): void
    {
        $alice = $this->user();
        $bob = $this->user();
        $this->blockService()->block($alice, $bob->id);

        $this->assertTrue($alice->hasBlockRelationshipWith($bob->id));
        $this->assertTrue($bob->hasBlockRelationshipWith($alice->id));
        $this->assertTrue($alice->hasBlocked($bob->id));
        $this->assertFalse($bob->hasBlocked($alice->id));
        $this->assertTrue($bob->isBlockedBy($alice->id));
    }

    public function test_blocking_yourself_is_a_no_op(): void
    {
        $alice = $this->user();
        $this->blockService()->block($alice, $alice->id);

        $this->assertSame(0, DB::table('blocks')->count());
    }

    // --- Post feed/single-post visibility, both directions --------------------

    public function test_a_blockers_post_is_hidden_from_the_blocked_user_in_a_feed_query(): void
    {
        $alice = $this->user();
        $post = $this->post_($alice);
        $bob = $this->user();
        $this->blockService()->block($alice, $bob->id);

        $this->assertFalse(Post::visibleTo($bob)->whereKey($post->id)->exists());
        $this->assertFalse($post->isVisibleTo($bob));
    }

    public function test_a_blocked_users_post_is_hidden_from_the_blocker_in_a_feed_query(): void
    {
        $alice = $this->user();
        $bob = $this->user();
        $post = $this->post_($bob);
        $this->blockService()->block($alice, $bob->id);

        $this->assertFalse(Post::visibleTo($alice)->whereKey($post->id)->exists());
        $this->assertFalse($post->isVisibleTo($alice));
    }

    public function test_a_blocked_users_post_404s_on_the_single_post_page_both_ways(): void
    {
        $alice = $this->user();
        $post = $this->post_($alice);
        $bob = $this->user();
        $this->blockService()->block($alice, $bob->id);

        $this->actingAs($bob)->get("/posts/{$post->slug}")->assertNotFound();
        $this->actingAs($alice)->get("/posts/{$post->slug}")->assertOk();
    }

    public function test_site_search_does_not_surface_a_blocked_users_post(): void
    {
        $alice = $this->user();
        $post = $this->post_($alice, ['title' => 'UniqueSearchableTitle' . Str::random(4)]);
        $bob = $this->user();

        // The query text itself is echoed back into the search box, so assert on the
        // result's link (its slug) rather than the title, which equals the query here.
        $this->actingAs($bob)->get('/search?q=' . $post->title)->assertSee("/posts/{$post->slug}", false);

        $this->blockService()->block($alice, $bob->id);
        $this->actingAs($bob)->get('/search?q=' . $post->title)->assertDontSee("/posts/{$post->slug}", false);
    }

    // --- Profile page, both directions -----------------------------------------

    public function test_the_blocked_user_gets_a_plain_404_on_the_blockers_profile(): void
    {
        $alice = $this->user();
        $bob = $this->user();
        $this->blockService()->block($alice, $bob->id);

        $this->actingAs($bob)->get("/profile/{$alice->username}")->assertNotFound();
    }

    public function test_the_blocker_sees_a_blocked_view_with_unblock_on_the_blocked_users_profile(): void
    {
        $alice = $this->user();
        $bob = $this->user();
        $this->blockService()->block($alice, $bob->id);

        $this->actingAs($alice)->get("/profile/{$bob->username}")
            ->assertOk()->assertSee('Unblock');
    }

    // --- Comments / reactions, both directions ----------------------------------

    public function test_a_blocked_user_cannot_comment_on_the_blockers_post(): void
    {
        $alice = $this->user();
        $post = $this->post_($alice);
        $bob = $this->user();
        $this->blockService()->block($alice, $bob->id);

        $this->actingAs($bob)->postJson("/posts/{$post->slug}/comments", ['body' => 'hi'])->assertStatus(404);
        $this->assertSame(0, $post->comments()->count());
    }

    public function test_a_blocker_cannot_comment_on_the_blocked_users_post(): void
    {
        $alice = $this->user();
        $bob = $this->user();
        $post = $this->post_($bob);
        $this->blockService()->block($alice, $bob->id);

        $this->actingAs($alice)->postJson("/posts/{$post->slug}/comments", ['body' => 'hi'])->assertStatus(404);
    }

    public function test_a_blocked_user_cannot_react_to_the_blockers_post(): void
    {
        $alice = $this->user();
        $post = $this->post_($alice);
        $bob = $this->user();
        $this->blockService()->block($alice, $bob->id);

        $this->actingAs($bob)->postJson("/react/{$post->id}", ['emoji' => '👍'])->assertStatus(404);
        $this->assertSame(0, $post->reactions()->count());
    }

    // --- Follow interaction -------------------------------------------------

    public function test_blocking_removes_an_existing_accepted_follow_both_ways(): void
    {
        $alice = $this->user();
        $bob = $this->user();
        DB::table('followers')->insert([
            ['follower_id' => $alice->id, 'following_id' => $bob->id, 'status' => 'accepted', 'created_at' => now(), 'updated_at' => now()],
            ['follower_id' => $bob->id, 'following_id' => $alice->id, 'status' => 'accepted', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->blockService()->block($alice, $bob->id);

        $this->assertSame(0, DB::table('followers')->count());
    }

    public function test_blocking_cancels_a_pending_follow_request_either_direction(): void
    {
        $alice = $this->user(['is_private' => true]);
        $bob = $this->user();
        DB::table('followers')->insert([
            'follower_id' => $bob->id, 'following_id' => $alice->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->blockService()->block($alice, $bob->id);

        $this->assertSame(0, DB::table('followers')->count());
    }

    public function test_follow_toggle_refuses_a_blocked_pair(): void
    {
        $alice = $this->user();
        $bob = $this->user();
        $this->blockService()->block($alice, $bob->id);

        $action = app(FollowService::class)->toggle($bob, $alice->id);

        $this->assertSame('blocked', $action);
        $this->assertSame(0, DB::table('followers')->count());
    }

    // --- Direct messages, both directions ---------------------------------------

    public function test_a_blocked_user_cannot_start_a_conversation_with_the_blocker(): void
    {
        $alice = $this->user();
        $bob = $this->user();
        $this->blockService()->block($alice, $bob->id);

        $this->actingAs($bob)->postJson('/inbox/start', ['user_id' => $alice->id])->assertStatus(403);
    }

    public function test_a_blocker_cannot_message_in_an_existing_conversation_after_blocking(): void
    {
        $alice = $this->user();
        $bob = $this->user();
        $conversation = Conversation::create(['uuid' => Str::uuid()]);
        ConversationParticipant::create(['conversation_id' => $conversation->id, 'user_id' => $alice->id]);
        ConversationParticipant::create(['conversation_id' => $conversation->id, 'user_id' => $bob->id]);

        $this->blockService()->block($alice, $bob->id);

        $this->actingAs($alice)->postJson("/inbox/{$conversation->id}/send", ['body' => 'hello'])->assertStatus(403);
        $this->actingAs($bob)->postJson("/inbox/{$conversation->id}/send", ['body' => 'hello'])->assertStatus(403);
    }

    // --- Block/unblock endpoints ----------------------------------------------

    public function test_a_user_can_block_and_unblock_another_via_the_web_endpoints(): void
    {
        $alice = $this->user();
        $bob = $this->user();

        $this->actingAs($alice)->post("/users/{$bob->id}/block")->assertRedirect();
        $this->assertTrue($alice->hasBlocked($bob->id));

        $this->actingAs($alice)->post("/users/{$bob->id}/unblock")->assertRedirect();
        $this->assertFalse($alice->fresh()->hasBlocked($bob->id));
    }

    public function test_a_user_cannot_block_themselves(): void
    {
        $alice = $this->user();

        $this->actingAs($alice)->post("/users/{$alice->id}/block");

        $this->assertSame(0, DB::table('blocks')->count());
    }

    public function test_the_blocked_users_list_page_shows_only_accounts_i_blocked(): void
    {
        $alice = $this->user();
        $bob = $this->user();
        $carol = $this->user();
        $this->blockService()->block($alice, $bob->id);
        $this->blockService()->block($carol, $alice->id); // carol blocked alice — must not appear on alice's list

        $this->actingAs($alice)->get('/account/blocked-users')
            ->assertOk()->assertSee($bob->username)->assertDontSee($carol->username);
    }

    // --- App API ----------------------------------------------------------------

    public function test_the_api_blocks_and_hides_a_profile_both_ways(): void
    {
        \Laravel\Sanctum\Sanctum::actingAs($a = $this->user(), ['read', 'write']);
        $bob = $this->user();

        $this->postJson("/api/v1/users/{$bob->id}/block")->assertOk()->assertJson(['action' => 'blocked']);
        $this->assertTrue($a->hasBlocked($bob->id));

        $this->getJson("/api/v1/users/{$bob->username}")->assertStatus(404);

        \Laravel\Sanctum\Sanctum::actingAs($bob, ['read', 'write']);
        $this->getJson("/api/v1/users/{$a->username}")->assertStatus(404);
    }
}
