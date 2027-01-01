<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajChapter;
use App\Domains\Samaj\Models\SamajChapterMember;
use App\Domains\Samaj\Models\SamajMember;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Regional sub-chapters within a Samaj — e.g. Jhapali Samaj → Ansan chapter, Incheon chapter. */
class SamajChapterTest extends TestCase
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
        $this->post('/samaj', ['name' => 'Chapter Group ' . Str::random(4), 'privacy' => 'public', 'module_chapters' => '1']);
        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    public function test_member_can_start_a_chapter_and_is_auto_joined(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $this->post("/samaj/{$samaj->slug}/chapters", ['name' => 'Ansan'])->assertRedirect();

        $chapter = SamajChapter::where('samaj_id', $samaj->id)->where('name', 'Ansan')->firstOrFail();
        $this->assertSame(1, $chapter->members_count);
        $this->assertDatabaseHas('samaj_chapter_members', ['chapter_id' => $chapter->id, 'user_id' => $owner->id]);

        $this->get("/samaj/{$samaj->slug}")->assertOk()->assertSee('Ansan');
    }

    public function test_chapters_module_disabled_rejects_creation(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['module_chapters' => false]);

        $this->post("/samaj/{$samaj->slug}/chapters", ['name' => 'Incheon'])->assertStatus(404);
    }

    public function test_duplicate_chapter_name_is_rejected(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $this->post("/samaj/{$samaj->slug}/chapters", ['name' => 'Incheon']);

        $this->post("/samaj/{$samaj->slug}/chapters", ['name' => 'Incheon'])->assertStatus(422);
    }

    public function test_non_admin_member_is_rate_limited_to_one_new_chapter_a_week(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $member->id, 'status' => 'approved']);

        $this->actingAs($member);
        $this->post("/samaj/{$samaj->slug}/chapters", ['name' => 'Ansan'])->assertRedirect();
        $this->post("/samaj/{$samaj->slug}/chapters", ['name' => 'Incheon'])->assertStatus(429);

        $this->assertDatabaseMissing('samaj_chapters', ['samaj_id' => $samaj->id, 'name' => 'Incheon']);
    }

    public function test_admin_is_exempt_from_the_weekly_chapter_limit(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $this->post("/samaj/{$samaj->slug}/chapters", ['name' => 'Ansan'])->assertRedirect();
        $this->post("/samaj/{$samaj->slug}/chapters", ['name' => 'Incheon'])->assertRedirect();

        $this->assertDatabaseHas('samaj_chapters', ['samaj_id' => $samaj->id, 'name' => 'Incheon']);
    }

    public function test_an_older_chapter_no_longer_counts_against_the_weekly_limit(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $member->id, 'status' => 'approved']);

        $old = SamajChapter::create(['samaj_id' => $samaj->id, 'created_by_id' => $member->id, 'name' => 'Old One']);
        $old->forceFill(['created_at' => now()->subDays(8)])->save();

        $this->actingAs($member);
        $this->post("/samaj/{$samaj->slug}/chapters", ['name' => 'Ansan'])->assertRedirect();

        $this->assertDatabaseHas('samaj_chapters', ['samaj_id' => $samaj->id, 'name' => 'Ansan']);
    }

    public function test_similar_chapter_name_is_flagged_and_can_be_created_anyway(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $this->post("/samaj/{$samaj->slug}/chapters", ['name' => 'Ansan']);

        // Close variant (Korean "-si" suffix) of an existing chapter — not an exact
        // duplicate, so it should warn rather than hard-reject.
        $this->post("/samaj/{$samaj->slug}/chapters", ['name' => 'Ansan-si'])
            ->assertRedirect("/samaj/{$samaj->slug}?tab=chapters");
        $this->assertDatabaseMissing('samaj_chapters', ['samaj_id' => $samaj->id, 'name' => 'Ansan-si']);

        $this->post("/samaj/{$samaj->slug}/chapters", ['name' => 'Ansan-si', 'confirm' => '1'])->assertRedirect();
        $this->assertDatabaseHas('samaj_chapters', ['samaj_id' => $samaj->id, 'name' => 'Ansan-si']);
    }

    public function test_api_flags_a_similar_chapter_name_with_409(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        Sanctum::actingAs($owner, ['read', 'write']);
        $this->postJson("/api/v1/samaj/{$samaj->slug}/chapters", ['name' => 'Ansan'])->assertStatus(201);
        $this->postJson("/api/v1/samaj/{$samaj->slug}/chapters", ['name' => 'Ansan-si'])
            ->assertStatus(409)
            ->assertJsonFragment(['needs_confirmation' => true]);

        $this->postJson("/api/v1/samaj/{$samaj->slug}/chapters", ['name' => 'Ansan-si', 'confirm' => true])->assertStatus(201);
    }

    public function test_joining_a_new_chapter_leaves_the_old_one(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $member->id, 'status' => 'approved']);

        $ansan = SamajChapter::create(['samaj_id' => $samaj->id, 'created_by_id' => $owner->id, 'name' => 'Ansan']);
        $incheon = SamajChapter::create(['samaj_id' => $samaj->id, 'created_by_id' => $owner->id, 'name' => 'Incheon']);

        $this->actingAs($member);
        $this->post("/samaj/{$samaj->slug}/chapters/{$ansan->id}/join")->assertRedirect();
        $this->assertDatabaseHas('samaj_chapter_members', ['chapter_id' => $ansan->id, 'user_id' => $member->id]);

        $this->post("/samaj/{$samaj->slug}/chapters/{$incheon->id}/join")->assertRedirect();
        $this->assertDatabaseMissing('samaj_chapter_members', ['chapter_id' => $ansan->id, 'user_id' => $member->id]);
        $this->assertDatabaseHas('samaj_chapter_members', ['chapter_id' => $incheon->id, 'user_id' => $member->id]);
        $this->assertSame(0, $ansan->fresh()->members_count);
        $this->assertSame(1, $incheon->fresh()->members_count);
    }

    public function test_member_can_leave_a_chapter(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $chapter = SamajChapter::create(['samaj_id' => $samaj->id, 'created_by_id' => $owner->id, 'name' => 'Ansan']);
        SamajChapterMember::create(['chapter_id' => $chapter->id, 'user_id' => $owner->id]);
        $chapter->update(['members_count' => 1]);

        $this->post("/samaj/{$samaj->slug}/chapters/{$chapter->id}/leave")->assertRedirect();

        $this->assertDatabaseMissing('samaj_chapter_members', ['chapter_id' => $chapter->id, 'user_id' => $owner->id]);
        $this->assertSame(0, $chapter->fresh()->members_count);
    }

    public function test_admin_can_delete_a_chapter_but_a_plain_member_cannot(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $member->id, 'status' => 'approved']);
        $chapter = SamajChapter::create(['samaj_id' => $samaj->id, 'created_by_id' => $owner->id, 'name' => 'Ansan']);

        $this->actingAs($member);
        $this->post("/samaj/{$samaj->slug}/chapters/{$chapter->id}/delete")->assertStatus(403);

        $this->actingAs($owner);
        $this->post("/samaj/{$samaj->slug}/chapters/{$chapter->id}/delete")->assertRedirect();
        $this->assertDatabaseMissing('samaj_chapters', ['id' => $chapter->id]);
    }

    // ── App API (Android/iOS) ─────────────────────────────────────

    public function test_api_can_list_start_and_join_chapters(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $member->id, 'status' => 'approved']);

        Sanctum::actingAs($owner, ['read', 'write']);
        $response = $this->postJson("/api/v1/samaj/{$samaj->slug}/chapters", ['name' => 'Ansan'])->assertStatus(201);
        $chapterId = $response->json('data.id') ?? $response->json('id');

        $this->getJson("/api/v1/samaj/{$samaj->slug}/chapters")->assertOk()->assertJsonFragment(['name' => 'Ansan']);

        Sanctum::actingAs($member, ['read', 'write']);
        $this->postJson("/api/v1/samaj/{$samaj->slug}/chapters/{$chapterId}/join")->assertOk();
        $this->assertDatabaseHas('samaj_chapter_members', ['chapter_id' => $chapterId, 'user_id' => $member->id]);

        $this->postJson("/api/v1/samaj/{$samaj->slug}/chapters/{$chapterId}/leave")->assertOk();
        $this->assertDatabaseMissing('samaj_chapter_members', ['chapter_id' => $chapterId, 'user_id' => $member->id]);
    }
}
