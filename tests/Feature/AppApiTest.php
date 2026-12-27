<?php

namespace Tests\Feature;

use App\Domains\Admin\Models\CustomField;
use App\Models\Support\SupportTicket;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AppApiTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $extra = []): User
    {
        $name = Str::random(8);
        $user = User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'author',
        ]);
        if ($extra) {
            $user->forceFill($extra)->save();
        }
        return $user;
    }

    public function test_two_factor_account_needs_a_code(): void
    {
        $user = $this->user(['two_factor_enabled' => true, 'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP')]);
        $login = ['email' => $user->email, 'password' => 'secret-pass-1', 'device_name' => 't'];

        $this->postJson('/api/v1/auth/token', $login)->assertStatus(401)->assertJson(['two_factor_required' => true]);
        $this->postJson('/api/v1/auth/token', $login + ['code' => '000000x'])->assertStatus(401);
        $code = (new \PragmaRX\Google2FA\Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP');
        $this->postJson('/api/v1/auth/token', $login + ['code' => $code])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_creating_needs_a_write_token(): void
    {
        $this->postJson('/api/v1/questions', ['title' => 'Daycare question'])->assertStatus(401);
        Sanctum::actingAs($this->user(), ['read']);
        $this->postJson('/api/v1/questions', ['title' => 'Daycare question'])->assertStatus(403);
    }

    public function test_question_and_answer_flow_keeps_anonymity(): void
    {
        Sanctum::actingAs($this->user(), ['read', 'write']);
        $q = $this->postJson('/api/v1/questions', ['title' => 'Daycare question', 'is_anonymous' => true])
            ->assertStatus(201)->json('data');
        $this->postJson("/api/v1/questions/{$q['id']}/answers", ['content' => 'Apply at the district office.'])->assertStatus(201);

        $this->getJson("/api/v1/questions/{$q['slug']}")->assertOk()
            ->assertJsonPath('data.author', null)->assertJsonPath('data.answers_count', 1);
        $this->getJson('/api/v1/questions')->assertJsonCount(1, 'data');
    }

    public function test_event_recipe_and_post_are_published(): void
    {
        Sanctum::actingAs($this->user(), ['read', 'write']);

        $this->postJson('/api/v1/events', [
            'title' => 'Parents meetup', 'event_type' => 'in-person', 'starts_at' => '2030-01-01T12:00:00+09:00',
        ])->assertStatus(201);
        // 12:00 in Korea is 08:45 in Nepal, the site's zone.
        $this->assertStringContainsString('08:45', DB::table('events')->value('starts_at'));

        $this->postJson('/api/v1/recipes', [
            'title' => 'दाल भात', 'difficulty' => 'easy', 'ingredients' => ['rice'], 'steps' => ['cook'],
        ])->assertStatus(201);

        $category = DB::table('categories')->value('id') ?? DB::table('categories')->insertGetId(['slug' => 'life', 'name_en' => 'Life']);
        $slug = $this->postJson('/api/v1/posts', [
            'title' => 'Hello', 'body' => "<script>x</script>\nsecond", 'category_id' => $category,
        ])->assertStatus(201)->json('data.slug');
        $this->getJson('/api/v1/posts')->assertOk()->assertJsonPath('data.0.title', 'Hello');
        // Stored as-is; the website escapes it with {{ }} when it renders the page, not here.
        $this->getJson("/api/v1/posts/$slug")->assertOk()
            ->assertJsonPath('data.body.0.content', '<script>x</script>');
    }

    public function test_forgot_password_does_not_reveal_accounts(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $known = $this->postJson('/api/v1/auth/forgot-password', ['login' => $this->user()->email])->assertOk()->json();
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['login' => 'nobody@example.com'])->assertOk()->json();
        $this->assertSame($known, $unknown);
    }

    public function test_browsing_does_not_use_up_the_sign_in_limit(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->getJson('/api/v1/posts')->assertOk();
        }
        $user = $this->user();
        $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'secret-pass-1', 'device_name' => 't'])->assertOk();
    }

    public function test_question_api_saves_and_shows_custom_fields(): void
    {
        $field = CustomField::create([
            'field_for' => 'question', 'label' => 'Urgency', 'type' => 'text', 'length' => 50,
            'show_in_registration' => true, 'show_in_profile' => true, 'is_active' => true,
        ]);
        Sanctum::actingAs($this->user(), ['read', 'write']);

        $q = $this->postJson('/api/v1/questions', [
            'title' => 'Daycare question', 'custom_fields' => [$field->id => 'High'],
        ])->assertStatus(201)->json('data');

        $this->getJson("/api/v1/questions/{$q['slug']}")->assertOk()
            ->assertJsonPath('data.custom_fields.0.value', 'High');
        $this->getJson("/api/v1/me/questions/{$q['id']}")->assertOk()
            ->assertJsonPath('data.custom_fields.0.value', 'High');

        $this->patchJson("/api/v1/questions/{$q['id']}", ['custom_fields' => [$field->id => 'Low']])->assertOk();
        $this->getJson("/api/v1/me/questions/{$q['id']}")->assertOk()
            ->assertJsonPath('data.custom_fields.0.value', 'Low');
    }

    public function test_question_api_rejects_a_missing_mandatory_custom_field(): void
    {
        $field = CustomField::create([
            'field_for' => 'question', 'label' => 'Urgency', 'type' => 'text', 'length' => 50,
            'is_mandatory' => true, 'is_active' => true,
        ]);
        Sanctum::actingAs($this->user(), ['read', 'write']);

        $this->postJson('/api/v1/questions', ['title' => 'No urgency given'])
            ->assertStatus(422)->assertJsonValidationErrors("custom_fields.{$field->id}");
        $this->assertSame(0, DB::table('questions')->where('title', 'No urgency given')->count());
    }

    public function test_recipe_api_saves_and_shows_custom_fields(): void
    {
        $field = CustomField::create([
            'field_for' => 'recipe', 'label' => 'Spice level', 'type' => 'text', 'length' => 30,
            'show_in_registration' => true, 'show_in_profile' => true, 'is_active' => true,
        ]);
        Sanctum::actingAs($this->user(), ['read', 'write']);

        $recipe = $this->postJson('/api/v1/recipes', [
            'title' => 'Spicy Momo', 'difficulty' => 'easy', 'custom_fields' => [$field->id => 'Hot'],
        ])->assertStatus(201)->json('data');

        $this->getJson("/api/v1/recipes/{$recipe['slug']}")->assertOk()
            ->assertJsonPath('data.custom_fields.0.value', 'Hot');
        $this->getJson("/api/v1/me/recipes/{$recipe['id']}")->assertOk()
            ->assertJsonPath('data.custom_fields.0.value', 'Hot');

        $this->patchJson("/api/v1/recipes/{$recipe['id']}", ['custom_fields' => [$field->id => 'Mild']])->assertOk();
        $this->getJson("/api/v1/me/recipes/{$recipe['id']}")->assertOk()
            ->assertJsonPath('data.custom_fields.0.value', 'Mild');
    }

    public function test_recipe_api_rejects_a_missing_mandatory_custom_field(): void
    {
        $field = CustomField::create([
            'field_for' => 'recipe', 'label' => 'Spice level', 'type' => 'text', 'length' => 30,
            'is_mandatory' => true, 'is_active' => true,
        ]);
        Sanctum::actingAs($this->user(), ['read', 'write']);

        $this->postJson('/api/v1/recipes', ['title' => 'No Spice Level', 'difficulty' => 'easy'])
            ->assertStatus(422)->assertJsonValidationErrors("custom_fields.{$field->id}");
        $this->assertSame(0, DB::table('recipes')->where('title', 'No Spice Level')->count());
    }

    public function test_support_ticket_api_create_list_show_and_reply(): void
    {
        $field = CustomField::create([
            'field_for' => 'support_ticket', 'label' => 'Order number', 'type' => 'text', 'length' => 30,
            'show_in_registration' => true, 'is_active' => true,
        ]);
        Sanctum::actingAs($this->user(), ['read', 'write']);

        $ticket = $this->postJson('/api/v1/tickets', [
            'subject' => 'My order never arrived', 'body' => 'It has been two weeks.',
            'custom_fields' => [$field->id => 'ORD-12345'],
        ])->assertStatus(201)->json('data');

        $this->getJson('/api/v1/me/tickets')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/me/tickets/{$ticket['id']}")->assertOk()
            ->assertJsonPath('data.subject', 'My order never arrived')
            ->assertJsonPath('data.custom_fields.0.value', 'ORD-12345');

        $this->postJson("/api/v1/tickets/{$ticket['id']}/replies", ['body' => 'Any update?'])->assertStatus(201);
        $this->getJson("/api/v1/me/tickets/{$ticket['id']}")->assertOk()
            ->assertJsonCount(1, 'data.replies')
            ->assertJsonPath('data.replies.0.is_staff', false);

        $other = $this->user();
        Sanctum::actingAs($other, ['read', 'write']);
        $this->getJson("/api/v1/me/tickets/{$ticket['id']}")->assertStatus(403);
    }

    public function test_support_ticket_api_rejects_a_missing_mandatory_custom_field(): void
    {
        $field = CustomField::create([
            'field_for' => 'support_ticket', 'label' => 'Order number', 'type' => 'text', 'length' => 30,
            'is_mandatory' => true, 'is_active' => true,
        ]);
        Sanctum::actingAs($this->user(), ['read', 'write']);

        $this->postJson('/api/v1/tickets', ['subject' => 'No order number', 'body' => 'Please help.'])
            ->assertStatus(422)->assertJsonValidationErrors("custom_fields.{$field->id}");
        $this->assertSame(0, SupportTicket::where('subject', 'No order number')->count());
    }
}
