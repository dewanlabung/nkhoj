<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Models\SamajProposal;
use App\Domains\Samaj\Services\ProposalVoting;
use App\Domains\Samaj\Services\SamajDigest;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Proposals can be flagged "recurs weekly/monthly" by an admin. There's no auto-clone
 * (a cloned "approve next month's meeting date" would carry a stale date) — instead, once
 * such a proposal closes, its admins get a one-time reminder to duplicate it. See
 * SamajDigest::sendRecurrenceReminders().
 */
class SamajRecurringProposalTest extends TestCase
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
        $this->post('/samaj', ['name' => 'Governance Group ' . Str::random(4), 'privacy' => 'public']);
        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    public function test_admin_can_mark_a_proposal_as_recurring(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $this->actingAs($owner);
        $this->post("/samaj/{$samaj->slug}/proposals", [
            'title'           => 'Approve next month\'s meeting date',
            'body'            => 'Pick a Saturday.',
            'voting_deadline' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'recurs'          => 'monthly',
        ])->assertRedirect();

        $proposal = SamajProposal::where('samaj_id', $samaj->id)->firstOrFail();
        $this->assertSame('monthly', $proposal->recurs);
    }

    public function test_a_plain_members_recurs_field_is_ignored(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $member->id, 'status' => 'approved']);

        $this->actingAs($member);
        $this->post("/samaj/{$samaj->slug}/proposals", [
            'title'           => 'A members proposal',
            'body'            => 'Something to decide.',
            'voting_deadline' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'recurs'          => 'weekly',
        ])->assertRedirect();

        $proposal = SamajProposal::where('samaj_id', $samaj->id)->firstOrFail();
        $this->assertNull($proposal->recurs);
    }

    public function test_admin_gets_reminded_once_a_recurring_proposal_closes(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $proposal = $samaj->proposals()->create([
            'created_by_id'   => $owner->id,
            'title'           => "Approve next month's meeting date",
            'body'            => 'Pick a Saturday.',
            'voting_deadline' => now()->subMinute(),
            'status'          => 'open',
            'recurs'          => 'monthly',
        ]);
        ProposalVoting::decide($proposal);

        $sent = app(SamajDigest::class)->send();

        $this->assertGreaterThanOrEqual(1, $sent);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $owner->id,
            'type'    => 'samaj_digest',
        ]);
        $this->assertNotNull($proposal->fresh()->recurrence_reminded_at);
    }

    public function test_recurring_reminder_does_not_fire_twice(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $proposal = $samaj->proposals()->create([
            'created_by_id'   => $owner->id,
            'title'           => 'Approve the budget',
            'body'            => 'Monthly budget check.',
            'voting_deadline' => now()->subMinute(),
            'status'          => 'open',
            'recurs'          => 'monthly',
        ]);
        ProposalVoting::decide($proposal);

        app(SamajDigest::class)->send();
        $firstReminderCount = \App\Domains\Notification\Models\Notification::where('type', 'samaj_digest')->count();

        app(SamajDigest::class)->send();
        $secondReminderCount = \App\Domains\Notification\Models\Notification::where('type', 'samaj_digest')->count();

        $this->assertSame($firstReminderCount, $secondReminderCount);
    }

    public function test_a_non_recurring_proposal_never_triggers_a_reminder(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $proposal = $samaj->proposals()->create([
            'created_by_id'   => $owner->id,
            'title'           => 'One-off decision',
            'body'            => 'Just this once.',
            'voting_deadline' => now()->subMinute(),
            'status'          => 'open',
        ]);
        ProposalVoting::decide($proposal);

        app(SamajDigest::class)->send();

        $this->assertNull($proposal->fresh()->recurrence_reminded_at);
    }
}
