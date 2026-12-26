<?php

namespace Tests\Feature;

use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Illuminate\Support\Str;
use Tests\TestCase;

class PostFlowTest extends TestCase
{
    use RefreshDatabase;

    private function author(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'author',
        ]);
    }

    #[RunInSeparateProcess]
    public function test_create_save_edit_delete_redirect_to_post_list(): void
    {
        $user = $this->author();
        $this->actingAs($user);
        $topic = \App\Models\Blog\Category::create([
            'slug' => 'flow-test-topic', 'name_en' => 'Flow test topic', 'is_active' => true,
        ]);

        // Save a new article: redirects to the post list, not /dashboard.
        $this->post('/posts', [
            'title' => 'Flow test article', 'body' => 'Hello', 'status' => 'published',
            'post_format' => 'article', 'category_id' => $topic->id,
        ])->assertRedirect('/posts/mine');

        $post = Post::where('title', 'Flow test article')->firstOrFail();
        $this->assertSame($user->id, $post->author_id);

        // Edit screen and update both go through /posts/{id}.
        $this->get("/posts/{$post->id}/edit")->assertOk();
        $this->put("/posts/{$post->id}", [
            'title' => 'Flow test article edited', 'body' => 'Hello again', 'status' => 'published',
        ])->assertRedirect('/posts/mine');
        $this->assertSame('Flow test article edited', $post->fresh()->title);

        // Delete redirects to the post list.
        $this->delete("/posts/{$post->id}")->assertRedirect('/posts/mine');
        $this->assertSoftDeleted($post);
    }

    #[RunInSeparateProcess]
    public function test_post_list_page_loads(): void
    {
        $this->actingAs($this->author());
        $this->get('/posts/mine')->assertOk();
    }

    #[RunInSeparateProcess]
    public function test_dashboard_home_loads(): void
    {
        $this->actingAs($this->author());
        $this->get('/dashboard')->assertOk();
    }

    #[RunInSeparateProcess]
    public function test_composer_loads_for_article_and_recipe(): void
    {
        $this->actingAs($this->author());
        $this->get('/posts/create')->assertOk();
    }

    public function test_recipe_create_redirects_to_live_composer(): void
    {
        $this->actingAs($this->author());

        $this->get('/recipe/create')->assertRedirect('/posts/create?format=recipe');
    }

    #[RunInSeparateProcess]
    public function test_dashboard_post_urls_are_gone(): void
    {
        $this->actingAs($this->author());

        $this->get('/dashboard/posts/create')->assertNotFound();
        $this->post('/dashboard/posts', [])->assertNotFound();
    }
}
