<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The /samaj hub's FB Groups / Sngine-style list layout: a left-rail nav (desktop) plus
 * a single-column list of rows, replacing the previous 2-column card grid.
 */
class SamajHubLayoutTest extends TestCase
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

    public function test_hub_lists_a_samaj_as_a_row_with_its_name_and_member_count(): void
    {
        $owner = $this->user();
        $this->actingAs($owner)->post('/samaj', ['name' => 'Layout Test Group', 'privacy' => 'public']);
        $samaj = Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();

        $this->get('/samaj')
            ->assertOk()
            ->assertSee('Layout Test Group')
            ->assertSee('1 members');
    }

    public function test_hub_shows_the_left_rail_nav_labels(): void
    {
        $owner = $this->user();

        $this->actingAs($owner)->get('/samaj')
            ->assertOk()
            ->assertSee('All Samaj')
            ->assertSee('Featured')
            ->assertSee('My Samaj')
            ->assertSee('Invited');
    }

    public function test_guest_does_not_see_member_only_nav_items(): void
    {
        $this->get('/samaj')
            ->assertOk()
            ->assertSee('All Samaj')
            ->assertDontSee('Featured')
            ->assertDontSee('My Samaj')
            ->assertDontSee('Invited');
    }

    public function test_empty_state_still_shows_when_there_are_no_samaj(): void
    {
        $this->get('/samaj')
            ->assertOk()
            ->assertSee('No Samaj yet.');
    }
}
