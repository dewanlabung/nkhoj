<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SamajAidResponse extends Model
{
    protected $fillable = ['aid_post_id', 'user_id', 'message'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(SamajAidPost::class, 'aid_post_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
