<?php

namespace App\Services;

use App\Domains\Place\Models\PageBlock;
use App\Domains\Place\Models\PageConversation;
use App\Domains\Place\Models\PageMessage;
use App\Domains\Place\Models\SocialPage;
use App\Jobs\CreateNotification;
use App\Models\UserEngagement\User;
use App\Support\PageSettings;
use Illuminate\Support\Facades\DB;

/** Messages between visitors and pages, shared by the website and the app API. */
class PageMessaging
{
    /** A live page with messaging on, both site-wide and for this page; otherwise 404. */
    public function open(SocialPage $page): SocialPage
    {
        abort_unless($this->isOpen($page), 404);

        return $page;
    }

    public function isOpen(SocialPage $page): bool
    {
        return PageSettings::all()['messages'] && $page->is_active && ($page->status ?? 'active') === 'active'
            && ($page->messages_enabled ?? true);
    }

    public function isBlocked(SocialPage $page, int $userId): bool
    {
        return PageBlock::where('social_page_id', $page->id)->where('blocked_user_id', $userId)->exists();
    }

    public function thread(SocialPage $page, User $visitor): ?PageConversation
    {
        return PageConversation::where('social_page_id', $page->id)->where('user_id', $visitor->id)->first();
    }

    public function fromVisitor(SocialPage $page, User $visitor, string $body): PageMessage
    {
        abort_if($page->isManagedBy($visitor), 422, 'You manage this page. Reply from its inbox.');
        abort_if($this->isBlocked($page, $visitor->id), 403, 'This page is not accepting messages from you.');

        $conversation = PageConversation::firstOrCreate(['social_page_id' => $page->id, 'user_id' => $visitor->id]);
        $firstUnread = $conversation->page_unread === 0 || $conversation->wasRecentlyCreated;
        $message = $this->add($conversation, $visitor, false, $body);

        // One notice per unread thread, not one per line typed.
        if ($firstUnread) {
            $managers = $page->admins()->whereNotNull('accepted_at')->pluck('user_id')->push($page->user_id)->unique();
            foreach ($managers as $id) {
                $this->notify($id, "{$visitor->name} sent a message to {$page->name}.", "/pages/{$page->slug}/inbox/{$conversation->id}");
            }
        }

        return $message;
    }

    public function fromPage(PageConversation $conversation, User $manager, string $body): PageMessage
    {
        $firstUnread = (int) $conversation->visitor_unread === 0;
        $message = $this->add($conversation, $manager, true, $body);

        if ($firstUnread) {
            $page = $conversation->page;
            $this->notify($conversation->user_id, "{$page->name} replied to your message.", "/pages/{$page->slug}/messages");
        }

        return $message;
    }

    public function markRead(PageConversation $conversation, bool $asPage): void
    {
        $column = $asPage ? 'page_unread' : 'visitor_unread';
        if ($conversation->{$column}) {
            $conversation->update([$column => 0]);
        }
    }

    public function unreadReplies(int $userId): int
    {
        return (int) PageConversation::where('user_id', $userId)->sum('visitor_unread');
    }

    public function unreadForPage(SocialPage $page): int
    {
        return (int) PageConversation::where('social_page_id', $page->id)->sum('page_unread');
    }

    /** The newest 200 messages of a thread, oldest first. */
    public function messages(PageConversation $conversation)
    {
        return $conversation->messages()->with('sender:id,name')->latest('id')->limit(200)->get()->reverse()->values();
    }

    public function forget(int $pageId): void
    {
        $ids = PageConversation::where('social_page_id', $pageId)->pluck('id');
        PageMessage::whereIn('page_conversation_id', $ids)->delete();
        PageConversation::whereIn('id', $ids)->delete();
    }

    private function add(PageConversation $conversation, User $sender, bool $fromPage, string $body): PageMessage
    {
        return DB::transaction(function () use ($conversation, $sender, $fromPage, $body) {
            $message = PageMessage::create([
                'page_conversation_id' => $conversation->id, 'sender_id' => $sender->id,
                'from_page' => $fromPage, 'body' => trim($body),
            ]);
            $conversation->increment($fromPage ? 'visitor_unread' : 'page_unread', 1, ['last_message_at' => now()]);

            return $message;
        });
    }

    private function notify(int $userId, string $text, string $url): void
    {
        try {
            CreateNotification::dispatchSync($userId, 'page_message', ['message' => $text, 'url' => $url]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
