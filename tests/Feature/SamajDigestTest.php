<?php

namespace Tests\Feature;

use App\Domains\Events\Models\Event;
use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajAidPost;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Models\SamajPost;
use App\Domains\Samaj\Models\SamajProposal;
use App\Domains\Samaj\Models\SamajResource;
use App\Domains\Samaj\Models\SamajTimelineEntry;
use App\Domains\Samaj\Services\SamajDigest;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The weekly "what happened in your Samaj" digest — see SamajDigest. */
class SamajDigestTest extends TestCase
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
        $this->post('/samaj', ['name' => 'Digest Group ' . Str::random(4), 'privacy' => 'public']);
        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    private function approveMember(Samaj $samaj, User $user, string $level = 'all'): SamajMember
    {
        return SamajMember::updateOrCreate(
            ['samaj_id' => $samaj->id, 'user_id' => $user->id],
            ['status' => 'approved', 'notification_level' => $level]
        );
    }

    public function test_member_with_all_gets_digest_for_a_routine_new_post(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        $this->approveMember($samaj, $member, 'all');

        SamajPost::create(['uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'body' => 'Hello', 'status' => 'published']);

        app(SamajDigest::class)->send();

        $this->assertDatabaseHas('notifications', ['user_id' => $member->id, 'type' => 'samaj_digest']);
    }

    public function test_member_with_highlights_skips_routine_posts_but_gets_open_proposals(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        $this->approveMember($samaj, $member, 'highlights');

        SamajPost::create(['uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'body' => 'Hello', 'status' => 'published']);

        app(SamajDigest::class)->send();
        $this->assertDatabaseMissing('notifications', ['user_id' => $member->id, 'type' => 'samaj_digest']);

        SamajProposal::create([
            'samaj_id' => $samaj->id, 'created_by_id' => $owner->id, 'title' => 'Meeting date',
            'body' => 'Vote', 'voting_deadline' => now()->addDays(3), 'status' => 'open',
        ]);

        app(SamajDigest::class)->send();
        $this->assertDatabaseHas('notifications', ['user_id' => $member->id, 'type' => 'samaj_digest']);
    }

    public function test_member_with_off_gets_nothing(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        $this->approveMember($samaj, $member, 'off');

        SamajProposal::create([
            'samaj_id' => $samaj->id, 'created_by_id' => $owner->id, 'title' => 'Meeting date',
            'body' => 'Vote', 'voting_deadline' => now()->addDays(3), 'status' => 'open',
        ]);

        app(SamajDigest::class)->send();

        $this->assertDatabaseMissing('notifications', ['user_id' => $member->id, 'type' => 'samaj_digest']);
    }

    public function test_upcoming_approved_timeline_entry_counts_as_a_highlight(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        $this->approveMember($samaj, $member, 'highlights');

        SamajTimelineEntry::create([
            'samaj_id' => $samaj->id, 'created_by_id' => $owner->id, 'type' => 'meeting',
            'title' => 'Monthly meeting', 'occurred_on' => now()->addDays(5), 'status' => 'approved',
        ]);

        app(SamajDigest::class)->send();

        $this->assertDatabaseHas('notifications', ['user_id' => $member->id, 'type' => 'samaj_digest']);
    }

    public function test_samaj_with_nothing_new_sends_no_digest(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        $this->approveMember($samaj, $member, 'all');

        $sent = app(SamajDigest::class)->send();

        $this->assertSame(0, $sent);
        $this->assertDatabaseMissing('notifications', ['user_id' => $member->id, 'type' => 'samaj_digest']);
    }

    public function test_upcoming_published_event_counts_as_a_highlight(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['module_events' => true]);
        $member = $this->user();
        $this->approveMember($samaj, $member, 'highlights');

        Event::create([
            'uuid' => Str::uuid(), 'user_id' => $owner->id, 'samaj_id' => $samaj->id,
            'title' => 'Picnic', 'slug' => 'picnic-' . Str::random(6),
            'starts_at' => now()->addDays(5), 'is_published' => true,
        ]);

        app(SamajDigest::class)->send();

        $this->assertDatabaseHas('notifications', ['user_id' => $member->id, 'type' => 'samaj_digest']);
    }

    public function test_event_from_a_samaj_with_events_module_off_is_not_mentioned(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        $this->approveMember($samaj, $member, 'highlights');

        // module_events defaults to false — the samaj_id column still exists, but a
        // Samaj that never turned the module on shouldn't surface it via the digest either.
        Event::create([
            'uuid' => Str::uuid(), 'user_id' => $owner->id, 'samaj_id' => $samaj->id,
            'title' => 'Picnic', 'slug' => 'picnic-' . Str::random(6),
            'starts_at' => now()->addDays(5), 'is_published' => true,
        ]);

        app(SamajDigest::class)->send();

        $this->assertDatabaseMissing('notifications', ['user_id' => $member->id, 'type' => 'samaj_digest']);
    }

    public function test_open_aid_need_counts_as_a_highlight(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['module_aid' => true]);
        $member = $this->user();
        $this->approveMember($samaj, $member, 'highlights');

        SamajAidPost::create([
            'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'type' => 'need',
            'title' => 'Need a ride to Incheon', 'status' => 'open',
        ]);

        app(SamajDigest::class)->send();

        $this->assertDatabaseHas('notifications', ['user_id' => $member->id, 'type' => 'samaj_digest']);
    }

    public function test_resolved_aid_need_does_not_count(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['module_aid' => true]);
        $member = $this->user();
        $this->approveMember($samaj, $member, 'highlights');

        SamajAidPost::create([
            'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'type' => 'need',
            'title' => 'Already sorted', 'status' => 'resolved', 'resolved_at' => now(),
        ]);

        $sent = app(SamajDigest::class)->send();

        $this->assertSame(0, $sent);
    }

    public function test_newly_approved_resource_counts_as_a_highlight(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $samaj->update(['module_resources' => true]);
        $member = $this->user();
        $this->approveMember($samaj, $member, 'highlights');

        SamajResource::create([
            'samaj_id' => $samaj->id, 'submitted_by_id' => $owner->id, 'category' => 'doctor',
            'name' => 'Dr. Thapa Clinic', 'status' => 'approved', 'approved_by_id' => $owner->id,
        ]);

        app(SamajDigest::class)->send();

        $this->assertDatabaseHas('notifications', ['user_id' => $member->id, 'type' => 'samaj_digest']);
    }

    public function test_old_posts_outside_the_week_are_not_counted(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        $this->approveMember($samaj, $member, 'all');

        $post = SamajPost::create(['uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'body' => 'Old', 'status' => 'published']);
        $post->forceFill(['created_at' => now()->subWeeks(2)])->save();

        $sent = app(SamajDigest::class)->send();

        $this->assertSame(0, $sent);
    }
}
