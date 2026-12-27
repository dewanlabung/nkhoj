<?php

namespace Tests\Feature;

use App\Domains\Admin\Models\CustomField;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomFieldsTest extends TestCase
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

    public function test_admin_can_create_a_field_and_see_it_listed(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get('/admin/custom-fields')->assertOk();

        // The admin form checks "Show on Profile" by default; a submit always sends the
        // checkbox's actual state, so the request includes it explicitly here too.
        $this->post('/admin/custom-fields', [
            'field_for' => 'user', 'label' => 'Occupation', 'type' => 'text', 'length' => 50,
            'show_in_profile' => '1',
        ])->assertRedirect();

        $field = CustomField::where('label', 'Occupation')->firstOrFail();
        $this->assertSame('user', $field->field_for);
        $this->assertTrue($field->is_active);
        $this->assertTrue($field->show_in_profile);
        $this->assertFalse($field->is_mandatory);
    }

    public function test_select_field_requires_options(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $this->actingAs($admin);

        $this->post('/admin/custom-fields', [
            'field_for' => 'user', 'label' => 'Favorite color', 'type' => 'select', 'length' => 50,
        ])->assertSessionHasErrors('select_options');
    }

    public function test_a_non_admin_cannot_reach_the_custom_fields_admin_page(): void
    {
        $this->actingAs($this->user())->get('/admin/custom-fields')->assertForbidden();
    }

    public function test_user_can_save_and_see_their_custom_field_on_their_profile(): void
    {
        $field = CustomField::create([
            'field_for' => 'user', 'label' => 'Occupation', 'type' => 'text', 'length' => 50,
            'show_in_profile' => true, 'is_active' => true,
        ]);
        $user = $this->user();
        $this->actingAs($user);

        $this->get('/account/personal-info')->assertOk()->assertSee('Occupation');

        $this->patch('/account/custom-fields', [
            'custom_fields' => [$field->id => 'Journalist'],
        ])->assertRedirect();

        $this->assertSame('Journalist', $user->customFieldValueMap()[$field->id]);

        $this->get("/profile/{$user->username}")->assertOk()->assertSee('Journalist');
    }

    public function test_mandatory_field_is_enforced(): void
    {
        $field = CustomField::create([
            'field_for' => 'user', 'label' => 'Occupation', 'type' => 'text', 'length' => 50,
            'is_mandatory' => true, 'is_active' => true,
        ]);
        $user = $this->user();
        $this->actingAs($user);

        $this->patch('/account/custom-fields', [
            'custom_fields' => [$field->id => ''],
        ])->assertSessionHasErrors("custom_fields.{$field->id}");
    }

    public function test_value_over_the_field_length_is_rejected(): void
    {
        $field = CustomField::create([
            'field_for' => 'user', 'label' => 'Nickname', 'type' => 'text', 'length' => 5,
            'is_active' => true,
        ]);
        $user = $this->user();
        $this->actingAs($user);

        $this->patch('/account/custom-fields', [
            'custom_fields' => [$field->id => 'way too long for five chars'],
        ])->assertSessionHasErrors("custom_fields.{$field->id}");
    }

    public function test_deleting_a_field_deletes_saved_values(): void
    {
        $field = CustomField::create([
            'field_for' => 'user', 'label' => 'Occupation', 'type' => 'text', 'length' => 50, 'is_active' => true,
        ]);
        $user = $this->user();
        $user->customFieldValues()->create(['custom_field_id' => $field->id, 'value' => 'Journalist']);

        $admin = $this->user(['role' => 'admin']);
        $this->actingAs($admin)->delete("/admin/custom-fields/{$field->id}")->assertRedirect();

        $this->assertSame(0, $user->customFieldValues()->count());
    }

    public function test_app_api_lists_fields_and_saves_the_members_own_values(): void
    {
        $field = CustomField::create([
            'field_for' => 'user', 'label' => 'Occupation', 'type' => 'text', 'length' => 50,
            'is_mandatory' => false, 'is_active' => true,
        ]);

        $this->getJson('/api/v1/custom-fields?for=user')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Occupation');

        $user = $this->user();
        $token = $user->createToken('t', ['write'])->plainTextToken;

        $this->withHeader('Authorization', "Bearer $token")
            ->putJson('/api/v1/me/custom-fields', ['fields' => [$field->id => 'Journalist']])
            ->assertOk()
            ->assertJsonPath('data.0.value', 'Journalist');
    }
}
