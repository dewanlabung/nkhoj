<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajChapter;
use App\Domains\Samaj\Models\SamajChapterMember;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Models\SamajPost;
use App\Domains\Samaj\Services\BuddyPairing;
use App\Domains\Samaj\Services\SamajOnboardingChecklist;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Activity stats strip, nudge-style empty states, and the new-member welcome checklist. */
class SamajDesignTest extends TestCase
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

    private function makeSamaj(User $owner, array $attrs = []): Samaj
    {
        $this->actingAs($owner);
        $this->post('/samaj', array_merge(['name' => 'Design Group ' . Str::random(6), 'privacy' => 'public'], $attrs));
        $samaj = Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
        if ($attrs) {
            $samaj->update($attrs);
        }

        return $samaj;
    }

    public function test_stats_strip_shows_member_and_post_counts(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $this->actingAs($owner)->get("/samaj/{$samaj->slug}")
            ->assertOk()
            ->assertSee('members')
            ->assertSee('posts');
    }

    public function test_aid_empty_state_nudges_members_to_post(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, ['module_aid' => true]);

        $this->actingAs($owner)->get("/samaj/{$samaj->slug}")
            ->assertOk()
            ->assertSee('Need a hand with paperwork');
    }

    public function test_resource_empty_state_nudges_members_to_add_the_first_one(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, ['module_resources' => true]);

        $this->actingAs($owner)->get("/samaj/{$samaj->slug}")
            ->assertOk()
            ->assertSee('Add the first recommendation');
    }

    public function test_checklist_marks_introduced_once_member_has_posted(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = SamajMember::where('samaj_id', $samaj->id)->where('user_id', $owner->id)->first();

        $steps = SamajOnboardingChecklist::forMember($samaj, $owner, $member);
        $this->assertFalse(collect($steps)->firstWhere('key', 'introduced')['done']);

        SamajPost::create(['uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'body' => 'Hello everyone', 'status' => 'published']);

        $steps = SamajOnboardingChecklist::forMember($samaj, $owner->fresh(), $member->fresh());
        $this->assertTrue(collect($steps)->firstWhere('key', 'introduced')['done']);
    }

    public function test_checklist_marks_chapter_step_once_member_joins_one(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner, ['module_chapters' => true]);
        $member = SamajMember::where('samaj_id', $samaj->id)->where('user_id', $owner->id)->first();

        $steps = SamajOnboardingChecklist::forMember($samaj, $owner, $member);
        $this->assertFalse(collect($steps)->firstWhere('key', 'chapter')['done']);

        $chapter = SamajChapter::create(['samaj_id' => $samaj->id, 'created_by_id' => $owner->id, 'name' => 'Ansan']);
        SamajChapterMember::create(['chapter_id' => $chapter->id, 'user_id' => $owner->id]);

        $steps = SamajOnboardingChecklist::forMember($samaj, $owner, $member->fresh());
        $this->assertTrue(collect($steps)->firstWhere('key', 'chapter')['done']);
    }

    public function test_checklist_has_no_chapter_step_when_the_module_is_off(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner); // chapters module off by default
        $member = SamajMember::where('samaj_id', $samaj->id)->where('user_id', $owner->id)->first();

        $steps = SamajOnboardingChecklist::forMember($samaj, $owner, $member);

        $this->assertNull(collect($steps)->firstWhere('key', 'chapter'));
    }

    public function test_checklist_marks_buddy_step_once_a_buddy_is_assigned(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $buddyUser = $this->user();
        $buddy = SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $buddyUser->id, 'status' => 'approved', 'is_buddy' => true]);

        $newcomer = $this->user();
        $newcomerMember = SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $newcomer->id, 'status' => 'approved']);

        $steps = SamajOnboardingChecklist::forMember($samaj, $newcomer, $newcomerMember);
        $this->assertFalse(collect($steps)->firstWhere('key', 'buddy')['done']);

        BuddyPairing::assign($samaj, $newcomer);

        $steps = SamajOnboardingChecklist::forMember($samaj, $newcomer, $newcomerMember->fresh());
        $this->assertTrue(collect($steps)->firstWhere('key', 'buddy')['done']);
    }

    public function test_checklist_disappears_from_the_page_once_every_step_is_done(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $this->actingAs($owner)->get("/samaj/{$samaj->slug}")->assertOk()->assertSee('Getting started');

        SamajPost::create(['uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'body' => 'Hello everyone', 'status' => 'published']);
        $member = SamajMember::where('samaj_id', $samaj->id)->where('user_id', $owner->id)->first();
        $member->update(['buddy_met_at' => now()]); // no other opted-in buddy exists to pair with in this test

        $this->actingAs($owner)->get("/samaj/{$samaj->slug}")->assertOk()->assertDontSee('Getting started');
    }

    public function test_a_non_member_never_sees_the_welcome_checklist(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $outsider = $this->user();

        $this->actingAs($outsider)->get("/samaj/{$samaj->slug}")->assertOk()->assertDontSee('Getting started');
    }
}
