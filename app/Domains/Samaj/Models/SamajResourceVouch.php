<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SamajResourceVouch extends Model
{
    protected $fillable = ['resource_id', 'user_id'];

    public function resource(): BelongsTo
    {
        return $this->belongsTo(SamajResource::class, 'resource_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
