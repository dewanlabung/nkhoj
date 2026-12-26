<?php

namespace App\Models\Core;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

class BadgeLog extends Model
{
    protected $table = 'badge_logs';
    protected $guarded = ['id'];

    public function user()  { return $this->belongsTo(User::class); }
    public function badge() { return $this->belongsTo(Badge::class); }

    const UPDATED_AT = null;
}
