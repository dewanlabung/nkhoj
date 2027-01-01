<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per (samaj, user) encodes the whole membership state machine — an open join
 * request (status=pending), a standing invite (status=invited), approved membership,
 * a declined invite/request, or a ban — rather than a separate invites table. See
 * .claude/skills/social-graph's note on Sngine's groups_members + groups_invites split
 * and its own recommendation to unify them; this is that unification.
 */
class SamajMember extends Model
{
    protected $fillable = ['samaj_id', 'user_id', 'invited_by_id', 'status', 'pinned_at', 'notification_level', 'is_buddy', 'last_buddy_assigned_at', 'buddy_met_at'];

    protected function casts(): array
    {
        return ['pinned_at' => 'datetime', 'is_buddy' => 'boolean', 'last_buddy_assigned_at' => 'datetime', 'buddy_met_at' => 'datetime'];
    }

    public static function notificationLevels(): array
    {
        return [
            'all'        => 'All posts',
            'highlights' => 'Highlights only',
            'off'        => 'Off',
        ];
    }

    public function samaj(): BelongsTo
    {
        return $this->belongsTo(Samaj::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_id');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeInvited($query)
    {
        return $query->where('status', 'invited');
    }

    public function scopePinned($query)
    {
        return $query->whereNotNull('pinned_at');
    }

    public function scopeBuddies($query)
    {
        return $query->approved()->where('is_buddy', true);
    }
}
