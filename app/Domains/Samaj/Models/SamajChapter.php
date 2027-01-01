<?php

namespace App\Domains\Samaj\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A regional sub-chapter within a Samaj (e.g. Jhapali Samaj → Ansan chapter, Incheon
 * chapter), so members clustered by city can find and meet each other locally. Member-
 * created, like Proposals, with an admin/mod able to remove a duplicate or abusive one —
 * there's no separate moderation queue, since a chapter is just a name + member list,
 * not content that needs a review gate the way an aid-board post or resource listing does.
 */
class SamajChapter extends Model
{
    protected $fillable = ['samaj_id', 'created_by_id', 'name', 'members_count'];

    public function samaj(): BelongsTo
    {
        return $this->belongsTo(Samaj::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(SamajChapterMember::class, 'chapter_id');
    }

    public function hasMember(User $user): bool
    {
        return $this->members->contains('user_id', $user->id);
    }
}
