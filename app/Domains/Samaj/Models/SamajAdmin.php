<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SamajAdmin extends Model
{
    protected $fillable = ['samaj_id', 'user_id', 'role'];

    public function samaj(): BelongsTo
    {
        return $this->belongsTo(Samaj::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
