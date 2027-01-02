<?php

namespace Tests\Feature;

use App\Models\UserEngagement\DirectMessage;
use App\Models\UserEngagement\User;
use App\Models\UserEngagement\UserWallet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The chat page (/inbox/{conversation}) used to fail before it drew anything: its messages were built
 * inside a multi-line @json(), which Blade cuts at every comma, and it read a $wallet it was never given.
 * The messages also came newest first, and the gift buttons posted to an address with no route.
 */
class InboxChatPageTest extends TestCase
{
    use DatabaseTransactions;

    private function user(): User
    {
        return User::forceCreate(['uuid' => Str::uuid(), 'name' => 'Name ' . Str::random(4), 'username' => 'u' . Str::random(10),
            'email' => Str::random(10) . '@example.com', 'password' => bcrypt('secret-pass-123'), 'role' => 'author', 'email_verified_at' => now()]);
    }

    private function conversation(User ...$users): int
    {
        $id = DB::table('conversations')->insertGetId(['uuid' => Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($users as $u) {
            DB::table('conversation_participants')->insert(['conversation_id' => $id, 'user_id' => $u->id]);
        }

        return $id;
    }

    public function test_the_chat_page_opens_and_carries_the_messages(): void
    {
        $me = $this->user();
        $friend = $this->user();
        $conversation = $this->conversation($me, $friend);
        DirectMessage::create(['conversation_id' => $conversation, 'sender_id' => $friend->id, 'body' => 'Hi, are you "free" tomorrow?']);
        $this->travel(1)->minutes();
        DirectMessage::create(['conversation_id' => $conversation, 'sender_id' => $me->id, 'body' => 'Yes, after 6']);

        $page = $this->actingAs($me)->get("/inbox/{$conversation}")->assertOk();

        $page->assertSee($friend->name);
        $html = $page->getContent();
        preg_match('/messages: (\[.*?\]),\n/s', $html, $m);
        $this->assertNotEmpty($m, 'the messages list is written into the page');
        $messages = json_decode($m[1], true);
        $this->assertSame(['Hi, are you "free" tomorrow?', 'Yes, after 6'], array_column($messages, 'body'));
        $this->assertSame([false, true], array_column($messages, 'mine'));
        $page->assertSee('lastId: ' . end($messages)['id'] . ',', false);
        $page->assertSee('action="/gifts/' . $friend->id . '"', false);
    }

    public function test_the_gift_panel_shows_the_coin_balance(): void
    {
        $me = $this->user();
        $conversation = $this->conversation($me, $this->user());

        $this->actingAs($me)->get("/inbox/{$conversation}")->assertOk()->assertSee('coinBalance: 0,', false);
        $this->assertSame(0, UserWallet::where('user_id', $me->id)->count(), 'opening a chat creates no wallet');

        UserWallet::forUser($me->id)->earn(42);
        $this->actingAs($me)->get("/inbox/{$conversation}")->assertOk()->assertSee('coinBalance: 42,', false);
    }

    public function test_someone_outside_the_conversation_cannot_open_it(): void
    {
        $conversation = $this->conversation($this->user(), $this->user());

        $this->actingAs($this->user())->get("/inbox/{$conversation}")->assertForbidden();
    }
}
