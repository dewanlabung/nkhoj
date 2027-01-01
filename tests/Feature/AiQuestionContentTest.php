<?php

namespace Tests\Feature;

use App\Domains\QnA\Models\AiQuestionTopic;
use App\Domains\QnA\Models\Question;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiQuestionContentTest extends TestCase
{
    use RefreshDatabase;

    private ?string $settingsBackup = null;
    private string $settingsPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settingsPath = storage_path('app/site_settings.json');
        $this->settingsBackup = File::exists($this->settingsPath) ? File::get($this->settingsPath) : null;
    }

    protected function tearDown(): void
    {
        if ($this->settingsBackup === null) {
            File::delete($this->settingsPath);
        } else {
            File::put($this->settingsPath, $this->settingsBackup);
        }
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

    public function test_admin_can_add_a_question_topic_defaulting_to_nepali_and_weekly(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/ai-content/question-topics', [
            'keyword' => 'renewing E-9 visa',
        ])->assertRedirect('/admin/ai-content?tab=questions');

        $topic = AiQuestionTopic::where('keyword', 'renewing E-9 visa')->firstOrFail();
        $this->assertSame('ne', $topic->language);
        $this->assertSame('weekly', $topic->frequency);
        $this->assertTrue($topic->is_active);
    }

    public function test_non_admin_cannot_add_toggle_or_delete_a_question_topic(): void
    {
        $reader = $this->reader();
        $topic = AiQuestionTopic::create(['keyword' => 'Test', 'frequency' => 'weekly', 'is_active' => true]);

        $this->actingAs($reader)->post('/admin/ai-content/question-topics', ['keyword' => 'X'])->assertForbidden();
        $this->actingAs($reader)->post("/admin/ai-content/question-topics/{$topic->id}/toggle")->assertForbidden();
        $this->actingAs($reader)->delete("/admin/ai-content/question-topics/{$topic->id}")->assertForbidden();
        $this->assertDatabaseHas('ai_question_topics', ['id' => $topic->id, 'is_active' => true]);
    }

    public function test_toggle_flips_is_active(): void
    {
        $admin = $this->admin();
        $topic = AiQuestionTopic::create(['keyword' => 'Test', 'frequency' => 'weekly', 'is_active' => true]);

        $this->actingAs($admin)->post("/admin/ai-content/question-topics/{$topic->id}/toggle")->assertRedirect();

        $this->assertFalse($topic->fresh()->is_active);
    }

    public function test_deleting_a_topic_does_not_delete_questions_it_already_generated(): void
    {
        $admin = $this->admin();
        $topic = AiQuestionTopic::create(['keyword' => 'Test', 'frequency' => 'weekly', 'is_active' => true]);
        $question = Question::create([
            'user_id' => $admin->id, 'title' => 'AI Question', 'slug' => 'ai-question-' . Str::random(5),
            'content' => 'Body', 'ai_question_topic_id' => $topic->id, 'status' => 'pending',
        ]);

        $this->actingAs($admin)->delete("/admin/ai-content/question-topics/{$topic->id}")->assertRedirect();

        $this->assertDatabaseHas('questions', ['id' => $question->id]);
        $this->assertNull($question->fresh()->ai_question_topic_id);
    }

    public function test_admin_can_publish_a_draft_question(): void
    {
        $admin = $this->admin();
        $topic = AiQuestionTopic::create(['keyword' => 'Test', 'frequency' => 'weekly', 'is_active' => true]);
        $question = Question::create([
            'user_id' => $admin->id, 'title' => 'AI Question', 'slug' => 'ai-question-' . Str::random(5),
            'content' => 'Body', 'ai_question_topic_id' => $topic->id, 'status' => 'pending',
        ]);

        $this->actingAs($admin)->post("/admin/ai-content/question-drafts/{$question->id}/publish")->assertRedirect();

        $this->assertSame('open', $question->fresh()->status);
    }

    public function test_admin_can_delete_a_draft_question(): void
    {
        $admin = $this->admin();
        $topic = AiQuestionTopic::create(['keyword' => 'Test', 'frequency' => 'weekly', 'is_active' => true]);
        $question = Question::create([
            'user_id' => $admin->id, 'title' => 'AI Question', 'slug' => 'ai-question-' . Str::random(5),
            'content' => 'Body', 'ai_question_topic_id' => $topic->id, 'status' => 'pending',
        ]);

        $this->actingAs($admin)->delete("/admin/ai-content/question-drafts/{$question->id}")->assertRedirect();

        $this->assertSoftDeleted('questions', ['id' => $question->id]);
    }

    public function test_ai_question_settings_save_enabled_flag_and_daily_limit(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/ai-content/settings', [
            'ai_question_enabled' => '1',
            'ai_question_daily_limit' => '12',
        ])->assertRedirect('/admin/ai-content?tab=settings');

        $settings = app(\App\Services\SiteSettingsService::class)->get();
        $this->assertTrue($settings['ai_question_enabled']);
        $this->assertSame(12, $settings['ai_question_daily_limit']);
    }

    public function test_ai_content_page_shows_the_question_section(): void
    {
        $admin = $this->admin();
        AiQuestionTopic::create(['keyword' => 'renewing E-9 visa', 'frequency' => 'weekly', 'is_active' => true]);

        $response = $this->actingAs($admin)->get('/admin/ai-content');

        $response->assertOk();
        $response->assertSee('Question Topics');
        $response->assertSee('renewing E-9 visa');
    }

    public function test_published_ai_question_shows_the_ai_suggested_badge(): void
    {
        $admin = $this->admin();
        $topic = AiQuestionTopic::create(['keyword' => 'Test', 'frequency' => 'weekly', 'is_active' => true]);
        $question = Question::create([
            'user_id' => $admin->id, 'title' => 'AI Question Title', 'slug' => 'ai-question-' . Str::random(5),
            'content' => 'Body', 'ai_question_topic_id' => $topic->id, 'status' => 'open',
        ]);

        $response = $this->get("/questions/{$question->slug}");

        $response->assertOk();
        $response->assertSee('AI-suggested topic');
    }

    public function test_human_question_does_not_show_the_ai_suggested_badge(): void
    {
        $user = $this->reader();
        $question = Question::create([
            'user_id' => $user->id, 'title' => 'Human Question Title', 'slug' => 'human-question-' . Str::random(5),
            'content' => 'Body', 'status' => 'open',
        ]);

        $response = $this->get("/questions/{$question->slug}");

        $response->assertOk();
        $response->assertDontSee('AI-suggested topic');
    }

    public function test_generate_command_does_nothing_when_module_disabled(): void
    {
        app(\App\Services\SiteSettingsService::class)->save(['gemini_api_key' => 'fake-key', 'ai_question_enabled' => false]);
        AiQuestionTopic::create(['keyword' => 'renewing E-9 visa', 'frequency' => 'weekly', 'is_active' => true]);
        User::create([
            'uuid' => Str::uuid(), 'name' => 'Sys', 'username' => 'sysadmin',
            'email' => 'sysadmin@example.com', 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);

        $this->artisan('ai:generate-questions')->assertExitCode(0);

        $this->assertDatabaseCount('questions', 0);
    }

    public function test_generate_command_creates_a_pending_question_from_a_faked_gemini_response(): void
    {
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => implode("\n", [
                'TITLE: Can I switch employers on an E-9 visa?',
                'CONTENT: I have been working at the same factory for 6 months.',
                'TAGS: e9-visa, employer-change',
            ])]]]]],
        ])]);
        app(\App\Services\SiteSettingsService::class)->save(['gemini_api_key' => 'fake-key', 'ai_question_enabled' => true, 'ai_question_daily_limit' => 5]);
        AiQuestionTopic::create(['keyword' => 'E-9 visa', 'language' => 'en', 'frequency' => 'weekly', 'is_active' => true]);
        User::create([
            'uuid' => Str::uuid(), 'name' => 'Sys', 'username' => 'sysadmin',
            'email' => 'sysadmin@example.com', 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);

        $this->artisan('ai:generate-questions')->assertExitCode(0);

        $question = Question::where('title', 'Can I switch employers on an E-9 visa?')->firstOrFail();
        $this->assertSame('pending', $question->status);
        $this->assertNotNull($question->ai_question_topic_id);
    }

    public function test_generate_command_stops_once_the_daily_limit_is_reached(): void
    {
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => implode("\n", [
                'TITLE: A Question',
                'CONTENT: Body text.',
                'TAGS: t',
            ])]]]]],
        ])]);
        app(\App\Services\SiteSettingsService::class)->save(['gemini_api_key' => 'fake-key', 'ai_question_enabled' => true, 'ai_question_daily_limit' => 1]);
        AiQuestionTopic::create(['keyword' => 'Topic A', 'language' => 'en', 'frequency' => 'weekly', 'is_active' => true]);
        AiQuestionTopic::create(['keyword' => 'Topic B', 'language' => 'en', 'frequency' => 'weekly', 'is_active' => true]);
        User::create([
            'uuid' => Str::uuid(), 'name' => 'Sys', 'username' => 'sysadmin',
            'email' => 'sysadmin@example.com', 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);

        $this->artisan('ai:generate-questions')->assertExitCode(0);

        $this->assertDatabaseCount('questions', 1);
    }
}
