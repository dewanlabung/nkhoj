<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A proposal approved members vote on. Governance rule (documented once, here): one vote
 * per approved member; at the deadline the proposal passes if yes > no among cast yes/no
 * votes (abstain doesn't count toward either side of that comparison, but is recorded and
 * shown) — see SamajController::tallyProposal() for the single place this is computed.
 */
class SamajProposal extends Model
{
    protected $fillable = [
        'samaj_id', 'created_by_id', 'title', 'body', 'voting_deadline',
        'status', 'yes_count', 'no_count', 'abstain_count', 'decided_at',
        'recurs', 'recurrence_reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'voting_deadline'         => 'datetime',
            'decided_at'              => 'datetime',
            'recurrence_reminded_at'  => 'datetime',
        ];
    }

    public function samaj(): BelongsTo
    {
        return $this->belongsTo(Samaj::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(SamajVote::class);
    }

    public function voteBy(?User $user): ?SamajVote
    {
        if (!$user) {
            return null;
        }

        return $this->votes->firstWhere('user_id', $user->id);
    }

    public function isPastDeadline(): bool
    {
        return $this->voting_deadline->isPast();
    }
}
