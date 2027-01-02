<?php

namespace Tests\Feature;

use App\Models\Blog\Post;
use App\Models\MediaContent\Story;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Comment/Reaction/Story write endpoints used to accept a post's slug or numeric id with
 * no visibility check at all — so a stranger who merely guessed or scraped the id could
 * comment on, react to, or re-publish (as a public Story) a post they are not allowed to
 * even see: a friends-only/only_me post, a private account's post, or a post inside a
 * private Samaj. Each now 404s the same way the post's own show page already does.
 */
class PostPrivacyWritePathsTest extends TestCase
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

    public function test_a_stranger_cannot_comment_on_an_only_me_post(): void
    {
        $author = $this->user();
        $post = $this->post_($author, ['audience' => 'only_me']);
        $stranger = $this->user();

        $this->actingAs($stranger)->postJson("/posts/{$post->slug}/comments", ['body' => 'hi'])
            ->assertStatus(404);
        $this->assertSame(0, $post->comments()->count());
    }

    public function test_the_author_can_still_comment_on_their_own_only_me_post(): void
    {
        $author = $this->user();
        $post = $this->post_($author, ['audience' => 'only_me']);

        $this->actingAs($author)->postJson("/posts/{$post->slug}/comments", ['body' => 'hi'])
            ->assertOk();
        $this->assertSame(1, $post->comments()->count());
    }

    public function test_a_stranger_cannot_react_to_an_only_me_post(): void
    {
        $author = $this->user();
        $post = $this->post_($author, ['audience' => 'only_me']);
        $stranger = $this->user();

        $this->actingAs($stranger)->postJson("/react/{$post->id}", ['emoji' => 'heart'])
            ->assertStatus(404);
        $this->assertSame(0, DB::table('reactions')->where('post_id', $post->id)->count());
    }

    public function test_a_stranger_cannot_turn_a_private_accounts_post_into_a_story(): void
    {
        $bob = $this->user(['is_private' => true]);
        $post = $this->post_($bob, ['title' => 'Bobs update', 'audience' => 'public']);
        $stranger = $this->user();

        $this->actingAs($stranger)->post('/stories', ['post_id' => $post->id])
            ->assertStatus(404);
        $this->assertSame(0, Story::where('post_id', $post->id)->count());
    }

    public function test_the_author_can_turn_their_own_post_into_a_story(): void
    {
        $author = $this->user();
        $post = $this->post_($author, ['title' => 'My update']);

        $this->actingAs($author)->post('/stories', ['post_id' => $post->id])
            ->assertRedirect();
        $this->assertSame(1, Story::where('post_id', $post->id)->count());
    }

    public function test_a_stranger_cannot_turn_a_private_accounts_post_into_a_story_via_the_api(): void
    {
        $bob = $this->user(['is_private' => true]);
        $post = $this->post_($bob, ['title' => 'Bobs update', 'audience' => 'public']);
        $stranger = $this->user();
        Sanctum::actingAs($stranger, ['read', 'write']);

        $this->postJson('/api/v1/stories', ['post_id' => $post->id])
            ->assertStatus(404);
        $this->assertSame(0, Story::where('post_id', $post->id)->count());
    }
}
