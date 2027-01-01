<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Notification\Models\Notification;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A newly-approved member gets one consolidated "Welcome to {Samaj}" notification
 * (see SamajWelcome) instead of a separate join-approved ping plus a separate
 * buddy-assigned ping piling up on the same approval.
 */
class SamajWelcomeNotificationTest extends TestCase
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

    private function makeSamaj(User $owner, array $attrs = [], string $privacy = 'public'): Samaj
    {
        $this->actingAs($owner);
        $this->post('/samaj', array_merge(['name' => 'Welcome Group ' . Str::random(4), 'privacy' => $privacy], $attrs));
        $samaj = Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
        if ($attrs) {
            $samaj->update($attrs);
        }

        return $samaj;
    }

    public function test_joining_a_public_samaj_sends_exactly_one_notification_to_the_newcomer(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, [], 'public');

        $newcomer = $this->user();
        $this->actingAs($newcomer)->post("/samaj/{$samaj->slug}/join")->assertRedirect();

        $this->assertSame(1, Notification::where('user_id', $newcomer->id)->count());
        $this->assertDatabaseHas('notifications', ['user_id' => $newcomer->id, 'type' => 'samaj_welcome']);
    }

    public function test_admin_approving_a_pending_member_sends_exactly_one_notification(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, [], 'closed');

        $newcomer = $this->user();
        $this->actingAs($newcomer)->post("/samaj/{$samaj->slug}/join")->assertRedirect();

        $this->actingAs($owner)->post("/samaj/{$samaj->slug}/members/{$newcomer->id}/approve")->assertRedirect();

        $this->assertSame(1, Notification::where('user_id', $newcomer->id)->count());
        $this->assertDatabaseHas('notifications', ['user_id' => $newcomer->id, 'type' => 'samaj_welcome']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $newcomer->id, 'type' => 'samaj_join_approved']);
    }

    public function test_welcome_message_names_the_assigned_buddy(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, [], 'public');
        $this->actingAs($owner)->post("/samaj/{$samaj->slug}/buddy"); // owner opts in as buddy

        $newcomer = $this->user();
        $this->actingAs($newcomer)->post("/samaj/{$samaj->slug}/join")->assertRedirect();

        $notification = Notification::where('user_id', $newcomer->id)->where('type', 'samaj_welcome')->firstOrFail();
        $this->assertStringContainsString($owner->name, $notification->data['message']);
    }

    public function test_welcome_message_points_to_resources_and_chapters_when_those_modules_are_on(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, ['module_resources' => true, 'module_chapters' => true], 'public');

        $newcomer = $this->user();
        $this->actingAs($newcomer)->post("/samaj/{$samaj->slug}/join")->assertRedirect();

        $notification = Notification::where('user_id', $newcomer->id)->where('type', 'samaj_welcome')->firstOrFail();
        $this->assertStringContainsString('Resources', $notification->data['message']);
        $this->assertStringContainsString('Chapters', $notification->data['message']);
    }

    public function test_accepting_an_invite_also_sends_the_consolidated_welcome(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, [], 'closed');

        $invitee = $this->user();
        $this->actingAs($owner)->post("/samaj/{$samaj->slug}/invite", ['username' => $invitee->username])->assertRedirect();

        $this->actingAs($invitee)->post("/samaj/{$samaj->slug}/join")->assertRedirect(); // accept via join, per SamajController::join()

        // One samaj_invite notification from the invite itself, plus exactly one
        // consolidated samaj_welcome from accepting it — not a second buddy ping.
        $this->assertSame(1, Notification::where('user_id', $invitee->id)->where('type', 'samaj_welcome')->count());
    }

    public function test_api_join_also_sends_the_consolidated_welcome(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, [], 'public');

        $newcomer = $this->user();
        Sanctum::actingAs($newcomer, ['read', 'write']);
        $this->postJson("/api/v1/samaj/{$samaj->slug}/join")->assertOk();

        $this->assertSame(1, Notification::where('user_id', $newcomer->id)->count());
        $this->assertDatabaseHas('notifications', ['user_id' => $newcomer->id, 'type' => 'samaj_welcome']);
    }
}
