<?php

namespace Tests\Feature;

use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Support\TrustedHtml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Covers the "scrambled HTML" bug: pasting a full HTML article into the plain-text composer
 * used to explode it into escaped per-line paragraph blocks, so every tag showed as literal
 * text on the post page. Editors/admins now get it rendered as trusted HTML; everyone else
 * keeps the old safe escaped behaviour, which must never regress into a stored-XSS hole.
 */
class PostHtmlBodyTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => $role,
        ]);
    }

    private function topic(): Category
    {
        return Category::create(['slug' => 'html-test-' . Str::random(6), 'name_en' => 'HTML test', 'is_active' => true]);
    }

    public function test_editor_pasted_html_renders_as_real_markup(): void
    {
        $this->actingAs($editor = $this->user('editor'));
        $html = "<h2>दाङ्गुन मार्केट के हो?</h2>\n<p>यो एउटा <strong>प्रयोग गरिएको सामान</strong> बेच्ने एप हो।</p>\n<ol><li>पहिलो नियम</li><li>दोस्रो नियम</li></ol>";

        $this->post('/posts', [
            'title' => 'HTML render test', 'body' => $html, 'status' => 'published',
            'post_format' => 'article', 'category_id' => $this->topic()->id,
        ])->assertRedirect('/posts/mine');

        $post = Post::where('title', 'HTML render test')->firstOrFail();
        $this->assertSame('html', $post->body[0]['type']);

        $response = $this->get('/posts/' . $post->slug);
        $response->assertOk();
        $response->assertSee('<h2>दाङ्गुन मार्केट के हो?</h2>', false);
        $response->assertSee('<strong>प्रयोग गरिएको सामान</strong>', false);
        $response->assertDontSee('&lt;h2&gt;', false);
    }

    public function test_plain_author_pasting_html_still_gets_it_escaped(): void
    {
        $this->actingAs($this->user('author'));
        $html = "<h2>Not an editor</h2>\n<script>alert(1)</script>";

        $this->post('/posts', [
            'title' => 'Author html test', 'body' => $html, 'status' => 'published',
            'post_format' => 'article', 'category_id' => $this->topic()->id,
        ])->assertRedirect('/posts/mine');

        $post = Post::where('title', 'Author html test')->firstOrFail();
        $this->assertSame('paragraph', $post->body[0]['type']);

        $response = $this->get('/posts/' . $post->slug);
        $response->assertOk();
        $response->assertDontSee('<script>alert(1)</script>', false);
        $response->assertSee('&lt;h2&gt;Not an editor&lt;/h2&gt;', false);
    }

    public function test_sanitizer_strips_script_and_event_handlers(): void
    {
        $dirty = '<p onclick="evil()">Hi</p><script>bad()</script><a href="javascript:evil()">link</a>';
        $clean = TrustedHtml::sanitize($dirty);

        $this->assertStringNotContainsString('<script>', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
    }

    public function test_faq_renders_with_json_ld_and_sources_list(): void
    {
        $this->actingAs($this->user('editor'));
        $post = Post::create([
            'uuid' => Str::uuid(), 'author_id' => auth()->id(), 'category_id' => $this->topic()->id,
            'slug' => 'faq-test-' . Str::random(6), 'title' => 'FAQ test', 'status' => 'published',
            'post_format' => 'article', 'published_at' => now(),
            'body' => [['type' => 'paragraph', 'content' => 'Intro']],
            'article_faq' => [['q' => 'के हो यो?', 'a' => 'यो एउटा उदाहरण हो।']],
            'sources' => [['label' => 'Consumer 24', 'url' => 'https://consumer.go.kr']],
        ]);

        $response = $this->get('/posts/' . $post->slug);
        $response->assertOk();
        $response->assertSee('FAQPage', false);
        $response->assertSee('के हो यो?');
        $response->assertSee('Consumer 24');
    }

    public function test_a_members_markup_never_runs_in_readers_browsers(): void
    {
        $this->actingAs($this->user('author'));
        $this->post('/posts', [
            'title' => 'Sneaky markup', 'body' => '<p><img src=x onerror=alert(1)></p>', 'status' => 'published',
            'post_format' => 'article', 'category_id' => $this->topic()->id,
        ])->assertRedirect('/posts/mine');

        $this->get('/posts/' . Post::where('title', 'Sneaky markup')->firstOrFail()->slug)
            ->assertOk()->assertDontSee('<img src=x onerror', false)->assertDontSee('<img src="x" onerror', false);
    }

    public function test_sanitizer_is_not_fooled_by_unusual_spellings(): void
    {
        foreach ([
            '<img src=x onerror=alert(1)>', '<div><svg/onload=alert(1)></div>', '<a href="&#106;avascript:alert(1)">x</a>',
            "<a href=\"java\tscript:alert(1)\">x</a>", '<a href=javascript:alert(1)>x</a>', '<p/onclick=alert(1)>x</p>',
            '<scr<script></script>ipt>alert(1)</script>', '<meta http-equiv="refresh" content="0;url=//evil.example">',
        ] as $attack) {
            $clean = TrustedHtml::sanitize($attack);
            $this->assertDoesNotMatchRegularExpression('/<[^>]*(\son\w+=|javascript:|<script|<svg|<meta)/i', $clean, $attack);
        }
    }
}
