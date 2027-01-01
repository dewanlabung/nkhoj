<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\Category;
use App\Domains\Blog\Models\Post;
use App\Domains\QnA\Models\Question;
use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Models\SamajProposal;
use App\Domains\Samaj\Models\SamajTimelineEntry;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SamajFlowTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'author',
        ]);
    }

    public function test_create_samaj_redirects_to_its_show_page_and_makes_creator_owner_admin(): void
    {
        $user = $this->member();
        $this->actingAs($user);

        $this->post('/samaj', [
            'name'    => 'Kathmandu Trail Runners',
            'privacy' => 'public',
        ])->assertRedirect('/samaj/kathmandu-trail-runners');

        $samaj = Samaj::where('name', 'Kathmandu Trail Runners')->firstOrFail();
        $this->assertSame($user->id, $samaj->created_by_id);
        $this->assertTrue($samaj->isAdminOrMod($user));
        $this->assertTrue($samaj->isOwner($user));
        $this->assertSame('approved', $samaj->membershipStatusFor($user));

        $this->get('/samaj/kathmandu-trail-runners')->assertOk();
    }

    public function test_create_samaj_with_post_approval_required_persists_the_flag(): void
    {
        $this->actingAs($this->member());

        $this->post('/samaj', [
            'name'                  => 'Approval Needed Group',
            'privacy'               => 'closed',
            'require_post_approval' => '1',
        ])->assertRedirect('/samaj/approval-needed-group');

        $samaj = Samaj::where('name', 'Approval Needed Group')->firstOrFail();
        $this->assertTrue($samaj->require_post_approval);
    }

    public function test_owner_cannot_leave_their_own_samaj(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Owner Stuck Group', 'privacy' => 'public']);
        $samaj = Samaj::where('name', 'Owner Stuck Group')->firstOrFail();

        $this->post("/samaj/{$samaj->slug}/leave")->assertStatus(422);
        $this->assertSame('approved', $samaj->membershipStatusFor($owner));
    }

    public function test_owner_cannot_be_removed_as_admin(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Owner Admin Group', 'privacy' => 'public']);
        $samaj = Samaj::where('name', 'Owner Admin Group')->firstOrFail();

        $this->delete("/samaj/{$samaj->slug}/admins/{$owner->id}")->assertStatus(422);
        $this->assertTrue($samaj->isAdminOrMod($owner));
    }

    public function test_asking_a_question_inside_a_samaj_scopes_it_by_samaj_id(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'QnA Samaj', 'privacy' => 'public']);
        $samaj = Samaj::where('name', 'QnA Samaj')->firstOrFail();

        $this->get("/ask-question?samaj={$samaj->slug}")->assertOk();

        $this->post('/ask-question', [
            'title'     => 'How do I renew my ARC here in this Samaj?',
            'content'   => 'Asking within the group.',
            'samaj_id'  => $samaj->id,
            'agree'     => '1',
        ])->assertRedirect();

        $question = Question::where('title', 'How do I renew my ARC here in this Samaj?')->firstOrFail();
        $this->assertSame($samaj->id, $question->samaj_id);

        $this->get("/samaj/{$samaj->slug}")->assertOk()->assertSee('How do I renew my ARC here in this Samaj?');
    }

    public function test_non_member_cannot_ask_a_question_scoped_to_a_closed_samaj(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Closed QnA Samaj', 'privacy' => 'closed']);
        $samaj = Samaj::where('name', 'Closed QnA Samaj')->firstOrFail();

        $outsider = $this->member();
        $this->actingAs($outsider);

        $this->post('/ask-question', [
            'title'    => 'Can an outsider sneak a question into this group?',
            'samaj_id' => $samaj->id,
            'agree'    => '1',
        ])->assertStatus(403);

        $this->assertDatabaseMissing('questions', ['title' => 'Can an outsider sneak a question into this group?']);
    }

    public function test_writing_an_article_inside_a_samaj_scopes_it_by_samaj_id(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Article Samaj', 'privacy' => 'public']);
        $samaj = Samaj::where('name', 'Article Samaj')->firstOrFail();

        $topic = Category::create(['slug' => 'general-' . Str::random(6), 'name_en' => 'General', 'is_active' => true]);

        $this->get("/posts/create?samaj={$samaj->slug}")->assertOk();

        $this->post('/posts', [
            'title'       => 'Our Samaj First Newsletter',
            'body'        => 'Body of the article.',
            'status'      => 'published',
            'post_format' => 'article',
            'category_id' => $topic->id,
            'samaj_id'    => $samaj->id,
        ])->assertRedirect("/samaj/{$samaj->slug}");

        $post = Post::where('title', 'Our Samaj First Newsletter')->firstOrFail();
        $this->assertSame($samaj->id, $post->samaj_id);

        $this->get("/samaj/{$samaj->slug}")->assertOk()->assertSee('Our Samaj First Newsletter');
    }

    public function test_writing_an_article_is_rejected_when_the_samaj_disabled_the_articles_module(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'No Articles Samaj', 'privacy' => 'public']);
        $samaj = Samaj::where('name', 'No Articles Samaj')->firstOrFail();
        $samaj->update(['module_articles' => false]);
        $topic = Category::create(['slug' => 'general-' . Str::random(6), 'name_en' => 'General', 'is_active' => true]);

        $this->post('/posts', [
            'title'       => 'Should Never Be Saved',
            'body'        => 'Body.',
            'status'      => 'published',
            'post_format' => 'article',
            'category_id' => $topic->id,
            'samaj_id'    => $samaj->id,
        ])->assertStatus(403);

        $this->assertDatabaseMissing('posts', ['title' => 'Should Never Be Saved']);
    }

    // ── Invites ──────────────────────────────────────────────────────────────

    public function test_admin_can_invite_and_invitee_can_accept(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Invite Samaj', 'privacy' => 'closed']);
        $samaj = Samaj::where('name', 'Invite Samaj')->firstOrFail();

        $invitee = $this->member();
        $this->post("/samaj/{$samaj->slug}/invite", ['username' => $invitee->username])->assertRedirect();
        $this->assertSame('invited', $samaj->membershipStatusFor($invitee));

        $this->actingAs($invitee);
        $this->post("/samaj/{$samaj->slug}/invite/accept")->assertRedirect();
        $this->assertSame('approved', $samaj->fresh()->membershipStatusFor($invitee));
    }

    public function test_invitee_can_decline_an_invite(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Decline Samaj', 'privacy' => 'closed']);
        $samaj = Samaj::where('name', 'Decline Samaj')->firstOrFail();

        $invitee = $this->member();
        $this->post("/samaj/{$samaj->slug}/invite", ['username' => $invitee->username]);

        $this->actingAs($invitee);
        $this->post("/samaj/{$samaj->slug}/invite/decline")->assertRedirect();
        $this->assertNull($samaj->fresh()->membershipStatusFor($invitee));
    }

    public function test_non_admin_cannot_invite(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'No Invite Samaj', 'privacy' => 'public']);
        $samaj = Samaj::where('name', 'No Invite Samaj')->firstOrFail();

        $member = $this->member();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $member->id, 'status' => 'approved']);
        $this->actingAs($member);

        $target = $this->member();
        $this->post("/samaj/{$samaj->slug}/invite", ['username' => $target->username])->assertStatus(403);
    }

    // ── Timeline governance ─────────────────────────────────────────────────

    public function test_sole_admin_timeline_entry_auto_approves(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Solo Timeline Samaj', 'privacy' => 'public']);
        $samaj = Samaj::where('name', 'Solo Timeline Samaj')->firstOrFail();

        $this->post("/samaj/{$samaj->slug}/timeline", [
            'type'        => 'milestone',
            'title'       => 'Founded the Samaj',
            'occurred_on' => now()->subDay()->toDateString(),
        ])->assertRedirect();

        $entry = SamajTimelineEntry::where('title', 'Founded the Samaj')->firstOrFail();
        $this->assertSame('approved', $entry->status);
    }

    public function test_second_admin_must_approve_timeline_entry_and_author_cannot_self_approve(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Two Admin Timeline Samaj', 'privacy' => 'public']);
        $samaj = Samaj::where('name', 'Two Admin Timeline Samaj')->firstOrFail();

        $coAdmin = $this->member();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $coAdmin->id, 'status' => 'approved']);
        \App\Domains\Samaj\Models\SamajAdmin::create(['samaj_id' => $samaj->id, 'user_id' => $coAdmin->id, 'role' => 'moderator']);

        $this->post("/samaj/{$samaj->slug}/timeline", [
            'type'        => 'meeting',
            'title'       => 'First committee meeting',
            'occurred_on' => now()->subDay()->toDateString(),
        ])->assertRedirect();

        $entry = SamajTimelineEntry::where('title', 'First committee meeting')->firstOrFail();
        $this->assertSame('pending', $entry->status);

        // The author (owner) cannot approve their own entry.
        $this->post("/samaj/{$samaj->slug}/timeline/{$entry->id}/approve")->assertStatus(422);
        $this->assertSame('pending', $entry->fresh()->status);

        // A different admin can.
        $this->actingAs($coAdmin);
        $this->post("/samaj/{$samaj->slug}/timeline/{$entry->id}/approve")->assertRedirect();
        $this->assertSame('approved', $entry->fresh()->status);
    }

    // ── Proposals and voting ────────────────────────────────────────────────

    public function test_members_can_vote_and_tally_updates_live(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Proposal Samaj', 'privacy' => 'public']);
        $samaj = Samaj::where('name', 'Proposal Samaj')->firstOrFail();

        $this->post("/samaj/{$samaj->slug}/proposals", [
            'title'           => 'Rent a bigger hall',
            'body'            => 'We have outgrown the current venue.',
            'voting_deadline' => now()->addDay()->toDateTimeString(),
        ])->assertRedirect();
        $proposal = SamajProposal::where('title', 'Rent a bigger hall')->firstOrFail();

        $voterYes = $this->member();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $voterYes->id, 'status' => 'approved']);
        $voterNo = $this->member();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $voterNo->id, 'status' => 'approved']);

        $this->actingAs($voterYes);
        $this->post("/samaj/{$samaj->slug}/proposals/{$proposal->id}/vote", ['choice' => 'yes'])->assertRedirect();

        $this->actingAs($voterNo);
        $this->post("/samaj/{$samaj->slug}/proposals/{$proposal->id}/vote", ['choice' => 'no'])->assertRedirect();

        $proposal->refresh();
        $this->assertSame(1, $proposal->yes_count);
        $this->assertSame(1, $proposal->no_count);
    }

    public function test_admin_can_close_a_proposal_and_it_decides_pass_or_fail(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Close Proposal Samaj', 'privacy' => 'public']);
        $samaj = Samaj::where('name', 'Close Proposal Samaj')->firstOrFail();

        $this->post("/samaj/{$samaj->slug}/proposals", [
            'title'           => 'Adopt a new logo',
            'body'            => 'Modernize our branding.',
            'voting_deadline' => now()->addDay()->toDateTimeString(),
        ]);
        $proposal = SamajProposal::where('title', 'Adopt a new logo')->firstOrFail();

        $this->post("/samaj/{$samaj->slug}/proposals/{$proposal->id}/vote", ['choice' => 'yes']);

        $this->post("/samaj/{$samaj->slug}/proposals/{$proposal->id}/close")->assertRedirect();

        $this->assertSame('passed', $proposal->fresh()->status);
    }

    public function test_non_member_cannot_vote_on_a_proposal(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Outsider Vote Samaj', 'privacy' => 'closed']);
        $samaj = Samaj::where('name', 'Outsider Vote Samaj')->firstOrFail();

        $this->post("/samaj/{$samaj->slug}/proposals", [
            'title'           => 'Members only vote',
            'body'            => 'Body.',
            'voting_deadline' => now()->addDay()->toDateTimeString(),
        ]);
        $proposal = SamajProposal::where('title', 'Members only vote')->firstOrFail();

        $outsider = $this->member();
        $this->actingAs($outsider);
        $this->post("/samaj/{$samaj->slug}/proposals/{$proposal->id}/vote", ['choice' => 'yes'])->assertStatus(403);
    }
}
