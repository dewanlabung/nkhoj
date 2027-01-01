<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SamajPostLike extends Model
{
    protected $fillable = ['samaj_post_id', 'user_id'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(SamajPost::class, 'samaj_post_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
