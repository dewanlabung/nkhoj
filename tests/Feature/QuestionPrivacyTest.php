<?php

namespace Tests\Feature;

use App\Domains\QnA\Models\Question;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * is_private is written on ask (QuestionController::store() honors any is_private field a
 * caller sends, even though no form field currently renders it), and the App API's own
 * visible() helper already filters it correctly — but the website's index()/show(), its
 * related-questions, search, sitemap, and the trending_now widget never looked at it, so a
 * question marked private was fully visible everywhere except the API. Matches the API's
 * behaviour exactly (visible to no one, author included — same as the API's own visible()),
 * rather than inventing a new author-exception that doesn't exist anywhere else in the app.
 */
class QuestionPrivacyTest extends TestCase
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

    private function privateQuestion(): Question
    {
        $owner = $this->user();

        return Question::create([
            'user_id' => $owner->id,
            'title' => 'Am I eligible for the F-2-R visa given my situation',
            'slug' => 'private-question-' . Str::random(6),
            'content' => 'Sensitive personal immigration details.',
            'status' => 'open', 'is_private' => true,
        ]);
    }

    public function test_a_private_question_does_not_appear_on_the_public_questions_hub(): void
    {
        $this->privateQuestion();

        $this->get('/questions')->assertOk()->assertDontSee('eligible for the F-2-R visa');
    }

    public function test_a_private_questions_page_404s_even_for_its_own_author(): void
    {
        $question = $this->privateQuestion();
        $author = User::find($question->user_id);

        $this->actingAs($author)->get("/questions/{$question->slug}")->assertStatus(404);
    }

    public function test_a_private_questions_page_404s_for_a_guest(): void
    {
        $question = $this->privateQuestion();

        $this->get("/questions/{$question->slug}")->assertStatus(404);
    }

    public function test_a_private_question_does_not_appear_in_site_search(): void
    {
        $this->privateQuestion();

        $this->get('/search?q=eligible')->assertOk()->assertDontSee('eligible for the F-2-R visa');
    }

    public function test_a_private_question_does_not_appear_in_the_sitemap(): void
    {
        $question = $this->privateQuestion();

        $this->get('/sitemap.xml')->assertOk()->assertDontSee($question->slug);
    }

    public function test_a_private_question_does_not_appear_as_a_related_question(): void
    {
        $private = $this->privateQuestion();
        $open = Question::create([
            'user_id' => $private->user_id, 'category_id' => $private->category_id,
            'title' => 'A public question in the same category',
            'slug' => 'public-related-' . Str::random(6),
            'content' => 'Nothing sensitive here.', 'status' => 'open', 'is_private' => false,
        ]);

        $this->get("/questions/{$open->slug}")->assertOk()->assertDontSee('eligible for the F-2-R visa');
    }

    public function test_a_public_question_is_still_visible_to_everyone(): void
    {
        $owner = $this->user();
        $question = Question::create([
            'user_id' => $owner->id,
            'title' => 'Where do I register a SIM card',
            'slug' => 'public-question-' . Str::random(6),
            'content' => 'Asking openly.', 'status' => 'open', 'is_private' => false,
        ]);

        $this->get('/questions')->assertOk()->assertSee('Where do I register a SIM card');
        $this->get("/questions/{$question->slug}")->assertOk();
    }
}
