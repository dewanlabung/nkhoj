<?php

namespace Tests\Feature;

use App\Domains\Notification\Services\PushQueue;
use App\Domains\Notification\Services\WebPush;
use App\Models\Blog\Category;
use App\Models\Notifications\Notification;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PushTest extends TestCase
{
    use DatabaseTransactions;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/';

    private function user(string $role = 'author'): User
    {
        return User::forceCreate(['uuid' => Str::uuid(), 'name' => 'Name ' . Str::random(4), 'username' => 'u' . Str::random(10),
            'email' => Str::random(10) . '@example.com', 'password' => bcrypt('secret-pass-123'), 'role' => $role, 'email_verified_at' => now()]);
    }

    /** A real browser-shaped subscription, so the encryption runs for real. */
    private function subscribe(User $user, ?string $endpoint = null): string
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $ec = openssl_pkey_get_details($key)['ec'];
        $endpoint ??= self::ENDPOINT . Str::random(30);
        $this->actingAs($user)->postJson('/push/subscribe', ['endpoint' => $endpoint, 'keys' => [
            'p256dh' => WebPush::encode("\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)),
            'auth'   => WebPush::encode(random_bytes(16)),
        ]])->assertOk();

        return $endpoint;
    }

    private function statuses(User $user): array
    {
        return DB::table('push_messages')->where('user_id', $user->id)->orderBy('id')->pluck('status')->all();
    }

    public function test_only_real_push_services_are_accepted(): void
    {
        $user = $this->user();
        foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://evil.example/x', 'https://fcm.googleapis.com.evil.example/x',
            'https://user@fcm.googleapis.com/x', 'https://fcm.googleapis.com:8443/x', 'file:///etc/passwd'] as $bad) {
            $this->assertFalse(WebPush::allowedEndpoint($bad), $bad);
        }
        foreach (['https://web.push.apple.com/abc', 'https://updates.push.services.mozilla.com/wpush/v2/a', 'https://wns2-par02p.notify.windows.com/w/?token=a'] as $good) {
            $this->assertTrue(WebPush::allowedEndpoint($good), $good);
        }
        $this->actingAs($user)->postJson('/push/subscribe', ['endpoint' => 'https://169.254.169.254/latest', 'keys' => ['p256dh' => str_repeat('A', 87), 'auth' => str_repeat('A', 22)]])
            ->assertStatus(422);
        $this->assertSame(0, DB::table('push_subscriptions')->where('user_id', $user->id)->count());
    }

    public function test_alerts_are_sent_retried_and_dead_devices_removed(): void
    {
        $user = $this->user();
        $good = $this->subscribe($user);
        $gone = $this->subscribe($user);
        $flaky = $this->subscribe($user);
        Http::fake(fn ($request) => Http::response('', match ($request->url()) { $good => 201, $gone => 410, default => 503 }));

        Notification::create(['user_id' => $user->id, 'type' => 'follow', 'data' => ['follower' => 'Sita', 'username' => 'sita']]);
        $queue = app(PushQueue::class);
        $this->assertSame(['sent' => 1, 'failed' => 0], $queue->sendDue());
        $this->assertSame(['sent', 'expired', 'queued'], $this->statuses($user));
        $this->assertSame(2, DB::table('push_subscriptions')->where('user_id', $user->id)->count());
        Http::assertSent(fn ($r) => $r->header('Content-Encoding') === ['aes128gcm'] && str_starts_with($r->header('Authorization')[0], 'vapid t=')
            && !str_contains($r->body(), 'Sita'));

        // Nothing is retried before its time; after four tries it is given up.
        $queue->sendDue();
        Http::assertSentCount(3);
        for ($i = 0; $i < 3; $i++) {
            $this->travel(20)->minutes();
            $queue->sendDue();
        }
        $this->assertSame(['sent', 'expired', 'failed'], $this->statuses($user));
    }

    public function test_choices_and_private_messages(): void
    {
        $reader = $this->user();
        $sender = $this->user();
        $this->subscribe($reader);

        $conversation = DB::table('conversations')->insertGetId(['uuid' => Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$reader, $sender] as $u) {
            DB::table('conversation_participants')->insert(['conversation_id' => $conversation, 'user_id' => $u->id]);
        }
        $this->actingAs($sender)->postJson("/inbox/{$conversation}/send", ['body' => 'My secret words'])->assertOk();
        $payload = DB::table('push_messages')->where('user_id', $reader->id)->value('payload');
        $this->assertStringContainsString("/inbox/{$conversation}", $payload);
        $this->assertStringNotContainsString('secret', $payload);
        $this->assertSame([], $this->statuses($sender));
        $this->actingAs($sender)->postJson("/inbox/{$conversation}/send", ['body' => 'and more'])->assertOk();
        $this->assertCount(1, $this->statuses($reader), 'one waiting alert per conversation');
        DB::table('push_messages')->where('user_id', $reader->id)->update(['status' => 'sent']);

        $this->actingAs($reader)->post('/push/preferences', ['activity' => '1'])->assertSessionHas('success');
        $this->actingAs($sender)->postJson("/inbox/{$conversation}/send", ['body' => 'again'])->assertOk();
        $this->assertCount(1, $this->statuses($reader), 'messages switched off');
    }

    public function test_followers_hear_about_a_topic_at_most_once_an_hour(): void
    {
        $author = $this->user('admin');
        $follower = $this->user();
        $this->subscribe($follower);
        $this->subscribe($author);
        $topic = Category::forceCreate(['name_en' => 'Visa', 'slug' => 'visa-' . Str::random(6)]);
        foreach ([$follower, $author] as $u) {
            DB::table('topic_follows')->insert(['user_id' => $u->id, 'category_id' => $topic->id, 'created_at' => now()]);
        }
        $publish = fn (string $title, string $audience = 'public') => $this->actingAs($author)->post('/posts', [
            'title' => $title, 'category_id' => $topic->id, 'body' => 'x', 'status' => 'published', 'audience' => $audience])->assertSessionHasNoErrors();

        $publish('Private note ' . Str::random(4), 'only_me');
        $this->assertSame([], $this->statuses($follower));
        $publish('First ' . Str::random(4));
        $publish('Second ' . Str::random(4));
        $this->assertCount(1, $this->statuses($follower));

        // Hidden before it was sent: never announced.
        Http::fake();
        DB::table('posts')->where('author_id', $author->id)->update(['is_spam_hidden' => true]);
        DB::table('push_messages')->where('user_id', '!=', $follower->id)->delete();
        app(PushQueue::class)->sendDue();
        $this->assertSame(['expired'], $this->statuses($follower));
        Http::assertNothingSent();
        // The author may get other alerts (a badge), never one about their own post.
        $this->assertSame(0, DB::table('push_messages')->where('user_id', $author->id)->where('kind', 'topics')->count());
    }

    public function test_admin_broadcast_and_settings_page(): void
    {
        $member = $this->user();
        $this->subscribe($member);
        $this->actingAs($member)->get('/account/notifications')->assertOk()->assertSee('Turn on for this device');
        $this->actingAs($member)->get('/admin/push')->assertForbidden();
        $this->actingAs($member)->post('/admin/push', ['title' => 't', 'body' => 'b'])->assertForbidden();

        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/admin/push')->assertOk()->assertSee('Send an alert');
        $this->actingAs($admin)->post('/admin/push', ['title' => 't', 'body' => 'b', 'url' => '//evil.example'])->assertSessionHasErrors('url');
        $this->actingAs($admin)->post('/admin/push', ['title' => 'Hello', 'body' => 'World', 'url' => '/topics'])->assertSessionHas('success');
        $this->assertGreaterThan(0, DB::table('push_messages')->where('user_id', $member->id)->count());
        $this->assertSame('/notifications', PushQueue::localPath('https://evil.example/x'));
    }
}
