<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The Samaj's record of its own history — when it formed, milestones, meetings and their
 * results, announcements. Governance rule (chosen deliberately, enforced only here):
 * a second admin (not the entry's own author) must approve it before it's part of the
 * record, so one admin can't unilaterally rewrite group history. A brand-new Samaj with
 * only one admin would otherwise be permanently deadlocked, so the sole admin's own entry
 * auto-publishes — see Samaj::adminCount() and SamajController::approveTimelineEntry().
 */
class SamajTimelineEntry extends Model
{
    protected $fillable = ['samaj_id', 'created_by_id', 'type', 'title', 'body', 'occurred_on', 'status', 'approved_by_id', 'approved_at'];

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'approved_at' => 'datetime',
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

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function scopeVisible($query)
    {
        return $query->where('status', 'approved');
    }
}
