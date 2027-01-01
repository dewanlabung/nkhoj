<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\Comment;
use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Covers the admin "Suggest AI reply" action: drafts a reply for the admin to review, never posts it themselves. */
class CommentReplySuggesterTest extends TestCase
{
    use DatabaseTransactions;

    private array $settingsBefore;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->settingsBefore = app(SiteSettingsService::class)->get();
        app(SiteSettingsService::class)->save(['gemini_api_key' => 'test-key', 'ai_comment_reply_enabled' => true] + $this->settingsBefore);
    }

    protected function tearDown(): void
    {
        app(SiteSettingsService::class)->save($this->settingsBefore);
        parent::tearDown();
    }

    private function admin(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);
    }

    private function reader(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'reader',
        ]);
    }

    private function comment(): Comment
    {
        $topic = Category::create(['slug' => 'comment-suggest-' . Str::random(6), 'name_en' => 'Comment test', 'is_active' => true]);
        $author = $this->admin();
        $post = Post::create([
            'uuid' => Str::uuid(), 'author_id' => $author->id, 'category_id' => $topic->id,
            'slug' => 'comment-suggest-' . Str::random(8), 'title' => 'E-9 visa renewal steps',
            'status' => 'published', 'post_format' => 'article', 'published_at' => now(),
            'body' => [['type' => 'paragraph', 'content' => 'Steps to renew an E-9 visa.']],
        ]);
        return Comment::create([
            'post_id' => $post->id, 'user_id' => $this->reader()->id,
            'body' => 'Can I renew my visa if my contract ends next month?', 'is_approved' => true,
        ]);
    }

    public function test_admin_receives_a_drafted_reply_as_json(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'You can usually start the renewal process before your contract ends — check with your employer.']]]]],
        ])]);
        $comment = $this->comment();

        $response = $this->actingAs($this->admin())->post("/admin/comments/{$comment->id}/suggest-reply");

        $response->assertOk();
        $response->assertJsonStructure(['reply']);
        $this->assertStringContainsString('renewal process', $response->json('reply'));
    }

    public function test_suggestion_never_creates_a_comment(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'A suggested reply.']]]]],
        ])]);
        $comment = $this->comment();
        $before = Comment::count();

        $this->actingAs($this->admin())->post("/admin/comments/{$comment->id}/suggest-reply");

        $this->assertSame($before, Comment::count());
    }

    public function test_non_admin_cannot_request_a_suggestion(): void
    {
        $comment = $this->comment();

        $this->actingAs($this->reader())->post("/admin/comments/{$comment->id}/suggest-reply")->assertForbidden();
    }

    public function test_missing_gemini_key_fails_gracefully_without_calling_the_api(): void
    {
        app(SiteSettingsService::class)->save(['gemini_api_key' => ''] + $this->settingsBefore);
        $comment = $this->comment();

        $response = $this->actingAs($this->admin())->post("/admin/comments/{$comment->id}/suggest-reply");

        $response->assertStatus(422);
        $response->assertJsonStructure(['error']);
    }

    public function test_ai_reply_button_shows_for_admin_only_when_enabled(): void
    {
        $comment = $this->comment();
        $post = $comment->post;

        $this->actingAs($this->admin())->get('/posts/' . $post->slug)->assertSee('AI जवाफ');

        app(SiteSettingsService::class)->save(['ai_comment_reply_enabled' => false] + $this->settingsBefore);
        $this->actingAs($this->admin())->get('/posts/' . $post->slug)->assertDontSee('AI जवाफ');

        app(SiteSettingsService::class)->save(['ai_comment_reply_enabled' => true] + $this->settingsBefore);
        $this->actingAs($this->reader())->get('/posts/' . $post->slug)->assertDontSee('AI जवाफ');
    }

    public function test_disabled_in_settings_refuses_without_calling_the_api(): void
    {
        app(SiteSettingsService::class)->save(['ai_comment_reply_enabled' => false, 'gemini_api_key' => 'test-key'] + $this->settingsBefore);
        $comment = $this->comment();

        $response = $this->actingAs($this->admin())->post("/admin/comments/{$comment->id}/suggest-reply");

        $response->assertStatus(422);
        $response->assertJsonStructure(['error']);
    }
}
