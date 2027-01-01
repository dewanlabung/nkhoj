<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Models\SamajResource;
use App\Domains\Samaj\Models\SamajResourceVouch;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The vouched local-resource directory: a Samaj-scoped, admin-moderated list of trusted
 * Nepali-speaking doctors/lawyers/mechanics etc., adapted from Nextdoor's Recommendations
 * with an explicit approval gate (see SamajResource's docblock).
 */
class SamajResourceDirectoryTest extends TestCase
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
        $this->post('/samaj', ['name' => 'Resource Group ' . Str::random(4), 'privacy' => 'public', 'module_resources' => '1']);
        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    public function test_member_submission_starts_pending_and_is_invisible_to_other_members_until_approved(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $submitter = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $submitter->id, 'status' => 'approved']);
        $otherMember = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $otherMember->id, 'status' => 'approved']);

        $this->actingAs($submitter);
        $this->post("/samaj/{$samaj->slug}/resources", [
            'category' => 'doctor', 'name' => 'Dr. Thapa Clinic', 'phone' => '010-1234-5678', 'languages' => 'Nepali, Korean',
        ])->assertRedirect();

        $this->assertDatabaseHas('samaj_resources', ['samaj_id' => $samaj->id, 'name' => 'Dr. Thapa Clinic', 'status' => 'pending']);

        // A non-admin, non-submitter member never sees an unapproved submission.
        $this->actingAs($otherMember);
        $this->get("/samaj/{$samaj->slug}")->assertOk()->assertDontSee('Dr. Thapa Clinic');
    }

    public function test_resources_module_disabled_rejects_submission(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['module_resources' => false]);

        $this->post("/samaj/{$samaj->slug}/resources", ['category' => 'lawyer', 'name' => 'Some Lawyer'])
            ->assertStatus(404);
    }

    public function test_admin_can_approve_a_resource_and_it_then_shows_and_notifies_submitter(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $submitter = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $submitter->id, 'status' => 'approved']);

        $this->actingAs($submitter);
        $this->post("/samaj/{$samaj->slug}/resources", ['category' => 'mechanic', 'name' => 'Ram Auto Repair'])
            ->assertRedirect();
        $resource = SamajResource::where('samaj_id', $samaj->id)->firstOrFail();

        $this->actingAs($owner);
        $this->post("/samaj/{$samaj->slug}/resources/{$resource->id}/approve")->assertRedirect();

        $this->assertSame('approved', $resource->fresh()->status);
        $this->assertDatabaseHas('notifications', ['user_id' => $submitter->id, 'type' => 'samaj_resource_approved']);
        $this->get("/samaj/{$samaj->slug}")->assertOk()->assertSee('Ram Auto Repair');
    }

    public function test_non_admin_cannot_approve_a_resource(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $member->id, 'status' => 'approved']);

        $resource = SamajResource::create([
            'samaj_id' => $samaj->id, 'submitted_by_id' => $owner->id, 'category' => 'other',
            'name' => 'Some Resource', 'status' => 'pending',
        ]);

        $this->actingAs($member);
        $this->post("/samaj/{$samaj->slug}/resources/{$resource->id}/approve")->assertStatus(403);
    }

    public function test_admin_can_reject_a_pending_resource(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $resource = SamajResource::create([
            'samaj_id' => $samaj->id, 'submitted_by_id' => $owner->id, 'category' => 'grocery',
            'name' => 'Himalayan Mart', 'status' => 'pending',
        ]);

        $this->post("/samaj/{$samaj->slug}/resources/{$resource->id}/reject")->assertRedirect();
        $this->assertDatabaseMissing('samaj_resources', ['id' => $resource->id]);
    }

    public function test_member_can_vouch_and_unvouch_an_approved_resource(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $voucher = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $voucher->id, 'status' => 'approved']);

        $resource = SamajResource::create([
            'samaj_id' => $samaj->id, 'submitted_by_id' => $owner->id, 'category' => 'restaurant',
            'name' => 'Momo House', 'status' => 'approved',
        ]);

        $this->actingAs($voucher);
        $this->post("/samaj/{$samaj->slug}/resources/{$resource->id}/vouch")->assertRedirect();
        $this->assertDatabaseHas('samaj_resource_vouches', ['resource_id' => $resource->id, 'user_id' => $voucher->id]);

        $this->post("/samaj/{$samaj->slug}/resources/{$resource->id}/vouch")->assertRedirect();
        $this->assertDatabaseMissing('samaj_resource_vouches', ['resource_id' => $resource->id, 'user_id' => $voucher->id]);
    }

    public function test_cannot_vouch_a_resource_still_pending_review(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $member->id, 'status' => 'approved']);

        $resource = SamajResource::create([
            'samaj_id' => $samaj->id, 'submitted_by_id' => $owner->id, 'category' => 'other',
            'name' => 'Unreviewed Place', 'status' => 'pending',
        ]);

        $this->actingAs($member);
        $this->post("/samaj/{$samaj->slug}/resources/{$resource->id}/vouch")->assertStatus(404);
    }

    // ── App API (Android/iOS) ─────────────────────────────────────

    public function test_api_lists_only_approved_resources_most_vouched_first(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $voucher = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $voucher->id, 'status' => 'approved']);

        $pending = SamajResource::create([
            'samaj_id' => $samaj->id, 'submitted_by_id' => $owner->id, 'category' => 'other',
            'name' => 'Still Pending', 'status' => 'pending',
        ]);
        $approved = SamajResource::create([
            'samaj_id' => $samaj->id, 'submitted_by_id' => $owner->id, 'category' => 'doctor',
            'name' => 'Approved Clinic', 'status' => 'approved',
        ]);
        SamajResourceVouch::create(['resource_id' => $approved->id, 'user_id' => $voucher->id]);

        $response = $this->getJson("/api/v1/samaj/{$samaj->slug}/resources")->assertOk();
        $response->assertJsonFragment(['name' => 'Approved Clinic']);
        $response->assertJsonMissing(['name' => 'Still Pending']);

        $samaj->update(['module_resources' => false]);
        $this->getJson("/api/v1/samaj/{$samaj->slug}/resources")->assertStatus(404);
    }

    public function test_resource_ranking_decays_so_an_old_heavily_vouched_entry_does_not_rank_forever(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['module_resources' => true]);
        $vouchers = [$this->user(), $this->user(), $this->user(), $this->user()];
        foreach ($vouchers as $v) {
            SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $v->id, 'status' => 'approved']);
        }

        $old = SamajResource::create([
            'samaj_id' => $samaj->id, 'submitted_by_id' => $owner->id, 'category' => 'doctor',
            'name' => 'Old Popular Clinic', 'status' => 'approved',
        ]);
        $old->forceFill(['created_at' => now()->subDays(60)])->save();
        foreach ($vouchers as $v) {
            SamajResourceVouch::create(['resource_id' => $old->id, 'user_id' => $v->id]);
        }

        $new = SamajResource::create([
            'samaj_id' => $samaj->id, 'submitted_by_id' => $owner->id, 'category' => 'doctor',
            'name' => 'New Clinic', 'status' => 'approved',
        ]);
        $new->forceFill(['created_at' => now()->subHours(3)])->save();
        SamajResourceVouch::create(['resource_id' => $new->id, 'user_id' => $vouchers[0]->id]);

        $response = $this->getJson("/api/v1/samaj/{$samaj->slug}/resources")->assertOk();
        $names = collect($response->json('data') ?? $response->json())->pluck('name')->all();
        $this->assertSame('New Clinic', $names[0]);
    }

    public function test_api_can_submit_and_vouch_a_resource(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $voucher = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $voucher->id, 'status' => 'approved']);

        Sanctum::actingAs($owner, ['read', 'write']);
        $response = $this->postJson("/api/v1/samaj/{$samaj->slug}/resources", [
            'category' => 'lawyer', 'name' => 'Kumar Law Office',
        ])->assertStatus(201);
        $resourceId = $response->json('data.id') ?? $response->json('id');

        $resource = SamajResource::findOrFail($resourceId);
        $resource->update(['status' => 'approved']);

        Sanctum::actingAs($voucher, ['read', 'write']);
        $this->postJson("/api/v1/samaj/{$samaj->slug}/resources/{$resourceId}/vouch")
            ->assertOk()->assertJsonFragment(['vouched' => true]);
        $this->assertDatabaseHas('samaj_resource_vouches', ['resource_id' => $resourceId, 'user_id' => $voucher->id]);
    }
}
