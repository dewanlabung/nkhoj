<?php

namespace App\Models\UserEngagement;

use Illuminate\Database\Eloquent\Model;

/**
 * Stored one-directional — only the blocker's row exists — but read as mutual
 * everywhere visibility is checked. Always go through User::hasBlockRelationshipWith()
 * rather than querying this table directly, so the symmetric read rule can't drift.
 */
class Block extends Model
{
    public $timestamps = false;
    protected $fillable = ['blocker_id', 'blocked_id'];
    protected $attributes = ['created_at' => null];

    protected static function booted(): void
    {
        static::creating(fn (self $block) => $block->created_at ??= now());
    }

    public function blocker()
    {
        return $this->belongsTo(User::class, 'blocker_id');
    }

    public function blocked()
    {
        return $this->belongsTo(User::class, 'blocked_id');
    }
}
