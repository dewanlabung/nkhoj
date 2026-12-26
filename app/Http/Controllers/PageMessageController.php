<?php

namespace App\Http\Controllers;

use App\Domains\Place\Models\PageConversation;
use App\Domains\Place\Models\SocialPage;
use App\Services\PageMessaging;
use App\Support\PageSettings;
use Illuminate\Http\Request;

class PageMessageController extends Controller
{
    public function __construct(private PageMessaging $messaging) {}

    /** The visitor's own threads with pages. */
    public function mine(Request $request)
    {
        abort_unless(PageSettings::all()['messages'], 404);

        $conversations = PageConversation::where('user_id', $request->user()->id)
            ->whereHas('page')->with('page')->latest('last_message_at')->paginate(20);

        return view('social-pages.messages.mine', compact('conversations'));
    }

    public function thread(Request $request, string $slug)
    {
        $page = $this->messaging->open($this->page($slug));
        if ($page->isManagedBy($request->user())) {
            return redirect("/pages/{$page->slug}/inbox");
        }
        $conversation = $this->messaging->thread($page, $request->user());

        return $this->showThread($request, $page, $conversation, false);
    }

    public function send(Request $request, string $slug)
    {
        $page = $this->messaging->open($this->page($slug));
        $this->messaging->fromVisitor($page, $request->user(), $this->body($request));

        return redirect("/pages/{$page->slug}/messages");
    }

    public function inbox(Request $request, string $slug)
    {
        $page = $this->managed($request, $slug);
        $conversations = PageConversation::where('social_page_id', $page->id)
            ->whereHas('user')->with('user')->latest('last_message_at')->paginate(20);

        return view('social-pages.messages.inbox', compact('page', 'conversations'));
    }

    public function inboxThread(Request $request, string $slug, int $conversation)
    {
        $page = $this->managed($request, $slug);

        return $this->showThread($request, $page, $this->find($page, $conversation), true);
    }

    public function reply(Request $request, string $slug, int $conversation)
    {
        $page = $this->managed($request, $slug);
        $this->messaging->fromPage($this->find($page, $conversation), $request->user(), $this->body($request));

        return redirect("/pages/{$page->slug}/inbox/{$conversation}");
    }

    private function showThread(Request $request, SocialPage $page, ?PageConversation $conversation, bool $asPage)
    {
        $messages = $conversation ? $this->messaging->messages($conversation) : collect();
        if ($conversation) {
            $this->messaging->markRead($conversation, $asPage);
        }

        // The open thread asks for just the messages every few seconds.
        if ($request->header('X-Partial')) {
            return view('social-pages.messages._bubbles', compact('page', 'messages', 'asPage'));
        }

        $blocked = !$asPage && $this->messaging->isBlocked($page, $request->user()->id);

        return view('social-pages.messages.thread', compact('page', 'conversation', 'messages', 'asPage', 'blocked'));
    }

    private function page(string $slug): SocialPage
    {
        return SocialPage::where('slug', $slug)->firstOrFail();
    }

    private function managed(Request $request, string $slug): SocialPage
    {
        $page = $this->messaging->open($this->page($slug));
        abort_unless($page->isManagedBy($request->user()), 403);

        return $page;
    }

    private function find(SocialPage $page, int $id): PageConversation
    {
        return PageConversation::where('social_page_id', $page->id)->findOrFail($id);
    }

    private function body(Request $request): string
    {
        return $request->validate(['body' => 'required|string|max:2000'])['body'];
    }
}
