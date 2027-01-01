<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Models\SamajPost;
use App\Models\LoggingAnalytics\ContentReport;
use App\Models\QnA\Prompt;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The FB-Groups-reference redesign: pin/notification preferences, reporting a Samaj
 * or a post, the dedicated pending-posts view, the wall's sort control, and the
 * on-demand AI fact-check banner. See resources/views/samaj/show.blade.php.
 */
class SamajRedesignTest extends TestCase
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

    private function makeSamaj(User $owner, array $overrides = []): Samaj
    {
        $this->actingAs($owner);
        $this->post('/samaj', array_merge([
            'name' => 'Pin Test Group ' . Str::random(4),
            'privacy' => 'public',
        ], $overrides));

        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    // ── Pin ──────────────────────────────────────────────────────────────

    public function test_member_can_pin_and_unpin_a_samaj(): void
    {
        $owner = $this->member();
        $samaj = $this->makeSamaj($owner);

        $this->post("/samaj/{$samaj->slug}/pin")->assertRedirect();
        $member = SamajMember::where('samaj_id', $samaj->id)->where('user_id', $owner->id)->firstOrFail();
        $this->assertNotNull($member->pinned_at);

        $this->post("/samaj/{$samaj->slug}/pin")->assertRedirect();
        $this->assertNull($member->fresh()->pinned_at);
    }

    public function test_non_member_cannot_pin_a_samaj(): void
    {
        $owner = $this->member();
        $samaj = $this->makeSamaj($owner);

        $this->actingAs($this->member());
        $this->post("/samaj/{$samaj->slug}/pin")->assertStatus(403);
    }

    // ── Notification level ──────────────────────────────────────────────

    public function test_member_can_set_notification_level(): void
    {
        $owner = $this->member();
        $samaj = $this->makeSamaj($owner);

        $this->post("/samaj/{$samaj->slug}/notifications", ['level' => 'highlights'])->assertRedirect();

        $member = SamajMember::where('samaj_id', $samaj->id)->where('user_id', $owner->id)->firstOrFail();
        $this->assertSame('highlights', $member->notification_level);
    }

    public function test_invalid_notification_level_is_rejected(): void
    {
        $owner = $this->member();
        $samaj = $this->makeSamaj($owner);

        $this->post("/samaj/{$samaj->slug}/notifications", ['level' => 'everything'])->assertSessionHasErrors('level');
    }

    // ── Reporting (generic ContentReport, extended for Samaj) ───────────

    public function test_member_can_report_a_samaj(): void
    {
        $owner = $this->member();
        $samaj = $this->makeSamaj($owner);
        $reporter = $this->member();
        $this->actingAs($reporter);

        $this->postJson('/report', ['type' => 'samaj', 'id' => $samaj->id, 'reason' => 'spam'])
            ->assertOk()
            ->assertJson(['message' => 'Report submitted. Thank you.']);

        $this->assertDatabaseHas('content_reports', [
            'reporter_id' => $reporter->id,
            'reportable_type' => Samaj::class,
            'reportable_id' => $samaj->id,
            'reason' => 'spam',
        ]);
    }

    public function test_member_can_report_a_samaj_post_but_not_twice(): void
    {
        $owner = $this->member();
        $samaj = $this->makeSamaj($owner);
        $post = SamajPost::create([
            'uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id,
            'body' => 'Some claim about visas', 'status' => 'published',
        ]);

        $reporter = $this->member();
        $this->actingAs($reporter);

        $this->postJson('/report', ['type' => 'samaj_post', 'id' => $post->id, 'reason' => 'misinformation'])->assertOk();
        $this->postJson('/report', ['type' => 'samaj_post', 'id' => $post->id, 'reason' => 'misinformation'])->assertStatus(409);

        $this->assertSame(1, ContentReport::where('reportable_type', SamajPost::class)->where('reportable_id', $post->id)->count());
    }

    // ── Pending posts view ──────────────────────────────────────────────

    public function test_non_admin_author_sees_only_their_own_pending_post(): void
    {
        $owner = $this->member();
        $samaj = $this->makeSamaj($owner, ['require_post_approval' => '1']);

        $author = $this->member();
        $this->actingAs($author);
        $this->post("/samaj/{$samaj->slug}/join");
        $this->post("/samaj/{$samaj->slug}/posts", ['body' => 'My pending post']);

        $otherAuthor = $this->member();
        $this->actingAs($otherAuthor);
        $this->post("/samaj/{$samaj->slug}/join");
        $this->post("/samaj/{$samaj->slug}/posts", ['body' => "Someone else's pending post"]);

        $this->actingAs($author);
        $response = $this->get("/samaj/{$samaj->slug}");
        $response->assertOk();
        $pendingPosts = $response->viewData('pendingPosts');
        $this->assertCount(1, $pendingPosts);
        $this->assertSame('My pending post', $pendingPosts->first()->body);
    }

    public function test_admin_sees_all_pending_posts(): void
    {
        $owner = $this->member();
        $samaj = $this->makeSamaj($owner, ['require_post_approval' => '1']);

        $author = $this->member();
        $this->actingAs($author);
        $this->post("/samaj/{$samaj->slug}/join");
        $this->post("/samaj/{$samaj->slug}/posts", ['body' => 'Awaiting review']);

        $this->actingAs($owner);
        $response = $this->get("/samaj/{$samaj->slug}");
        $this->assertCount(1, $response->viewData('pendingPosts'));
    }

    // ── Sort control ─────────────────────────────────────────────────────

    public function test_relevant_sort_orders_posts_by_engagement_over_recency(): void
    {
        $owner = $this->member();
        $samaj = $this->makeSamaj($owner);

        // created_at/likes_count aren't in SamajPost's fillable, so mass assignment via
        // create() silently drops them — set them after create() with forceFill()
        // instead, or both posts end up with identical engagement (0) and near-identical
        // timestamps, making the ordering effectively random. comments_count is left
        // alone (not just a plain column — withCount('comments') recomputes it from the
        // real comments relation), so the "relevant" ranking is driven by likes here.
        $older = SamajPost::create([
            'uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id,
            'body' => 'Older but popular', 'status' => 'published',
        ]);
        $older->forceFill(['created_at' => now()->subDays(3), 'likes_count' => 10])->save();

        $newer = SamajPost::create([
            'uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id,
            'body' => 'Newer but quiet', 'status' => 'published',
        ]);
        $newer->forceFill(['created_at' => now(), 'likes_count' => 0])->save();

        $newest = $this->get("/samaj/{$samaj->slug}?sort=newest")->viewData('posts');
        $this->assertSame($newer->id, $newest->first()->id);

        $relevant = $this->get("/samaj/{$samaj->slug}?sort=relevant")->viewData('posts');
        $this->assertSame($older->id, $relevant->first()->id);
    }

    public function test_relevant_sort_decays_old_engagement_so_a_stale_post_does_not_rank_forever(): void
    {
        $owner = $this->member();
        $samaj = $this->makeSamaj($owner);

        // A month-old post with modest engagement should eventually lose to a same-day
        // post with comparable engagement — EngagementRanking's time-decay, not a flat
        // likes+comments count (which would keep the stale post on top forever).
        $stale = SamajPost::create([
            'uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id,
            'body' => 'Old viral post', 'status' => 'published',
        ]);
        $stale->forceFill(['created_at' => now()->subDays(30), 'likes_count' => 10])->save();

        $fresh = SamajPost::create([
            'uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id,
            'body' => 'Fresh and almost as popular', 'status' => 'published',
        ]);
        $fresh->forceFill(['created_at' => now()->subHours(2), 'likes_count' => 8])->save();

        $relevant = $this->get("/samaj/{$samaj->slug}?sort=relevant")->viewData('posts');
        $this->assertSame($fresh->id, $relevant->first()->id);
    }

    // ── AI fact-check ─────────────────────────────────────────────────────

    public function test_fact_check_endpoint_returns_the_ai_verdict(): void
    {
        Prompt::create([
            'name' => 'samaj_fact_check', 'description' => 'test', 'content' => 'system prompt',
            'is_active' => true, 'version' => 1,
        ]);

        Http::fake(['*/chat/completions*' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'verdict' => 'caution',
                    'summary' => 'One claim should be checked.',
                    'flags'   => [['claim' => 'fine is 500,000 won', 'concern' => 'amount not confirmed against an official source']],
                ])],
            ]],
        ], 200)]);

        $owner = $this->member();
        $samaj = $this->makeSamaj($owner);
        $post = SamajPost::create([
            'uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id,
            'body' => 'If you overstay the fine is 500,000 won.', 'status' => 'published',
        ]);

        $this->postJson("/samaj/{$samaj->slug}/posts/{$post->id}/fact-check")
            ->assertOk()
            ->assertJson([
                'verdict' => 'caution',
                'summary' => 'One claim should be checked.',
            ])
            ->assertJsonCount(1, 'flags');
    }

    public function test_fact_check_endpoint_degrades_gracefully_when_the_ai_gateway_is_unreachable(): void
    {
        Prompt::create([
            'name' => 'samaj_fact_check', 'description' => 'test', 'content' => 'system prompt',
            'is_active' => true, 'version' => 1,
        ]);

        Http::fake(['*/chat/completions*' => Http::response(['error' => ['message' => 'down']], 500)]);

        $owner = $this->member();
        $samaj = $this->makeSamaj($owner);
        $post = SamajPost::create([
            'uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id,
            'body' => 'Some claim.', 'status' => 'published',
        ]);

        $this->postJson("/samaj/{$samaj->slug}/posts/{$post->id}/fact-check")
            ->assertOk()
            ->assertJsonStructure(['verdict', 'summary', 'flags']);
    }
}
