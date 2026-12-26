<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Place\Models\PageConversation;
use App\Domains\Place\Models\PageMessage;
use App\Domains\Place\Models\SocialPage;
use App\Services\PageMessaging;
use Illuminate\Http\Request;

/** Page messages for the Android and iOS apps. */
class PageMessageController extends ContentController
{
    public function __construct(private PageMessaging $messaging) {}

    public function mine(Request $request)
    {
        return $this->paged(
            PageConversation::where('user_id', $request->user()->id)->whereHas('page')->with('page')->latest('last_message_at'),
            fn (PageConversation $c) => [
                'id' => $c->id, 'unread' => $c->visitor_unread, 'last_message_at' => $c->last_message_at,
                'page' => $c->page->only('id', 'slug', 'name', 'avatar_url'),
            ]
        );
    }

    public function thread(Request $request, int $id)
    {
        $page = $this->messaging->open(SocialPage::findOrFail($id));
        $conversation = $this->messaging->thread($page, $request->user());

        return $this->show($page, $conversation, false);
    }

    public function send(Request $request, int $id)
    {
        $page = $this->messaging->open(SocialPage::findOrFail($id));
        $message = $this->messaging->fromVisitor($page, $request->user(), $this->body($request));

        return $this->one($this->present($message, $page, false), 201);
    }

    public function inbox(Request $request, int $id)
    {
        $page = $this->messaging->open(SocialPage::findOrFail($id));
        abort_unless($page->isManagedBy($request->user()), 403, 'You do not manage this page.');

        return $this->paged(
            PageConversation::where('social_page_id', $page->id)->whereHas('user')->with('user')->latest('last_message_at'),
            fn (PageConversation $c) => [
                'id' => $c->id, 'unread' => $c->page_unread, 'last_message_at' => $c->last_message_at,
                'user' => $c->user->only('id', 'name', 'username'),
            ]
        );
    }

    public function conversation(Request $request, int $id)
    {
        [$conversation, $page] = $this->managed($request, $id);

        return $this->show($page, $conversation, true);
    }

    public function reply(Request $request, int $id)
    {
        [$conversation, $page] = $this->managed($request, $id);
        $message = $this->messaging->fromPage($conversation, $request->user(), $this->body($request));

        return $this->one($this->present($message, $page, true), 201);
    }

    /** @return array{PageConversation, SocialPage} */
    private function managed(Request $request, int $id): array
    {
        $conversation = PageConversation::findOrFail($id);
        $page = $this->messaging->open(SocialPage::findOrFail($conversation->social_page_id));
        abort_unless($page->isManagedBy($request->user()), 403, 'You do not manage this page.');

        return [$conversation, $page];
    }

    private function show(SocialPage $page, ?PageConversation $conversation, bool $asPage)
    {
        $messages = $conversation ? $this->messaging->messages($conversation) : collect();
        if ($conversation) {
            $this->messaging->markRead($conversation, $asPage);
        }

        return $this->one([
            'conversation_id' => $conversation?->id,
            'page'            => $page->only('id', 'slug', 'name', 'avatar_url'),
            'messages'        => $messages->map(fn (PageMessage $m) => $this->present($m, $page, $asPage))->all(),
        ]);
    }

    /** Visitors see the page as the author, never which admin typed. */
    private function present(PageMessage $m, SocialPage $page, bool $asPage): array
    {
        return [
            'id'        => $m->id,
            'body'      => $m->body,
            'from_page' => $m->from_page,
            'author'    => $m->from_page && !$asPage ? $page->name : $m->sender?->name,
            'sent_at'   => $m->created_at,
        ];
    }

    private function body(Request $request): string
    {
        return $request->validate(['body' => 'required|string|max:2000'])['body'];
    }
}
