<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SamajPost extends Model
{
    use SoftDeletes;

    protected $fillable = ['uuid', 'samaj_id', 'user_id', 'body', 'status'];

    protected function casts(): array
    {
        return ['is_spam_hidden' => 'boolean'];
    }

    public function samaj(): BelongsTo
    {
        return $this->belongsTo(Samaj::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(SamajPostComment::class);
    }

    public function likes(): HasMany
    {
        return $this->hasMany(SamajPostLike::class);
    }

    public function isLikedBy(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $this->likes()->where('user_id', $user->id)->exists();
    }

    public function scopeVisible($query)
    {
        return $query->where('status', 'published')->where('is_spam_hidden', false);
    }
}
