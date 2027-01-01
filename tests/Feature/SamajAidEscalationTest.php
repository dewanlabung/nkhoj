<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajAdmin;
use App\Domains\Samaj\Models\SamajAidPost;
use App\Domains\Samaj\Models\SamajAidResponse;
use App\Domains\Samaj\Services\AidPostEscalation;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Escalating unanswered mutual-aid "need" posts to a Samaj's admins/mods — see AidPostEscalation. */
class SamajAidEscalationTest extends TestCase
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
        $this->post('/samaj', ['name' => 'Aid Escalation Group ' . Str::random(4), 'privacy' => 'public', 'module_aid' => '1']);
        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    public function test_an_old_unanswered_need_post_notifies_the_admin(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $poster = $this->user();

        $post = SamajAidPost::create(['samaj_id' => $samaj->id, 'user_id' => $poster->id, 'type' => 'need', 'title' => 'Need a ride to Incheon', 'status' => 'open']);
        $post->forceFill(['created_at' => now()->subDays(4)])->save();

        $sent = app(AidPostEscalation::class)->run();

        $this->assertSame(1, $sent);
        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'samaj_aid_escalated']);
        $this->assertNotNull($post->fresh()->escalated_at);
    }

    public function test_a_recent_unanswered_need_post_is_not_yet_escalated(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $poster = $this->user();

        SamajAidPost::create(['samaj_id' => $samaj->id, 'user_id' => $poster->id, 'type' => 'need', 'title' => 'Need help today', 'status' => 'open']);

        $sent = app(AidPostEscalation::class)->run();

        $this->assertSame(0, $sent);
        $this->assertDatabaseMissing('notifications', ['type' => 'samaj_aid_escalated']);
    }

    public function test_a_post_with_a_response_is_not_escalated(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $poster = $this->user();
        $responder = $this->user();

        $post = SamajAidPost::create(['samaj_id' => $samaj->id, 'user_id' => $poster->id, 'type' => 'need', 'title' => 'Need a ride', 'status' => 'open']);
        $post->forceFill(['created_at' => now()->subDays(5)])->save();
        SamajAidResponse::create(['aid_post_id' => $post->id, 'user_id' => $responder->id, 'message' => 'I can help!']);

        $sent = app(AidPostEscalation::class)->run();

        $this->assertSame(0, $sent);
        $this->assertNull($post->fresh()->escalated_at);
    }

    public function test_an_offer_post_is_never_escalated(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $poster = $this->user();

        $post = SamajAidPost::create(['samaj_id' => $samaj->id, 'user_id' => $poster->id, 'type' => 'offer', 'title' => 'I can tutor Korean', 'status' => 'open']);
        $post->forceFill(['created_at' => now()->subDays(10)])->save();

        $sent = app(AidPostEscalation::class)->run();

        $this->assertSame(0, $sent);
    }

    public function test_a_resolved_need_post_is_not_escalated(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $poster = $this->user();

        $post = SamajAidPost::create(['samaj_id' => $samaj->id, 'user_id' => $poster->id, 'type' => 'need', 'title' => 'Need a ride', 'status' => 'resolved', 'resolved_at' => now()]);
        $post->forceFill(['created_at' => now()->subDays(10)])->save();

        $sent = app(AidPostEscalation::class)->run();

        $this->assertSame(0, $sent);
    }

    public function test_an_already_escalated_post_is_not_escalated_twice(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $poster = $this->user();

        $post = SamajAidPost::create(['samaj_id' => $samaj->id, 'user_id' => $poster->id, 'type' => 'need', 'title' => 'Need a ride', 'status' => 'open']);
        $post->forceFill(['created_at' => now()->subDays(10), 'escalated_at' => now()->subDays(6)])->save();

        $sent = app(AidPostEscalation::class)->run();

        $this->assertSame(0, $sent);
    }

    public function test_every_admin_or_mod_of_the_samaj_is_notified(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $mod = $this->user();
        SamajAdmin::create(['samaj_id' => $samaj->id, 'user_id' => $mod->id, 'role' => 'moderator']);
        $poster = $this->user();

        $post = SamajAidPost::create(['samaj_id' => $samaj->id, 'user_id' => $poster->id, 'type' => 'need', 'title' => 'Need a ride', 'status' => 'open']);
        $post->forceFill(['created_at' => now()->subDays(4)])->save();

        $sent = app(AidPostEscalation::class)->run();

        $this->assertSame(2, $sent);
        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'samaj_aid_escalated']);
        $this->assertDatabaseHas('notifications', ['user_id' => $mod->id, 'type' => 'samaj_aid_escalated']);
    }
}
