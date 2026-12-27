<?php

namespace Tests\Feature;

use App\Domains\Admin\Models\CustomField;
use App\Domains\Events\Models\Event as RealEvent;
use App\Domains\Place\Models\SocialPage;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomFieldsOnPageEventAndRegistrationTest extends TestCase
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

    public function test_page_owner_can_save_a_custom_field_from_settings_and_it_shows_on_the_page(): void
    {
        $field = CustomField::create([
            'field_for' => 'page', 'label' => 'Founded', 'type' => 'text', 'length' => 20,
            'show_in_profile' => true, 'is_active' => true,
        ]);
        $owner = $this->user();
        $page = SocialPage::create([
            'uuid' => Str::uuid(), 'user_id' => $owner->id, 'name' => 'Test Biz',
            'slug' => 'test-biz', 'status' => 'active', 'is_active' => true,
        ]);

        $this->actingAs($owner);

        $this->get("/pages/{$page->slug}/settings")->assertOk()->assertSee('Founded');

        $this->put("/pages/{$page->slug}/settings", [
            'name' => 'Test Biz',
            'custom_fields' => [$field->id => '2020'],
        ])->assertRedirect();

        $this->assertSame('2020', $page->customFieldValueMap()[$field->id]);

        $this->get("/pages/{$page->slug}")->assertOk()->assertSee('2020');
    }

    public function test_a_non_manager_cannot_update_a_pages_settings(): void
    {
        $field = CustomField::create([
            'field_for' => 'page', 'label' => 'Founded', 'type' => 'text', 'length' => 20, 'is_active' => true,
        ]);
        $owner  = $this->user();
        $page   = SocialPage::create([
            'uuid' => Str::uuid(), 'user_id' => $owner->id, 'name' => 'Test Biz 2',
            'slug' => 'test-biz-2', 'status' => 'active', 'is_active' => true,
        ]);
        $stranger = $this->user();

        $this->actingAs($stranger)
            ->put("/pages/{$page->slug}/settings", ['name' => 'Hacked', 'custom_fields' => [$field->id => 'x']])
            ->assertForbidden();
    }

    public function test_event_creation_shows_and_saves_registration_custom_fields(): void
    {
        $field = CustomField::create([
            'field_for' => 'event', 'label' => 'Dress code', 'type' => 'text', 'length' => 50,
            'show_in_registration' => true, 'show_in_profile' => true, 'is_active' => true,
        ]);
        $user = $this->user();
        $this->actingAs($user);

        $this->get('/events/create')->assertOk()->assertSee('Dress code');

        $this->post('/events', [
            'title' => 'Launch Party', 'event_type' => 'in-person', 'starts_at' => now()->addDay(),
            'custom_fields' => [$field->id => 'Smart casual'],
        ])->assertRedirect();

        $event = RealEvent::where('title', 'Launch Party')->firstOrFail();
        $this->assertSame('Smart casual', $event->customFieldValueMap()[$field->id]);

        $this->get("/events/{$event->slug}")->assertOk()->assertSee('Smart casual');
    }

    public function test_event_creation_rolls_back_when_a_mandatory_custom_field_is_missing(): void
    {
        $field = CustomField::create([
            'field_for' => 'event', 'label' => 'Dress code', 'type' => 'text', 'length' => 50,
            'show_in_registration' => true, 'is_mandatory' => true, 'is_active' => true,
        ]);
        $this->actingAs($this->user());

        $this->post('/events', [
            'title' => 'No Dress Code Party', 'event_type' => 'in-person', 'starts_at' => now()->addDay(),
        ])->assertSessionHasErrors("custom_fields.{$field->id}");

        $this->assertSame(0, RealEvent::where('title', 'No Dress Code Party')->count(), 'the event must not be created when a mandatory custom field is missing');
    }

    public function test_registration_shows_and_saves_registration_custom_fields(): void
    {
        $field = CustomField::create([
            'field_for' => 'user', 'label' => 'How did you hear about us?', 'type' => 'text', 'length' => 100,
            'show_in_registration' => true, 'is_active' => true,
        ]);

        $this->get('/register')->assertOk()->assertSee('How did you hear about us?');

        $this->post('/register', [
            'name' => 'New Signup', 'username' => 'newsignup99', 'email' => 'newsignup99@example.com',
            'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
            'country_code' => array_key_first(config('countries')),
            'custom_fields' => [$field->id => 'A friend'],
        ])->assertRedirect('/dashboard');

        $user = User::where('username', 'newsignup99')->firstOrFail();
        $this->assertSame('A friend', $user->customFieldValueMap()[$field->id]);
    }

    public function test_registration_rolls_back_when_a_mandatory_custom_field_is_missing(): void
    {
        $field = CustomField::create([
            'field_for' => 'user', 'label' => 'Referral code', 'type' => 'text', 'length' => 20,
            'show_in_registration' => true, 'is_mandatory' => true, 'is_active' => true,
        ]);

        $this->post('/register', [
            'name' => 'Blocked Signup', 'username' => 'blockedsignup', 'email' => 'blockedsignup@example.com',
            'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
            'country_code' => array_key_first(config('countries')),
        ])->assertSessionHasErrors("custom_fields.{$field->id}");

        $this->assertSame(0, User::where('username', 'blockedsignup')->count(), 'the account must not be created when a mandatory custom field is missing');
    }
}
