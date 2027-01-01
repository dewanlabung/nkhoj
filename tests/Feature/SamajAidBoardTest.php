<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajAidPost;
use App\Domains\Samaj\Models\SamajMember;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The mutual-aid board: "I can help with X" / "I need help with Y", scoped to a Samaj. */
class SamajAidBoardTest extends TestCase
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
        $this->post('/samaj', ['name' => 'Aid Group ' . Str::random(4), 'privacy' => 'public', 'module_aid' => '1']);
        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    public function test_member_can_post_a_need_to_the_aid_board(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $this->post("/samaj/{$samaj->slug}/aid", [
            'type'  => 'need',
            'title' => 'Need help translating a lease',
            'body'  => 'Signing Monday, could use a hand.',
        ])->assertRedirect();

        $this->assertDatabaseHas('samaj_aid_posts', [
            'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'type' => 'need', 'status' => 'open',
        ]);

        $this->get("/samaj/{$samaj->slug}")->assertOk()->assertSee('Need help translating a lease');
    }

    public function test_aid_board_is_rejected_when_the_samaj_disabled_the_module(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['module_aid' => false]);

        $this->post("/samaj/{$samaj->slug}/aid", ['type' => 'offer', 'title' => 'Can help with rides'])
            ->assertStatus(404);
    }

    public function test_responding_notifies_the_poster_and_cannot_respond_to_own_post(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $helper = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $helper->id, 'status' => 'approved']);

        $post = SamajAidPost::create([
            'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'type' => 'need',
            'title' => 'Need a ride to Incheon airport', 'status' => 'open',
        ]);

        $this->actingAs($helper);
        $this->post("/samaj/{$samaj->slug}/aid/{$post->id}/respond", ['message' => 'I drive that route weekly'])
            ->assertRedirect();

        $this->assertDatabaseHas('samaj_aid_responses', [
            'aid_post_id' => $post->id, 'user_id' => $helper->id, 'message' => 'I drive that route weekly',
        ]);
        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'samaj_aid_response']);

        // The poster themselves cannot respond to their own post.
        $this->actingAs($owner);
        $this->post("/samaj/{$samaj->slug}/aid/{$post->id}/respond", ['message' => 'hi'])->assertStatus(403);
    }

    public function test_poster_can_resolve_their_post_and_it_drops_off_the_open_board(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $post = SamajAidPost::create([
            'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'type' => 'offer',
            'title' => 'Can help with job applications', 'status' => 'open',
        ]);

        $this->post("/samaj/{$samaj->slug}/aid/{$post->id}/resolve")->assertRedirect();

        $this->assertSame('resolved', $post->fresh()->status);
        $this->get("/samaj/{$samaj->slug}")->assertOk()->assertDontSee('Can help with job applications');
    }

    public function test_a_non_poster_non_admin_cannot_resolve_someone_elses_post(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $otherMember = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $otherMember->id, 'status' => 'approved']);

        $post = SamajAidPost::create([
            'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'type' => 'need',
            'title' => 'Need a translator', 'status' => 'open',
        ]);

        $this->actingAs($otherMember);
        $this->post("/samaj/{$samaj->slug}/aid/{$post->id}/resolve")->assertStatus(403);
    }

    // ── App API (Android/iOS) ─────────────────────────────────────

    public function test_api_lists_open_aid_posts_and_hides_the_module_when_off(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        SamajAidPost::create([
            'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'type' => 'need',
            'title' => 'Need help with visa paperwork', 'status' => 'open',
        ]);

        $this->getJson("/api/v1/samaj/{$samaj->slug}/aid")
            ->assertOk()
            ->assertJsonFragment(['title' => 'Need help with visa paperwork']);

        $samaj->update(['module_aid' => false]);
        $this->getJson("/api/v1/samaj/{$samaj->slug}/aid")->assertStatus(404);
    }

    public function test_api_can_post_respond_and_resolve_an_aid_post(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $helper = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $helper->id, 'status' => 'approved']);

        Sanctum::actingAs($owner, ['read', 'write']);
        $response = $this->postJson("/api/v1/samaj/{$samaj->slug}/aid", [
            'type' => 'need', 'title' => 'Need a plumber this weekend',
        ])->assertStatus(201);
        $postId = $response->json('data.id') ?? $response->json('id');

        $this->assertDatabaseHas('samaj_aid_posts', ['id' => $postId, 'samaj_id' => $samaj->id]);

        Sanctum::actingAs($helper, ['read', 'write']);
        $this->postJson("/api/v1/samaj/{$samaj->slug}/aid/{$postId}/respond", ['message' => 'I can do Saturday'])
            ->assertOk();
        $this->assertDatabaseHas('samaj_aid_responses', ['aid_post_id' => $postId, 'user_id' => $helper->id]);

        Sanctum::actingAs($owner, ['read', 'write']);
        $this->postJson("/api/v1/samaj/{$samaj->slug}/aid/{$postId}/resolve")->assertOk();
        $this->assertDatabaseHas('samaj_aid_posts', ['id' => $postId, 'status' => 'resolved']);
    }
}
