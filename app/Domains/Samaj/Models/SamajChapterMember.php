<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SamajChapterMember extends Model
{
    protected $fillable = ['chapter_id', 'user_id'];

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(SamajChapter::class, 'chapter_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
