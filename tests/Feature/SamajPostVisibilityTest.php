<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\Post;
use App\Domains\Samaj\Models\Samaj;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * An article published inside a closed/secret Samaj must be as private as its parent
 * Samaj — same bug class as SamajEventsTest/SamajQuestionVisibilityTest: Articles were
 * scoped to a Samaj via samaj_id (Phase 2), but Post::isVisibleTo/scopeVisibleTo only
 * ever checked the "audience" (public/friends) column, never the parent Samaj's privacy,
 * so a closed/secret Samaj's public-audience article was fully visible on /posts, the
 * homepage, the blog hub, search, sitemap and widgets.
 */
class SamajPostVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'author',
        ]);
    }

    private function secretSamajPost(): Post
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Secret Article Group ' . Str::random(4), 'privacy' => 'secret']);
        $samaj = Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
        $samaj->update(['module_articles' => true]);

        return Post::create([
            'uuid' => Str::uuid(), 'author_id' => $owner->id, 'samaj_id' => $samaj->id,
            'slug' => 'secret-article-' . Str::random(6),
            'title' => 'How our Samaj handled a housing scam',
            'body' => [['type' => 'paragraph', 'content' => 'Sensitive details about members.']],
            'status' => 'published', 'audience' => 'public', 'published_at' => now(),
        ]);
    }

    public function test_a_secret_samajs_article_does_not_appear_on_the_public_posts_index(): void
    {
        $this->secretSamajPost();
        $this->app['auth']->guard()->logout();

        $this->get('/posts')->assertDontSee('housing scam');
    }

    public function test_a_secret_samajs_article_404s_for_a_non_member(): void
    {
        $post = $this->secretSamajPost();
        $outsider = $this->user();

        $this->actingAs($outsider)->get("/posts/{$post->slug}")->assertStatus(404);
    }

    public function test_a_secret_samajs_article_404s_for_a_guest(): void
    {
        $post = $this->secretSamajPost();
        $this->app['auth']->guard()->logout();

        $this->get("/posts/{$post->slug}")->assertStatus(404);
    }

    public function test_a_secret_samajs_article_is_visible_to_an_approved_member(): void
    {
        $post = $this->secretSamajPost();
        $samaj = $post->samaj;
        $member = $this->user();
        $samaj->members()->create(['user_id' => $member->id, 'status' => 'approved']);

        $this->actingAs($member)->get("/posts/{$post->slug}")->assertOk()
            ->assertSee('housing scam');
    }

    public function test_a_secret_samajs_article_does_not_appear_in_the_homepage_feed(): void
    {
        $this->secretSamajPost();
        $this->app['auth']->guard()->logout();

        $this->get('/')->assertDontSee('housing scam');
    }

    public function test_a_secret_samajs_article_does_not_appear_on_the_blog_hub(): void
    {
        $this->secretSamajPost();
        $this->app['auth']->guard()->logout();

        $this->get('/blog')->assertDontSee('housing scam');
    }

    public function test_a_secret_samajs_article_does_not_appear_in_site_search(): void
    {
        $this->secretSamajPost();
        $this->app['auth']->guard()->logout();

        $this->get('/search?q=housing')->assertOk()->assertDontSee('housing scam');
    }

    public function test_a_secret_samajs_article_does_not_appear_in_the_api_posts_index(): void
    {
        $this->secretSamajPost();
        $this->app['auth']->guard()->logout();

        $this->getJson('/api/v1/posts')->assertOk()
            ->assertJsonMissing(['title' => 'How our Samaj handled a housing scam']);
    }

    public function test_a_secret_samajs_article_404s_on_the_api_show_for_a_guest(): void
    {
        $post = $this->secretSamajPost();
        $this->app['auth']->guard()->logout();

        $this->getJson("/api/v1/posts/{$post->slug}")->assertStatus(404);
    }

    public function test_a_secret_samajs_article_does_not_appear_in_the_sitemap(): void
    {
        $post = $this->secretSamajPost();
        $this->app['auth']->guard()->logout();

        $this->get('/sitemap.xml')->assertOk()->assertDontSee($post->slug);
    }

    public function test_a_public_samajs_article_is_still_visible_to_everyone(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Open Article Group ' . Str::random(4), 'privacy' => 'public']);
        $samaj = Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
        $samaj->update(['module_articles' => true]);

        $post = Post::create([
            'uuid' => Str::uuid(), 'author_id' => $owner->id, 'samaj_id' => $samaj->id,
            'slug' => 'public-article-' . Str::random(6),
            'title' => 'Where to find a Nepali grocery store',
            'body' => [['type' => 'paragraph', 'content' => 'Open to everyone.']],
            'status' => 'published', 'audience' => 'public', 'published_at' => now(),
        ]);

        $this->app['auth']->guard()->logout();

        $this->get("/posts/{$post->slug}")->assertOk();
    }
}
