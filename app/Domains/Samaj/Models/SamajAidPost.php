<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Samaj's mutual-aid board: "I can help with X" (type=offer) or "I need help with Y"
 * (type=need). Lightweight by design — responding just notifies the poster (see
 * SamajAidResponse); there's no in-app messaging in NKHOJ yet, so members connect however
 * they already would once they know who responded.
 */
class SamajAidPost extends Model
{
    protected $fillable = [
        'samaj_id', 'user_id', 'type', 'title', 'body', 'status', 'resolved_at', 'escalated_at',
    ];

    protected function casts(): array
    {
        return [
            'resolved_at'  => 'datetime',
            'escalated_at' => 'datetime',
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

    public function responses(): HasMany
    {
        return $this->hasMany(SamajAidResponse::class, 'aid_post_id');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }
}
