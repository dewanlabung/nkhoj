<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajAidPost;
use App\Domains\Samaj\Models\SamajAidResponse;
use App\Domains\Samaj\Models\SamajResource;
use App\Domains\Samaj\Services\SamajHelpfulness;
use App\Models\UserEngagement\User;
use App\Services\Badges\BadgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * "Most helpful this month" (per-Samaj, rolling 30 days — see SamajHelpfulness) and the
 * related site-wide, all-time samaj_helpfulness badge metric (see BadgeService::metric()).
 */
class SamajHelpfulnessTest extends TestCase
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
        $this->post('/samaj', ['name' => 'Helpfulness Group ' . Str::random(4), 'privacy' => 'public', 'module_aid' => '1', 'module_resources' => '1']);
        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    public function test_ranks_members_by_responses_plus_approved_resources_this_month(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $helper = $this->user();
        $quietHelper = $this->user();

        $post1 = SamajAidPost::create(['samaj_id' => $samaj->id, 'user_id' => $owner->id, 'type' => 'need', 'title' => 'Need A', 'status' => 'open']);
        $post2 = SamajAidPost::create(['samaj_id' => $samaj->id, 'user_id' => $owner->id, 'type' => 'need', 'title' => 'Need B', 'status' => 'open']);
        SamajAidResponse::create(['aid_post_id' => $post1->id, 'user_id' => $helper->id, 'message' => 'I can help']);
        SamajAidResponse::create(['aid_post_id' => $post2->id, 'user_id' => $helper->id, 'message' => 'Me too']);
        SamajAidResponse::create(['aid_post_id' => $post1->id, 'user_id' => $quietHelper->id, 'message' => 'Sure']);

        SamajResource::create(['samaj_id' => $samaj->id, 'submitted_by_id' => $helper->id, 'category' => 'doctor', 'name' => 'Clinic', 'status' => 'approved']);

        $ranking = SamajHelpfulness::topForMonth($samaj);

        $this->assertSame($helper->id, $ranking->first()['user']->id);
        $this->assertSame(3, $ranking->first()['count']); // 2 responses + 1 approved resource
    }

    public function test_activity_older_than_thirty_days_does_not_count(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $helper = $this->user();

        $post = SamajAidPost::create(['samaj_id' => $samaj->id, 'user_id' => $owner->id, 'type' => 'need', 'title' => 'Need A', 'status' => 'open']);
        $response = SamajAidResponse::create(['aid_post_id' => $post->id, 'user_id' => $helper->id, 'message' => 'I can help']);
        $response->forceFill(['created_at' => now()->subDays(45)])->save();

        $ranking = SamajHelpfulness::topForMonth($samaj);

        $this->assertTrue($ranking->isEmpty());
    }

    public function test_pending_resource_submissions_do_not_count(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $submitter = $this->user();

        SamajResource::create(['samaj_id' => $samaj->id, 'submitted_by_id' => $submitter->id, 'category' => 'doctor', 'name' => 'Clinic', 'status' => 'pending']);

        $ranking = SamajHelpfulness::topForMonth($samaj);

        $this->assertTrue($ranking->isEmpty());
    }

    public function test_samaj_is_unaffected_by_another_samajs_activity(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $otherOwner = $this->user();
        $otherSamaj = $this->makeSamaj($otherOwner);
        $helper = $this->user();

        $post = SamajAidPost::create(['samaj_id' => $otherSamaj->id, 'user_id' => $otherOwner->id, 'type' => 'need', 'title' => 'Need A', 'status' => 'open']);
        SamajAidResponse::create(['aid_post_id' => $post->id, 'user_id' => $helper->id, 'message' => 'I can help']);

        $ranking = SamajHelpfulness::topForMonth($samaj);

        $this->assertTrue($ranking->isEmpty());
    }

    public function test_badge_metric_counts_responses_and_approved_resources_all_time_across_every_samaj(): void
    {
        $owner = $this->user();
        $samajA = $this->makeSamaj($owner);
        $helper = $this->user();
        $this->makeSamaj($this->user()); // unrelated samaj, just to ensure no cross-talk

        $post = SamajAidPost::create(['samaj_id' => $samajA->id, 'user_id' => $owner->id, 'type' => 'need', 'title' => 'Need A', 'status' => 'open']);
        $oldResponse = SamajAidResponse::create(['aid_post_id' => $post->id, 'user_id' => $helper->id, 'message' => 'I can help']);
        $oldResponse->forceFill(['created_at' => now()->subYear()])->save(); // all-time metric: old activity still counts

        SamajResource::create(['samaj_id' => $samajA->id, 'submitted_by_id' => $helper->id, 'category' => 'doctor', 'name' => 'Clinic', 'status' => 'approved']);
        SamajResource::create(['samaj_id' => $samajA->id, 'submitted_by_id' => $helper->id, 'category' => 'lawyer', 'name' => 'Still Pending', 'status' => 'pending']);

        $count = app(BadgeService::class)->metric($helper, 'samaj_helpfulness');

        $this->assertSame(2, $count); // 1 response + 1 approved resource, pending one excluded
    }
}
