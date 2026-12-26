<?php

namespace App\Models\Core;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

class BadgeRequest extends Model
{
    protected $table = 'badge_requests';
    protected $guarded = ['id'];

    public function user()  { return $this->belongsTo(User::class); }
    public function badge() { return $this->belongsTo(Badge::class); }

    protected $casts = ['files' => 'array', 'decided_at' => 'datetime'];
}
