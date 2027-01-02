<?php

namespace App\Http\Controllers;

use App\Models\UserEngagement\Conversation;
use App\Models\UserEngagement\ConversationParticipant;
use App\Models\UserEngagement\DirectMessage;
use App\Models\UserEngagement\User;
use App\Models\UserEngagement\UserWallet;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class InboxController extends Controller
{
    public function __construct(private SiteSettingsService $settings) {}

    private function chatSettings(): array
    {
        return $this->settings->get()['chat'] ?? [];
    }

    private function ensureChatEnabled(): void
    {
        abort_unless($this->chatSettings()['enabled'] ?? true, 503, 'Chat is currently disabled.');
    }

    public function index()
    {
        $this->ensureChatEnabled();
        $myId = auth()->id();
        $conversations = Conversation::whereHas('participants', fn($q) => $q->where('user_id', $myId))
            ->with(['participants.user', 'messages' => fn($q) => $q->visible()->limit(1)])
            ->get()
            ->sortByDesc(fn($c) => $c->messages->first()?->created_at)
            ->values();
        return view('inbox.index', compact('conversations'));
    }

    public function show(Conversation $conversation)
    {
        $this->ensureChatEnabled();
        $myId = auth()->id();
        abort_unless($conversation->participants()->where('user_id', $myId)->exists(), 403);

        // messages() sorts newest first; the chat reads oldest to newest and polls from the last id.
        $messages = $conversation->messages()->visible()->with('sender')->reorder()->orderBy('id')->get();

        // Mark as read
        $conversation->participants()->where('user_id', $myId)->update(['last_read_at' => now()]);

        // Mark view-once messages as viewed
        $messages->each(function ($msg) use ($myId) {
            if ($msg->is_view_once && !$msg->viewed_at && $msg->sender_id !== $myId) {
                $msg->update(['viewed_at' => now()]);
            }
        });

        $other = $conversation->otherUser($myId);
        $otherLastReadAt = $conversation->participants()->where('user_id', $other?->id)->value('last_read_at');
        $chat = $this->chatSettings();
        // Read only: opening a chat shouldn't create a wallet row. No wallet means no coins yet.
        $coinBalance = (int) UserWallet::where('user_id', $myId)->value('coins');

        return view('inbox.show', compact('conversation', 'messages', 'other', 'otherLastReadAt', 'chat', 'coinBalance'));
    }

    public function start(Request $request)
    {
        $this->ensureChatEnabled();
        $data = $request->validate(['user_id' => 'required|exists:users,id']);
        $myId = auth()->id();
        abort_if($data['user_id'] == $myId, 422);
        abort_if(auth()->user()->hasBlockRelationshipWith((int) $data['user_id']), 403);

        $conversation = Conversation::between($myId, $data['user_id']);
        if (!$conversation) {
            $conversation = Conversation::create(['uuid' => Str::uuid()]);
            ConversationParticipant::create(['conversation_id' => $conversation->id, 'user_id' => $myId]);
            ConversationParticipant::create(['conversation_id' => $conversation->id, 'user_id' => $data['user_id']]);
        }

        return response()->json(['conversation_id' => $conversation->id, 'redirect' => "/inbox/{$conversation->id}"]);
    }

    public function send(Request $request, Conversation $conversation)
    {
        $this->ensureChatEnabled();
        $myId = auth()->id();
        abort_unless($conversation->participants()->where('user_id', $myId)->exists(), 403);
        $other = $conversation->otherUser($myId);
        abort_if($other && auth()->user()->hasBlockRelationshipWith($other->id), 403);

        $data = $request->validate([
            'body'        => 'nullable|string|max:2000',
            'is_view_once'=> 'boolean',
            'expires_in'  => 'nullable|in:300,3600,86400,604800', // 5min,1h,24h,7d in seconds
        ]);

        $expiresAt = isset($data['expires_in']) ? now()->addSeconds((int) $data['expires_in']) : null;

        $msg = DirectMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id'       => $myId,
            'body'            => $data['body'] ?? null,
            'is_view_once'    => $data['is_view_once'] ?? false,
            'expires_at'      => $expiresAt,
        ]);
        $msg->load('sender');

        Cache::forget("chat_typing:{$conversation->id}:{$myId}");

        return response()->json([
            'id'          => $msg->id,
            'body'        => $msg->body,
            'sender'      => $msg->sender->name,
            'sender_id'   => $msg->sender_id,
            'mine'        => true,
            'is_view_once'=> $msg->is_view_once,
            'expires_at'  => $msg->expires_at?->toIso8601String(),
            'time'        => $msg->created_at->diffForHumans(),
            'created_iso' => $msg->created_at->toIso8601String(),
        ]);
    }

    public function poll(Request $request, Conversation $conversation)
    {
        $this->ensureChatEnabled();
        $myId = auth()->id();
        abort_unless($conversation->participants()->where('user_id', $myId)->exists(), 403);

        $chat  = $this->chatSettings();
        $since = $request->query('since', 0);
        $msgs  = DirectMessage::where('conversation_id', $conversation->id)
            ->where('id', '>', $since)
            ->visible()
            ->with('sender')
            ->orderBy('id')
            ->limit(30)
            ->get();

        $other = $conversation->otherUser($myId);

        $otherTyping = false;
        if ($other && ($chat['typing_status_enabled'] ?? true)) {
            $otherTyping = Cache::has("chat_typing:{$conversation->id}:{$other->id}");
        }

        $otherLastReadAt = null;
        if ($other && ($chat['seen_status_enabled'] ?? true)) {
            $otherLastReadAt = $conversation->participants()->where('user_id', $other->id)->value('last_read_at');
        }

        return response()->json([
            'messages' => $msgs->map(fn($m) => [
                'id'           => $m->id,
                'body'         => $m->isViewableBy($myId) ? $m->body : null,
                'viewable'     => $m->isViewableBy($myId),
                'is_view_once' => $m->is_view_once,
                'sender'       => $m->sender->name,
                'sender_id'    => $m->sender_id,
                'mine'         => $m->sender_id === $myId,
                'expires_at'   => $m->expires_at?->toIso8601String(),
                'time'         => $m->created_at->diffForHumans(),
                'created_iso'  => $m->created_at->toIso8601String(),
            ]),
            'other_typing'       => $otherTyping,
            'other_last_read_at' => $otherLastReadAt?->toIso8601String(),
        ]);
    }

    public function typing(Conversation $conversation)
    {
        $this->ensureChatEnabled();
        $myId = auth()->id();
        abort_unless($conversation->participants()->where('user_id', $myId)->exists(), 403);
        abort_unless($this->chatSettings()['typing_status_enabled'] ?? true, 404);

        Cache::put("chat_typing:{$conversation->id}:{$myId}", true, now()->addSeconds(6));

        return response()->noContent();
    }

    public function destroy(Conversation $conversation, DirectMessage $message)
    {
        $this->ensureChatEnabled();
        $myId = auth()->id();
        abort_unless($this->chatSettings()['delete_for_everyone_enabled'] ?? true, 404);
        abort_unless($message->conversation_id === $conversation->id, 404);
        abort_unless($message->sender_id === $myId, 403);

        $message->delete();

        return response()->noContent();
    }
}
