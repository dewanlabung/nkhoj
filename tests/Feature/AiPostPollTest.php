<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\AiPostTopic;
use App\Domains\Blog\Models\Poll;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Covers the per-topic "attach a poll" opt-in on AI-generated posts. */
class AiPostPollTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);
    }

    private function fakeGeminiResponse(string $text): void
    {
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => $text]]]]],
        ])]);
    }

    private function articleWithPoll(): string
    {
        return implode("\n", [
            'TITLE: EPS Renewal Tips',
            'EXCERPT: A short summary.',
            'BODY:',
            'Paragraph one about EPS renewal.',
            'Paragraph two with more detail.',
            'FAQ:',
            'Q: When should I apply?',
            'A: Before your visa expires.',
            'POLL_QUESTION: Have you renewed your EPS visa before?',
            'POLL_OPTIONS:',
            '- Yes, once',
            '- Yes, multiple times',
            '- No, this is my first time',
            'TAGS: eps, visa',
        ]);
    }

    public function test_topic_with_attach_poll_creates_a_poll_and_shortcode_block(): void
    {
        $this->fakeGeminiResponse($this->articleWithPoll());
        app(SiteSettingsService::class)->save(['gemini_api_key' => 'fake-key']);
        AiPostTopic::create(['keyword' => 'EPS visa renewal', 'language' => 'en', 'frequency' => 'weekly', 'is_active' => true, 'attach_poll' => true]);
        $this->admin();

        $this->artisan('ai:generate-posts')->assertExitCode(0);

        $post = Post::where('title', 'EPS Renewal Tips')->firstOrFail();
        $poll = Poll::where('post_id', $post->id)->firstOrFail();
        $this->assertSame('Have you renewed your EPS visa before?', $poll->question);
        $this->assertCount(3, $poll->options);

        $shortcodeBlocks = collect($post->body)->filter(
            fn ($b) => is_string($b['content'] ?? null) && preg_match('/^\s*\[poll:' . $poll->id . '\]\s*$/', $b['content'])
        );
        $this->assertCount(1, $shortcodeBlocks);
    }

    public function test_topic_without_attach_poll_creates_no_poll_even_if_gemini_includes_one(): void
    {
        $this->fakeGeminiResponse($this->articleWithPoll());
        app(SiteSettingsService::class)->save(['gemini_api_key' => 'fake-key']);
        AiPostTopic::create(['keyword' => 'EPS visa renewal', 'language' => 'en', 'frequency' => 'weekly', 'is_active' => true, 'attach_poll' => false]);
        $this->admin();

        $this->artisan('ai:generate-posts')->assertExitCode(0);

        $post = Post::where('title', 'EPS Renewal Tips')->firstOrFail();
        $this->assertDatabaseCount('polls', 0);
        $shortcodeBlocks = collect($post->body)->filter(
            fn ($b) => is_string($b['content'] ?? null) && str_contains($b['content'], '[poll:')
        );
        $this->assertCount(0, $shortcodeBlocks);
    }

    public function test_admin_can_toggle_attach_poll_when_adding_a_topic(): void
    {
        $this->actingAs($this->admin())->post('/admin/ai-content/topics', [
            'keyword' => 'Visa news',
            'attach_poll' => '1',
        ])->assertRedirect('/admin/ai-content?tab=posts');

        $topic = AiPostTopic::where('keyword', 'Visa news')->firstOrFail();
        $this->assertTrue($topic->attach_poll);
    }

    public function test_attach_poll_defaults_to_false_when_not_checked(): void
    {
        $this->actingAs($this->admin())->post('/admin/ai-content/topics', [
            'keyword' => 'Visa news',
        ])->assertRedirect('/admin/ai-content?tab=posts');

        $topic = AiPostTopic::where('keyword', 'Visa news')->firstOrFail();
        $this->assertFalse($topic->attach_poll);
    }
}
