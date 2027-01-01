<?php

namespace Tests\Feature;

use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Services\PostContentCompleter;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Covers the admin "Complete with AI" action: fills SEO/FAQ/Sources from a post's own content only. */
class PostContentCompleterTest extends TestCase
{
    use DatabaseTransactions;

    private array $settingsBefore;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->settingsBefore = app(SiteSettingsService::class)->get();
        app(SiteSettingsService::class)->save(['gemini_api_key' => 'test-key'] + $this->settingsBefore);
    }

    protected function tearDown(): void
    {
        app(SiteSettingsService::class)->save($this->settingsBefore);
        parent::tearDown();
    }

    private function fakeGemini(string $text): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => $text]]]]],
        ])]);
    }

    private function admin(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);
    }

    private function incompletePost(): Post
    {
        $topic = Category::create(['slug' => 'completer-' . Str::random(6), 'name_en' => 'Completer test', 'is_active' => true]);
        return Post::create([
            'uuid' => Str::uuid(), 'author_id' => $this->admin()->id, 'category_id' => $topic->id,
            'slug' => 'completer-' . Str::random(8), 'title' => 'Danggeun Market safety',
            'status' => 'draft', 'post_format' => 'article',
            'body' => [['type' => 'paragraph', 'content' => 'Danggeun Market is a Korean secondhand app, verified by Seoulstart guides.']],
        ]);
    }

    public function test_parser_fills_body_faq_sources_and_seo_from_a_well_formed_reply(): void
    {
        $reply = <<<TXT
        SEO_TITLE: Danggeun Market Safety Guide for Nepali Families
        SEO_DESC: How to buy secondhand goods safely on Danggeun Market in Korea, with the 6 rules to avoid scams.
        BODY:
        <h2>What is Danggeun Market?</h2>
        <p>Danggeun Market is a Korean secondhand app.</p>
        FAQ:
        Q: Is Danggeun Market safe?
        A: It is generally safe if you follow verification steps.
        Q: What should I check before buying?
        A: Check the seller's verification badge.
        SOURCES:
        Seoulstart | https://seoulstart.com
        Consumer 24
        TXT;

        $this->fakeGemini($reply);
        $post = $this->incompletePost();

        $data = app(PostContentCompleter::class)->complete($post, 'test-key', 'gemini-3.8-flash');

        $this->assertStringContainsString('<h2>What is Danggeun Market?</h2>', $data['body']);
        $this->assertCount(2, $data['article_faq']);
        $this->assertSame('Is Danggeun Market safe?', $data['article_faq'][0]['q']);
        $this->assertSame(['label' => 'Seoulstart', 'url' => 'https://seoulstart.com'], $data['sources'][0]);
        $this->assertSame(['label' => 'Consumer 24'], $data['sources'][1]);
        $this->assertStringStartsWith('Danggeun Market Safety Guide', $data['seo_title']);
    }

    public function test_none_sources_leaves_sources_empty_rather_than_guessing(): void
    {
        $reply = "SEO_TITLE: Title\nSEO_DESC: Desc\nBODY:\n<p>Body</p>\nFAQ:\nQ: Q1\nA: A1\nSOURCES:\nNONE";
        $this->fakeGemini($reply);
        $post = $this->incompletePost();

        $data = app(PostContentCompleter::class)->complete($post, 'test-key', 'gemini-3.8-flash');

        $this->assertSame([], $data['sources']);
    }

    public function test_applyto_sanitizes_script_tags_before_saving(): void
    {
        $post = $this->incompletePost();
        $data = [
            'seo_title' => 'T', 'seo_desc' => 'D',
            'body' => '<h2>Ok</h2><script>bad()</script>',
            'article_faq' => [['q' => 'Q', 'a' => 'A']],
            'sources' => [['label' => 'X']],
        ];

        app(PostContentCompleter::class)->applyTo($post, $data);

        $fresh = $post->fresh();
        $this->assertSame('html', $fresh->body[0]['type']);
        $this->assertStringNotContainsString('<script>', $fresh->body[0]['content']);
        $this->assertSame('T', $fresh->seo_title);
        $this->assertSame([['q' => 'Q', 'a' => 'A']], $fresh->article_faq);
    }

    public function test_admin_can_trigger_completion_from_the_posts_list(): void
    {
        $reply = "SEO_TITLE: T\nSEO_DESC: D\nBODY:\n<p>Body</p>\nFAQ:\nQ: Q1\nA: A1\nSOURCES:\nNONE";
        $this->fakeGemini($reply);
        $post = $this->incompletePost();

        $this->actingAs($this->admin());
        $this->post("/admin/posts/{$post->id}/ai-complete")->assertRedirect();

        $this->assertSame('T', $post->fresh()->seo_title);
    }

    public function test_non_admin_cannot_trigger_completion(): void
    {
        $post = $this->incompletePost();
        $member = User::create([
            'uuid' => Str::uuid(), 'name' => 'm', 'username' => 'member-' . Str::random(6),
            'email' => Str::random(8) . '@example.com', 'password' => bcrypt('secret-pass-1'), 'role' => 'author',
        ]);

        $this->actingAs($member);
        $this->post("/admin/posts/{$post->id}/ai-complete")->assertForbidden();
    }

    public function test_missing_gemini_key_fails_gracefully_without_calling_the_api(): void
    {
        app(SiteSettingsService::class)->save(['gemini_api_key' => ''] + $this->settingsBefore);
        $post = $this->incompletePost();

        $this->actingAs($this->admin());
        $this->post("/admin/posts/{$post->id}/ai-complete")->assertRedirect();

        $this->assertNull($post->fresh()->seo_title);
    }

    public function test_complete_flagged_stops_at_the_given_limit(): void
    {
        $reply = "SEO_TITLE: T\nSEO_DESC: D\nBODY:\n<p>Body</p>\nFAQ:\nQ: Q1\nA: A1\nSOURCES:\nNONE";
        $this->fakeGemini($reply);
        $this->incompletePost();
        $this->incompletePost();
        $this->incompletePost();

        $result = app(PostContentCompleter::class)->completeFlagged('test-key', 'gemini-3.8-flash', 2);

        $this->assertSame(2, $result['done']);
        $this->assertSame(0, $result['failed']);
        $this->assertSame(2, $result['total']);
        $this->assertSame(1, Post::whereNull('seo_title')->count());
    }

    public function test_scheduled_completion_is_a_no_op_when_disabled(): void
    {
        app(SiteSettingsService::class)->save(['ai_complete_posts_enabled' => false, 'gemini_api_key' => 'test-key'] + $this->settingsBefore);
        $this->incompletePost();

        $this->artisan('ai:complete-posts')->assertExitCode(0);

        $this->assertSame(1, Post::whereNull('seo_title')->count());
    }

    public function test_scheduled_completion_fills_flagged_posts_when_enabled(): void
    {
        $reply = "SEO_TITLE: T\nSEO_DESC: D\nBODY:\n<p>Body</p>\nFAQ:\nQ: Q1\nA: A1\nSOURCES:\nNONE";
        $this->fakeGemini($reply);
        app(SiteSettingsService::class)->save(['ai_complete_posts_enabled' => true, 'gemini_api_key' => 'test-key'] + $this->settingsBefore);
        $post = $this->incompletePost();

        $this->artisan('ai:complete-posts')->assertExitCode(0);

        $this->assertSame('T', $post->fresh()->seo_title);
    }
}
