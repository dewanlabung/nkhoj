<?php

namespace Tests\Feature;

use App\Domains\Admin\Models\CustomField;
use App\Domains\QnA\Models\Question as RealQuestion;
use App\Domains\Support\Models\SupportTicket as RealSupportTicket;
use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomFieldsOnQuestionTicketAndRecipeTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $extra = []): User
    {
        $name = Str::random(8);
        $user = User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => $extra['role'] ?? 'author',
        ]);
        if ($extra) {
            $user->forceFill($extra)->save();
        }
        return $user;
    }

    // ── Question ─────────────────────────────────────────────────────────────

    public function test_question_asking_shows_and_saves_registration_custom_fields(): void
    {
        $field = CustomField::create([
            'field_for' => 'question', 'label' => 'Urgency', 'type' => 'text', 'length' => 50,
            'show_in_registration' => true, 'show_in_profile' => true, 'is_active' => true,
        ]);
        $this->actingAs($this->user());

        $this->get('/ask-question')->assertOk()->assertSee('Urgency');

        $this->post('/ask-question', [
            'title' => 'Why does this happen in Laravel?',
            'agree' => '1',
            'custom_fields' => [$field->id => 'High'],
        ])->assertRedirect();

        $question = RealQuestion::where('title', 'Why does this happen in Laravel?')->firstOrFail();
        $this->assertSame('High', $question->customFieldValueMap()[$field->id]);

        $this->get("/questions/{$question->slug}")->assertOk()->assertSee('High');
    }

    public function test_question_edit_saves_custom_fields(): void
    {
        $field = CustomField::create([
            'field_for' => 'question', 'label' => 'Urgency', 'type' => 'text', 'length' => 50, 'is_active' => true,
        ]);
        $author = $this->user();
        $question = RealQuestion::create([
            'user_id' => $author->id, 'title' => 'An existing question for editing',
            'slug' => 'an-existing-question-for-editing', 'status' => 'open',
        ]);

        $this->actingAs($author);
        $this->get("/questions/{$question->id}/edit")->assertOk()->assertSee('Urgency');

        $this->put("/questions/{$question->id}", [
            'title' => 'An existing question for editing',
            'custom_fields' => [$field->id => 'Low'],
        ])->assertRedirect();

        $this->assertSame('Low', $question->fresh()->customFieldValueMap()[$field->id]);
    }

    // ── Support ticket ───────────────────────────────────────────────────────

    public function test_ticket_creation_shows_and_saves_registration_custom_fields(): void
    {
        $field = CustomField::create([
            'field_for' => 'support_ticket', 'label' => 'Order number', 'type' => 'text', 'length' => 30,
            'show_in_registration' => true, 'show_in_profile' => true, 'is_active' => true,
        ]);
        $this->actingAs($this->user());

        $this->get('/support/create')->assertOk()->assertSee('Order number');

        $this->post('/support', [
            'subject' => 'My order never arrived',
            'body'    => 'Please help, it has been two weeks.',
            'custom_fields' => [$field->id => 'ORD-12345'],
        ])->assertRedirect();

        $ticket = RealSupportTicket::where('subject', 'My order never arrived')->firstOrFail();
        $this->assertSame('ORD-12345', $ticket->customFieldValueMap()[$field->id]);

        $this->get("/support/{$ticket->id}")->assertOk()->assertSee('ORD-12345');
    }

    public function test_ticket_creation_rolls_back_when_a_mandatory_custom_field_is_missing(): void
    {
        $field = CustomField::create([
            'field_for' => 'support_ticket', 'label' => 'Order number', 'type' => 'text', 'length' => 30,
            'show_in_registration' => true, 'is_mandatory' => true, 'is_active' => true,
        ]);
        $this->actingAs($this->user());

        $this->post('/support', [
            'subject' => 'No order number given',
            'body'    => 'Please help.',
        ])->assertSessionHasErrors("custom_fields.{$field->id}");

        $this->assertSame(0, RealSupportTicket::where('subject', 'No order number given')->count());
    }

    // ── Recipe (a Post with post_format=recipe) ──────────────────────────────

    public function test_recipe_creation_shows_and_saves_registration_custom_fields(): void
    {
        $field = CustomField::create([
            'field_for' => 'recipe', 'label' => 'Spice level', 'type' => 'text', 'length' => 30,
            'show_in_registration' => true, 'show_in_profile' => true, 'is_active' => true,
        ]);
        $category = Category::create(['slug' => 'recipe-test', 'name_en' => 'Recipe test', 'is_active' => true]);
        $this->actingAs($this->user());

        $this->get('/posts/create?format=recipe')->assertOk()->assertSee('Spice level');

        $this->post('/posts', [
            'title' => 'Spicy Momo', 'category_id' => $category->id, 'post_format' => 'recipe',
            'status' => 'published',
            'custom_fields' => [$field->id => 'Hot'],
        ])->assertRedirect();

        $post = Post::where('title', 'Spicy Momo')->firstOrFail();
        $this->assertSame('Hot', $post->customFieldValueMap()[$field->id]);

        $this->get("/posts/{$post->slug}")->assertOk()->assertSee('Hot');
    }

    public function test_recipe_creation_rolls_back_when_a_mandatory_custom_field_is_missing(): void
    {
        $field = CustomField::create([
            'field_for' => 'recipe', 'label' => 'Spice level', 'type' => 'text', 'length' => 30,
            'show_in_registration' => true, 'is_mandatory' => true, 'is_active' => true,
        ]);
        $category = Category::create(['slug' => 'recipe-test-2', 'name_en' => 'Recipe test 2', 'is_active' => true]);
        $this->actingAs($this->user());

        $this->post('/posts', [
            'title' => 'No Spice Level Given', 'category_id' => $category->id, 'post_format' => 'recipe',
            'status' => 'published',
        ])->assertSessionHasErrors("custom_fields.{$field->id}");

        $this->assertSame(0, Post::where('title', 'No Spice Level Given')->count());
    }

    public function test_an_ordinary_article_post_is_unaffected_by_recipe_custom_fields(): void
    {
        CustomField::create([
            'field_for' => 'recipe', 'label' => 'Spice level', 'type' => 'text', 'length' => 30,
            'show_in_registration' => true, 'is_mandatory' => true, 'is_active' => true,
        ]);
        $category = Category::create(['slug' => 'article-test', 'name_en' => 'Article test', 'is_active' => true]);
        $this->actingAs($this->user());

        $this->post('/posts', [
            'title' => 'An Ordinary Article', 'category_id' => $category->id, 'post_format' => 'article',
            'status' => 'published',
        ])->assertRedirect();

        $this->assertSame(1, Post::where('title', 'An Ordinary Article')->count());
    }
}
