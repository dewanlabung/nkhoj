<?php

namespace Tests\Feature;

use App\Domains\QnA\Models\Question;
use App\Domains\Samaj\Models\Samaj;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A question asked inside a closed/secret Samaj must be as private as its parent Samaj —
 * same bug class, and same fix, as SamajEventsTest's secret-event coverage: Q&A was scoped
 * to a Samaj via samaj_id (Phase 2), but nothing stopped it leaking through the public
 * /questions routes, search, or the API, which never looked at the parent Samaj's privacy.
 */
class SamajQuestionVisibilityTest extends TestCase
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

    private function secretSamajQuestion(): Question
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Secret Q&A Group ' . Str::random(4), 'privacy' => 'secret']);
        $samaj = Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
        $samaj->update(['module_qna' => true]);

        return Question::create([
            'user_id' => $owner->id, 'samaj_id' => $samaj->id,
            'title' => 'How do undocumented workers get medical care?',
            'slug' => 'secret-question-' . Str::random(6),
            'content' => 'Asking for a friend in a sensitive situation.', 'status' => 'open',
        ]);
    }

    public function test_a_secret_samajs_question_does_not_appear_on_the_public_questions_hub(): void
    {
        $question = $this->secretSamajQuestion();
        $this->app['auth']->guard()->logout();

        $this->get('/questions')->assertOk()->assertDontSee('undocumented workers get medical care');
    }

    public function test_a_secret_samajs_question_page_404s_for_a_non_member(): void
    {
        $question = $this->secretSamajQuestion();
        $outsider = $this->user();

        $this->actingAs($outsider)->get("/questions/{$question->slug}")->assertStatus(404);
    }

    public function test_a_secret_samajs_question_page_404s_for_a_guest(): void
    {
        $question = $this->secretSamajQuestion();
        $this->app['auth']->guard()->logout();

        $this->get("/questions/{$question->slug}")->assertStatus(404);
    }

    public function test_a_secret_samajs_question_is_visible_to_an_approved_member(): void
    {
        $question = $this->secretSamajQuestion();
        $samaj = $question->samaj;
        $member = $this->user();
        $samaj->members()->create(['user_id' => $member->id, 'status' => 'approved']);

        $this->actingAs($member)->get("/questions/{$question->slug}")->assertOk()
            ->assertSee('undocumented workers get medical care');
    }

    public function test_a_secret_samajs_question_does_not_appear_in_the_api_questions_index(): void
    {
        $question = $this->secretSamajQuestion();
        $this->app['auth']->guard()->logout();

        $this->getJson('/api/v1/questions')->assertOk()
            ->assertJsonMissing(['title' => 'How do undocumented workers get medical care?']);
    }

    public function test_a_secret_samajs_question_does_not_appear_in_site_search(): void
    {
        $question = $this->secretSamajQuestion();
        $this->app['auth']->guard()->logout();

        $this->get('/search?q=undocumented')->assertOk()->assertDontSee('undocumented workers get medical care');
    }

    public function test_a_public_samajs_question_is_still_visible_to_everyone(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Open Group ' . Str::random(4), 'privacy' => 'public']);
        $samaj = Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
        $samaj->update(['module_qna' => true]);

        $question = Question::create([
            'user_id' => $owner->id, 'samaj_id' => $samaj->id,
            'title' => 'Where to register a phone plan',
            'slug' => 'public-question-' . Str::random(6),
            'content' => 'Asking openly.', 'status' => 'open',
        ]);

        $this->app['auth']->guard()->logout();

        $this->get('/questions')->assertOk()->assertSee('Where to register a phone plan');
        $this->get("/questions/{$question->slug}")->assertOk();
    }
}
