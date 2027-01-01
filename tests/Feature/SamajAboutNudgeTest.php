<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajMember;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The Wall tab's About card and the admin-only nudge for a thin Mission/Goals. */
class SamajAboutNudgeTest extends TestCase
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

    private function makeSamaj(User $owner, array $overrides = []): Samaj
    {
        $this->actingAs($owner);
        $this->post('/samaj', array_merge(['name' => 'About Group ' . Str::random(4), 'privacy' => 'public'], $overrides));
        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    public function test_admin_sees_the_nudge_when_mission_is_thin(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, ['mission' => 'Connecting']);

        $response = $this->get("/samaj/{$samaj->slug}");

        $response->assertOk();
        $response->assertSee('looks thin');
    }

    public function test_admin_sees_no_nudge_once_mission_and_goals_are_filled_in(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, [
            'mission' => 'Helping Jhapali workers in Ansan find housing and answer EPS questions',
            'goals' => 'Hold a monthly meetup and build a directory of trusted local services',
        ]);

        $response = $this->get("/samaj/{$samaj->slug}");

        $response->assertOk();
        $response->assertDontSee('looks thin');
        $response->assertSee('Helping Jhapali workers');
    }

    public function test_non_admin_member_never_sees_the_nudge(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, ['mission' => 'Connecting']);
        $member = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $member->id, 'status' => 'approved']);

        $this->actingAs($member);
        $response = $this->get("/samaj/{$samaj->slug}");

        $response->assertOk();
        $response->assertDontSee('looks thin');
    }

    public function test_about_card_is_not_shown_when_nothing_is_set(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $response = $this->get("/samaj/{$samaj->slug}");

        $response->assertOk();
        $response->assertDontSee('About ' . $samaj->name);
    }
}
