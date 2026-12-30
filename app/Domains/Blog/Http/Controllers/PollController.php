<?php

namespace App\Domains\Blog\Http\Controllers;

use App\Core\Services\AudienceVisibility;
use App\Domains\Blog\Models\Poll;
use App\Http\Controllers\Controller;
use App\Models\MediaContent\PollOption;
use App\Models\MediaContent\PollVote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PollController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $polls = Poll::with('options', 'author', 'topic')
            ->where(fn ($w) => $w->where('audience', AudienceVisibility::PUBLIC_)->when($user, fn ($q) => $q->orWhere('author_id', $user->id)))
            ->latest()->paginate(12);

        return view('polls.index', compact('polls'));
    }

    public function show(int $pollId)
    {
        return view('polls.show', ['poll' => $this->visible($pollId)]);
    }

    public function vote(Request $request, int $pollId)
    {
        $poll = $this->visible($pollId);

        if ($poll->isExpired()) {
            return $this->refuse($request, 'Poll has expired.');
        }

        $data = $request->validate([
            'option_id' => ['required', 'integer', Rule::exists('poll_options', 'id')->where('poll_id', $poll->id)],
        ]);

        $sessionKey = $request->session()->getId();
        $userId     = auth()->id();

        $existing = PollVote::where('poll_id', $pollId)
            ->where(function ($q) use ($userId, $sessionKey) {
                $q->where('session_key', $sessionKey);
                // A visitor has no user id; matching on "no user" would count every other visitor's vote.
                if ($userId) {
                    $q->orWhere('user_id', $userId);
                }
            })->exists();

        if ($existing) {
            // Sends the counts too, so a reader who voted earlier sees them instead of the form.
            return $this->refuse($request, 'Already voted.', $this->tally($poll) + ['voted' => true]);
        }

        PollVote::create([
            'poll_id'        => $pollId,
            'poll_option_id' => $data['option_id'],
            'user_id'        => $userId,
            'session_key'    => $sessionKey,
        ]);
        PollOption::where('id', $data['option_id'])->increment('votes_count');
        Cache::forget('widget_voting_poll');

        if (!$request->expectsJson()) {
            return back()->with('success', 'Your vote is counted.');
        }

        return response()->json($this->tally($poll->load('options')) + ['voted' => true]);
    }

    public function results(int $pollId)
    {
        return response()->json($this->tally($this->visible($pollId)));
    }

    public function edit(int $pollId)
    {
        return view('polls.edit', ['poll' => $this->managed($pollId)]);
    }

    public function update(Request $request, int $pollId)
    {
        $poll = $this->managed($pollId);
        $data = $request->validate([
            'question'      => 'required|string|max:255',
            'audience'      => ['required', Rule::in(AudienceVisibility::OPTIONS)],
            'expires_at'    => 'nullable|date',
            'options'       => 'nullable|array|max:20',
            'options.*'     => 'nullable|string|max:200',
            'new_options'   => 'nullable|array|max:20',
            'new_options.*' => 'nullable|string|max:200',
        ]);

        $kept = collect($data['options'] ?? [])->map(fn ($t) => trim((string) $t))->filter();
        $new = collect($data['new_options'] ?? [])->map(fn ($t) => trim((string) $t))->filter();
        $kept = $kept->only($poll->options->pluck('id')->all());
        if ($kept->count() + $new->count() < 2) {
            return back()->withInput()->withErrors(['options' => 'A poll needs at least two answers.']);
        }

        DB::transaction(function () use ($poll, $data, $kept, $new) {
            $poll->update(['question' => $data['question'], 'audience' => $data['audience'], 'expires_at' => $data['expires_at'] ?? null]);
            // Clearing an answer's text removes it, and its votes with it.
            $poll->options()->whereNotIn('id', $kept->keys())->delete();
            foreach ($kept as $id => $text) {
                $poll->options()->whereKey($id)->update(['text' => $text]);
            }
            foreach ($new as $text) {
                $poll->options()->create(['text' => $text, 'votes_count' => 0]);
            }
        });
        Cache::forget('widget_voting_poll');
        // Answers can change without the poll row changing, which alone would leave cached guest pages stale.
        \App\Support\PageCache::flush();

        return redirect("/polls/{$poll->id}")->with('success', 'Poll saved.');
    }

    public function privacy(Request $request, int $pollId)
    {
        $poll = $this->managed($pollId);
        $poll->update($request->validate(['audience' => ['required', Rule::in(AudienceVisibility::OPTIONS)]]));
        Cache::forget('widget_voting_poll');

        return back()->with('success', 'Privacy updated.');
    }

    public function destroy(int $pollId)
    {
        $this->managed($pollId)->delete();
        Cache::forget('widget_voting_poll');

        return redirect('/polls')->with('success', 'Poll deleted.');
    }

    /** A poll the viewer may not see is reported as missing, so its existence is not revealed. */
    private function visible(int $id): Poll
    {
        $poll = Poll::with('options', 'author', 'topic')->findOrFail($id);
        abort_unless($poll->canBeSeenBy(auth()->user()), 404);

        return $poll;
    }

    private function managed(int $id): Poll
    {
        $poll = $this->visible($id);
        abort_unless($poll->canBeManagedBy(auth()->user()), 403);

        return $poll;
    }

    private function refuse(Request $request, string $message, array $extra = [])
    {
        return $request->expectsJson() ? response()->json(['error' => $message] + $extra, 422) : back()->with('error', $message);
    }

    private function tally(Poll $poll): array
    {
        $total = $poll->options->sum('votes_count');

        return ['total' => $total, 'results' => $poll->options->map(fn ($o) => [
            'id' => $o->id, 'text' => $o->text, 'votes' => $o->votes_count,
            'percent' => $total > 0 ? round($o->votes_count / $total * 100) : 0,
        ])->values()];
    }
}
