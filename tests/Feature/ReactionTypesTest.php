<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\ReactionType;
use App\Models\Blog\Category;
use App\Models\Blog\Comment;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReactionTypesTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $extra = []): User
    {
        $name = Str::random(8);
        $user = User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => $extra['role'] ?? 'author',
        ]);
        if ($extra) {
            $user->forceFill($extra)->save();
        }
        return $user;
    }

    public function test_the_six_defaults_are_seeded_and_active(): void
    {
        $this->assertSame(6, ReactionType::count());
        $this->assertSame(['heart', 'laugh', 'wow', 'sad', 'angry', 'amazing'], ReactionType::activeKeys());
    }

    public function test_admin_can_add_edit_disable_and_delete_a_reaction(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get('/admin/reactions')->assertOk();

        $this->post('/admin/reactions', [
            'key' => 'clap', 'label_en' => 'Clap', 'label_ne' => 'ताली', 'emoji' => '👏',
        ])->assertRedirect();
        $reaction = ReactionType::where('key', 'clap')->firstOrFail();
        $this->assertTrue($reaction->is_active);

        $this->patch("/admin/reactions/{$reaction->id}", [
            'key' => 'clap', 'label_en' => 'Applause', 'label_ne' => 'ताली', 'emoji' => '👏', 'sort_order' => 1,
        ])->assertRedirect();
        $this->assertSame('Applause', $reaction->fresh()->label_en);

        $this->post("/admin/reactions/{$reaction->id}/toggle")->assertRedirect();
        $this->assertFalse($reaction->fresh()->is_active);
        $this->assertNotContains('clap', ReactionType::activeKeys());

        $this->delete("/admin/reactions/{$reaction->id}")->assertRedirect();
        $this->assertNull(ReactionType::find($reaction->id));
    }

    public function test_the_last_enabled_reaction_cannot_be_disabled_or_deleted(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $this->actingAs($admin);

        // Disable 5 of the 6 seeded reactions, leaving exactly one active.
        $all = ReactionType::orderBy('id')->get();
        foreach ($all->slice(0, 5) as $r) {
            $r->update(['is_active' => false]);
        }
        $last = $all->last();
        $this->assertTrue($last->fresh()->is_active);

        $this->post("/admin/reactions/{$last->id}/toggle")
            ->assertRedirect()
            ->assertSessionHasErrors('is_active');
        $this->assertTrue($last->fresh()->is_active, 'the last active reaction must stay enabled');

        $this->delete("/admin/reactions/{$last->id}")
            ->assertRedirect()
            ->assertSessionHasErrors('is_active');
        $this->assertNotNull(ReactionType::find($last->id), 'the last active reaction must not be deleted');
    }

    public function test_a_non_admin_cannot_reach_the_reactions_admin_page(): void
    {
        $this->actingAs($this->user())->get('/admin/reactions')->assertForbidden();
    }

    public function test_post_reaction_is_validated_against_the_db_backed_types(): void
    {
        $category = Category::create(['slug' => 'rx-test', 'name_en' => 'Rx test', 'is_active' => true]);
        $author = $this->user();
        $post = Post::create([
            'uuid' => Str::uuid(), 'author_id' => $author->id, 'category_id' => $category->id, 'title' => 'Reaction test post',
            'slug' => 'reaction-test-post', 'status' => 'published', 'published_at' => now(),
        ]);

        $this->postJson("/react/{$post->id}", ['emoji' => 'laugh'])
            ->assertOk()
            ->assertJsonPath('action', 'added')
            ->assertJsonPath('counts.laugh', 1);

        ReactionType::where('key', 'laugh')->update(['is_active' => false]);

        // An existing reaction key that is now disabled falls back to the first active key
        // (as a guest, changing a reaction's emoji, not removing it, reports 'toggled').
        $this->postJson("/react/{$post->id}", ['emoji' => 'not-a-real-key'])
            ->assertOk()
            ->assertJsonPath('action', 'toggled')
            ->assertJsonPath('counts.heart', 1);
    }

    public function test_comment_reaction_is_validated_against_the_db_backed_types(): void
    {
        $category = Category::create(['slug' => 'rx-test2', 'name_en' => 'Rx test 2', 'is_active' => true]);
        $author = $this->user();
        $post = Post::create([
            'uuid' => Str::uuid(), 'author_id' => $author->id, 'category_id' => $category->id, 'title' => 'Reaction test post 2',
            'slug' => 'reaction-test-post-2', 'status' => 'published', 'published_at' => now(),
        ]);
        $comment = Comment::create(['post_id' => $post->id, 'user_id' => $author->id, 'body' => 'Nice post', 'is_approved' => true]);

        $this->actingAs($author);

        $this->postJson("/comments/{$comment->id}/react", ['emoji' => '👍'])->assertStatus(422);
        $this->postJson("/comments/{$comment->id}/react", ['emoji' => 'heart'])
            ->assertOk()
            ->assertJsonPath('counts.heart', 1);
    }

    public function test_app_api_lists_active_reaction_types_in_order(): void
    {
        $this->getJson('/api/v1/reaction-types')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'heart')
            ->assertJsonCount(6, 'data');
    }

    public function test_post_show_page_renders_the_reaction_and_comment_pickers(): void
    {
        $author = $this->user();
        $category = Category::create(['slug' => 'show-test', 'name_en' => 'Show test', 'is_active' => true]);
        $post = Post::create([
            'uuid' => Str::uuid(), 'author_id' => $author->id, 'category_id' => $category->id,
            'title' => 'Show test post', 'slug' => 'show-test-post', 'status' => 'published', 'published_at' => now(),
        ]);
        Comment::create(['post_id' => $post->id, 'user_id' => $author->id, 'body' => 'Nice!', 'is_approved' => true]);

        $this->get('/posts/show-test-post')
            ->assertOk()
            ->assertSee('मन पर्यो', false) // the heart reaction's Nepali label, from the DB, not hardcoded
            ->assertSee('Nice!');
    }
}
