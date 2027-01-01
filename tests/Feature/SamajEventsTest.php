<?php

namespace Tests\Feature;

use App\Domains\Events\Models\Event;
use App\Domains\Samaj\Models\Samaj;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Events wired to a Samaj (samaj_id scoping + RSVP), activating the module_events toggle
 * that previously did nothing. Mirrors how Q&A/Articles were scoped in Phase 2.
 */
class SamajEventsTest extends TestCase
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

    private function makeSamaj(User $owner): Samaj
    {
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Events Group ' . Str::random(4), 'privacy' => 'public']);
        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    public function test_hosting_an_event_inside_a_samaj_scopes_it_by_samaj_id(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['module_events' => true]);

        $this->get("/events/create?samaj={$samaj->slug}")->assertOk();

        $this->post('/events', [
            'title'      => 'Monthly Jhapali Meetup',
            'event_type' => 'in-person',
            'starts_at'  => now()->addWeek()->format('Y-m-d H:i:s'),
            'venue'      => 'Ansan Community Hall',
            'samaj_id'   => $samaj->id,
        ])->assertRedirect();

        $event = Event::where('title', 'Monthly Jhapali Meetup')->firstOrFail();
        $this->assertSame($samaj->id, $event->samaj_id);

        $this->get("/samaj/{$samaj->slug}")->assertOk()->assertSee('Monthly Jhapali Meetup');
    }

    public function test_hosting_an_event_is_rejected_when_the_samaj_disabled_the_events_module(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['module_events' => false]);

        $this->post('/events', [
            'title'      => 'Should not be scoped',
            'event_type' => 'in-person',
            'starts_at'  => now()->addWeek()->format('Y-m-d H:i:s'),
            'samaj_id'   => $samaj->id,
        ])->assertStatus(403);
    }

    public function test_a_member_can_rsvp_to_a_samaj_event_from_the_samaj_page(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $event = Event::create([
            'uuid' => Str::uuid(), 'user_id' => $owner->id, 'samaj_id' => $samaj->id,
            'title' => 'Picnic', 'slug' => 'picnic-' . Str::random(6),
            'event_type' => 'in-person', 'starts_at' => now()->addDays(3),
        ]);

        $this->post("/events/{$event->id}/attend", ['status' => 'going'])->assertRedirect();

        $this->assertDatabaseHas('event_attendees', [
            'event_id' => $event->id, 'user_id' => $owner->id, 'status' => 'going',
        ]);
        $this->assertSame(1, $event->fresh()->going_count);
    }

    public function test_past_events_do_not_show_in_the_samaj_upcoming_list(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['module_events' => true]);

        Event::create([
            'uuid' => Str::uuid(), 'user_id' => $owner->id, 'samaj_id' => $samaj->id,
            'title' => 'Old Gathering', 'slug' => 'old-gathering-' . Str::random(6),
            'event_type' => 'in-person', 'starts_at' => now()->subWeek(),
        ]);

        $this->get("/samaj/{$samaj->slug}")->assertOk()->assertDontSee('Old Gathering');
    }

    public function test_events_tab_is_hidden_when_the_module_is_off(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['module_events' => false]);

        $this->get("/samaj/{$samaj->slug}")->assertOk()->assertDontSee('Host an event');
    }

    private function secretSamajEvent(): Event
    {
        $owner = $this->user();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Secret Group ' . Str::random(4), 'privacy' => 'secret']);
        $samaj = Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
        $samaj->update(['module_events' => true]);

        return Event::create([
            'uuid' => Str::uuid(), 'user_id' => $owner->id, 'samaj_id' => $samaj->id,
            'title' => 'Undocumented Workers Meetup', 'slug' => 'secret-meetup-' . Str::random(6),
            'event_type' => 'in-person', 'starts_at' => now()->addWeek(), 'venue' => 'Ansan Community Hall',
        ]);
    }

    public function test_a_secret_samajs_event_does_not_appear_on_the_public_events_hub(): void
    {
        $event = $this->secretSamajEvent();
        $this->app['auth']->guard()->logout();

        $this->get('/events')->assertOk()->assertDontSee('Undocumented Workers Meetup');
    }

    public function test_a_secret_samajs_event_page_404s_for_a_non_member(): void
    {
        $event = $this->secretSamajEvent();
        $outsider = $this->user();

        $this->actingAs($outsider)->get("/events/{$event->slug}")->assertStatus(404);
    }

    public function test_a_secret_samajs_event_page_404s_for_a_guest(): void
    {
        $event = $this->secretSamajEvent();
        $this->app['auth']->guard()->logout();

        $this->get("/events/{$event->slug}")->assertStatus(404);
    }

    public function test_a_secret_samajs_event_is_visible_to_an_approved_member(): void
    {
        $event = $this->secretSamajEvent();
        $samaj = $event->samaj;
        $member = $this->user();
        $samaj->members()->create(['user_id' => $member->id, 'status' => 'approved']);

        $this->actingAs($member)->get("/events/{$event->slug}")->assertOk()->assertSee('Undocumented Workers Meetup');
    }

    public function test_a_secret_samajs_event_does_not_appear_in_the_api_events_index(): void
    {
        $event = $this->secretSamajEvent();
        $this->app['auth']->guard()->logout();

        $this->getJson('/api/v1/events')->assertOk()->assertJsonMissing(['title' => 'Undocumented Workers Meetup']);
    }
}
