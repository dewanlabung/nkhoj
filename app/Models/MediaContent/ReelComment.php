<?php

namespace App\Models\MediaContent;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

class ReelComment extends Model
{
    protected $fillable = ['reel_id', 'user_id', 'body'];

    public function user() { return $this->belongsTo(User::class); }
    public function reel() { return $this->belongsTo(Reel::class); }
}
