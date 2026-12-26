<?php

namespace App\Models\Core;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

class UserBadge extends Model
{
    protected $table = 'user_badges';
    protected $guarded = ['id'];

    public function user()  { return $this->belongsTo(User::class); }
    public function badge() { return $this->belongsTo(Badge::class); }

    protected $casts = ['is_hidden' => 'boolean', 'expires_at' => 'datetime', 'reminded_at' => 'datetime'];

    public function scopeCurrent($query)
    {
        return $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
