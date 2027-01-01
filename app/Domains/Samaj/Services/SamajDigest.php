<?php

namespace App\Domains\Samaj\Services;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajPost;
use App\Domains\Samaj\Models\SamajProposal;
use App\Domains\Samaj\Models\SamajTimelineEntry;
use App\Jobs\CreateNotification;

/**
 * Weekly "what happened in your Samaj" notification — new posts, open proposals, and
 * upcoming timeline entries (meetings/events with a future occurred_on; see
 * SamajTimelineEntry's docblock — it's a history log, but dates aren't restricted to the
 * past, so an admin can log a scheduled meeting ahead of time). Respects each member's own
 * per-Samaj notification_level (see SamajMember): 'off' gets nothing; 'highlights' only
 * gets a digest when there's an open proposal or an upcoming entry, not for routine new
 * posts alone; 'all' gets it whenever there's anything to report.
 */
class SamajDigest
{
    public function send(): int
    {
        $sent = 0;
        $since = now()->subWeek();

        Samaj::with(['members' => fn ($q) => $q->where('status', 'approved')])
            ->chunkById(100, function ($samajs) use (&$sent, $since) {
                foreach ($samajs as $samaj) {
                    $sent += $this->sendForSamaj($samaj, $since);
                }
            });

        $sent += $this->sendRecurrenceReminders();

        return $sent;
    }

    /**
     * A proposal marked "recurs weekly/monthly" doesn't auto-clone itself once it closes —
     * its wording (e.g. "approve next month's meeting date") would be stale and wrong until
     * someone edits it anyway. Instead, once it closes, its admins get a one-time reminder
     * to duplicate it (see the "Duplicate as a new proposal" button) and set a fresh
     * deadline; recurrence_reminded_at makes this fire once per proposal, not every week.
     */
    private function sendRecurrenceReminders(): int
    {
        $sent = 0;

        SamajProposal::with('samaj.admins')
            ->where('status', '!=', 'open')
            ->whereNotNull('recurs')
            ->whereNull('recurrence_reminded_at')
            ->chunkById(100, function ($proposals) use (&$sent) {
                foreach ($proposals as $proposal) {
                    $samaj = $proposal->samaj;
                    if (!$samaj) {
                        continue;
                    }

                    foreach ($samaj->admins as $admin) {
                        CreateNotification::dispatch($admin->user_id, 'samaj_digest', [
                            'title'   => 'Recurring proposal needs a successor',
                            'message' => "\"{$proposal->title}\" in {$samaj->name} closed and recurs {$proposal->recurs} — duplicate it with a fresh deadline.",
                            'url'     => "/samaj/{$samaj->slug}",
                        ]);
                        $sent++;
                    }

                    $proposal->update(['recurrence_reminded_at' => now()]);
                }
            });

        return $sent;
    }

    private function sendForSamaj(Samaj $samaj, \Illuminate\Support\Carbon $since): int
    {
        $newPosts = SamajPost::where('samaj_id', $samaj->id)
            ->where('status', 'published')
            ->where('created_at', '>=', $since)
            ->count();

        $openProposals = SamajProposal::where('samaj_id', $samaj->id)
            ->where('status', 'open')
            ->get(['id', 'title', 'voting_deadline']);

        $upcomingEntries = SamajTimelineEntry::where('samaj_id', $samaj->id)
            ->visible()
            ->whereBetween('occurred_on', [now()->toDateString(), now()->addDays(30)->toDateString()])
            ->orderBy('occurred_on')
            ->get(['id', 'title', 'occurred_on']);

        $hasHighlights = $openProposals->isNotEmpty() || $upcomingEntries->isNotEmpty();

        if (!$hasHighlights && $newPosts === 0) {
            return 0;
        }

        $message = $this->summarize($samaj, $newPosts, $openProposals, $upcomingEntries);
        $sent = 0;

        foreach ($samaj->members as $member) {
            if ($member->notification_level === 'off') {
                continue;
            }
            if ($member->notification_level === 'highlights' && !$hasHighlights) {
                continue;
            }

            CreateNotification::dispatch($member->user_id, 'samaj_digest', [
                'title'   => 'This week in ' . $samaj->name,
                'message' => $message,
                'url'     => "/samaj/{$samaj->slug}",
            ]);
            $sent++;
        }

        return $sent;
    }

    private function summarize(Samaj $samaj, int $newPosts, $openProposals, $upcomingEntries): string
    {
        $parts = [];
        if ($newPosts > 0) {
            $parts[] = $newPosts === 1 ? '1 new post' : "{$newPosts} new posts";
        }
        if ($openProposals->isNotEmpty()) {
            $parts[] = $openProposals->count() === 1 ? '1 open proposal' : $openProposals->count() . ' open proposals';
        }
        if ($upcomingEntries->isNotEmpty()) {
            $parts[] = $upcomingEntries->count() === 1 ? '1 upcoming event' : $upcomingEntries->count() . ' upcoming events';
        }

        return "{$samaj->name}: " . implode(', ', $parts) . ' this week.';
    }
}
