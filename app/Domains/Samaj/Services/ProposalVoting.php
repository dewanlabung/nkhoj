<?php

namespace App\Domains\Samaj\Services;

use App\Domains\Samaj\Models\SamajProposal;

/**
 * The single place the proposal pass/fail rule lives (see SamajProposal's docblock):
 * passes if yes > no among cast yes/no votes; abstains are recorded but don't count
 * toward either side of that comparison. Used by the vote/close actions in
 * SamajController and by the scheduled command that closes overdue proposals, so the
 * rule can never drift out of sync between the two call sites.
 */
class ProposalVoting
{
    public static function retally(SamajProposal $proposal): void
    {
        $proposal->update([
            'yes_count'     => $proposal->votes()->where('choice', 'yes')->count(),
            'no_count'      => $proposal->votes()->where('choice', 'no')->count(),
            'abstain_count' => $proposal->votes()->where('choice', 'abstain')->count(),
        ]);
    }

    public static function decide(SamajProposal $proposal): void
    {
        self::retally($proposal);
        $proposal->refresh();

        $proposal->update([
            'status'     => $proposal->yes_count > $proposal->no_count ? 'passed' : 'failed',
            'decided_at' => now(),
        ]);
    }

    /** Closes every still-open proposal whose voting_deadline has passed. Returns how many were closed. */
    public static function closeExpired(): int
    {
        $expired = SamajProposal::where('status', 'open')->where('voting_deadline', '<=', now())->get();

        foreach ($expired as $proposal) {
            self::decide($proposal);
        }

        return $expired->count();
    }
}
