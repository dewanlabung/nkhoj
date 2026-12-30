<?php

namespace Tests\Feature;

use App\Models\MediaContent\Poll;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class PollVoteTest extends TestCase
{
    use DatabaseTransactions;

    private function poll(): Poll
    {
        $author = User::forceCreate(['uuid' => Str::uuid(), 'name' => 'P', 'username' => 'p' . Str::random(8),
            'email' => Str::random(10) . '@example.com', 'password' => bcrypt('secret-pass-123'), 'role' => 'admin', 'email_verified_at' => now()]);
        $poll = Poll::create(['author_id' => $author->id, 'question' => 'Q ' . Str::random(5)]);
        $poll->options()->create(['text' => 'A', 'votes_count' => 0]);
        $poll->options()->create(['text' => 'B', 'votes_count' => 0]);

        return $poll;
    }

    public function test_each_visitor_can_vote_once_and_others_are_not_blocked(): void
    {
        $poll = $this->poll();
        $option = $poll->options()->value('id');

        $this->postJson("/polls/{$poll->id}/vote", ['option_id' => $option])->assertOk();
        // Each request in a test starts a new session, so this is a different visitor.
        $this->flushSession();
        $this->app['session']->setId(Str::random(40));
        $this->postJson("/polls/{$poll->id}/vote", ['option_id' => $option])->assertOk()->assertJsonPath('total', 2);
    }

    public function test_an_answer_from_another_poll_is_refused(): void
    {
        $poll = $this->poll();
        $other = $this->poll()->options()->value('id');

        $this->postJson("/polls/{$poll->id}/vote", ['option_id' => $other])->assertStatus(422);
    }
}
