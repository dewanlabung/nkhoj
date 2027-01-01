<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Services\BuddyPairing;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Lightweight new-member buddy welcome, per the owner's explicit choice: no DM system
 * exists in NKHOJ, so this only notifies a new member and one opted-in buddy about
 * each other — it never opens a conversation.
 */
class SamajBuddyWelcomeTest extends TestCase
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

    private function makeSamaj(User $owner, string $privacy = 'public'): Samaj
    {
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Buddy Group ' . Str::random(4), 'privacy' => $privacy]);
        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    public function test_member_can_opt_in_and_out_of_being_a_buddy(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $this->post("/samaj/{$samaj->slug}/buddy")->assertRedirect();
        $this->assertDatabaseHas('samaj_members', ['samaj_id' => $samaj->id, 'user_id' => $owner->id, 'is_buddy' => 1]);

        $this->post("/samaj/{$samaj->slug}/buddy")->assertRedirect();
        $this->assertDatabaseHas('samaj_members', ['samaj_id' => $samaj->id, 'user_id' => $owner->id, 'is_buddy' => 0]);
    }

    public function test_joining_a_public_samaj_pairs_the_newcomer_with_an_opted_in_buddy(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, 'public');
        $this->post("/samaj/{$samaj->slug}/buddy"); // owner opts in as buddy

        $newcomer = $this->user();
        $this->actingAs($newcomer);
        $this->post("/samaj/{$samaj->slug}/join")->assertRedirect();

        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'samaj_buddy_assigned']);
        $this->assertDatabaseHas('notifications', ['user_id' => $newcomer->id, 'type' => 'samaj_buddy_assigned']);
    }

    public function test_admin_approving_a_pending_member_also_pairs_a_buddy(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, 'closed');
        $this->post("/samaj/{$samaj->slug}/buddy"); // owner opts in as buddy

        $newcomer = $this->user();
        $this->actingAs($newcomer);
        $this->post("/samaj/{$samaj->slug}/join")->assertRedirect();
        $this->assertDatabaseHas('samaj_members', ['samaj_id' => $samaj->id, 'user_id' => $newcomer->id, 'status' => 'pending']);

        $this->actingAs($owner);
        $this->post("/samaj/{$samaj->slug}/members/{$newcomer->id}/approve")->assertRedirect();

        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'samaj_buddy_assigned']);
        $this->assertDatabaseHas('notifications', ['user_id' => $newcomer->id, 'type' => 'samaj_buddy_assigned']);
    }

    public function test_no_buddy_notification_when_nobody_opted_in(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, 'public');

        $newcomer = $this->user();
        $this->actingAs($newcomer);
        $this->post("/samaj/{$samaj->slug}/join")->assertRedirect();

        $this->assertDatabaseMissing('notifications', ['user_id' => $newcomer->id, 'type' => 'samaj_buddy_assigned']);
    }

    public function test_pairing_picks_the_never_assigned_buddy_over_one_assigned_before(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, 'public');

        $recentlyUsed = $this->user();
        $neverUsed = $this->user();
        $recentlyUsedMember = SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $recentlyUsed->id, 'status' => 'approved', 'is_buddy' => true, 'last_buddy_assigned_at' => now()->subDay()]);
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $neverUsed->id, 'status' => 'approved', 'is_buddy' => true]);

        $newcomer = $this->user();
        BuddyPairing::assign($samaj, $newcomer);

        $this->assertDatabaseHas('notifications', ['user_id' => $neverUsed->id, 'type' => 'samaj_buddy_assigned']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $recentlyUsed->id, 'type' => 'samaj_buddy_assigned']);
        $this->assertNotNull($recentlyUsedMember->refresh()->last_buddy_assigned_at);
    }

    public function test_pairing_rotates_between_two_opted_in_buddies_across_assignments(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, 'public');

        $buddyA = $this->user();
        $buddyB = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $buddyA->id, 'status' => 'approved', 'is_buddy' => true]);
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $buddyB->id, 'status' => 'approved', 'is_buddy' => true]);

        BuddyPairing::assign($samaj, $this->user());
        $firstPickedId = SamajMember::where('samaj_id', $samaj->id)
            ->whereIn('user_id', [$buddyA->id, $buddyB->id])
            ->whereNotNull('last_buddy_assigned_at')
            ->value('user_id');
        $this->assertNotNull($firstPickedId);
        $otherBuddyId = $firstPickedId === $buddyA->id ? $buddyB->id : $buddyA->id;

        // Only one buddy still has a NULL last_buddy_assigned_at (the one not yet picked) —
        // the ordering (NULL first) guarantees the second assignment must go to them,
        // regardless of how close together the two calls' timestamps land.
        BuddyPairing::assign($samaj, $this->user());
        $this->assertNotNull(SamajMember::where('samaj_id', $samaj->id)->where('user_id', $otherBuddyId)->value('last_buddy_assigned_at'));
    }

    public function test_api_can_opt_in_as_a_buddy_and_join_triggers_pairing(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, 'public');

        Sanctum::actingAs($owner, ['read', 'write']);
        $this->postJson("/api/v1/samaj/{$samaj->slug}/buddy")->assertOk()->assertJsonFragment(['is_buddy' => true]);

        $newcomer = $this->user();
        Sanctum::actingAs($newcomer, ['read', 'write']);
        $this->postJson("/api/v1/samaj/{$samaj->slug}/join")->assertOk();

        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'samaj_buddy_assigned']);
        $this->assertDatabaseHas('notifications', ['user_id' => $newcomer->id, 'type' => 'samaj_buddy_assigned']);
    }
}
