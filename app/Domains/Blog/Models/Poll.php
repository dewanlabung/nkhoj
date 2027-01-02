<?php

namespace App\Domains\Blog\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

class Poll extends Model
{
    protected $fillable = ['post_id', 'category_id', 'author_id', 'question', 'allow_multiple', 'expires_at', 'audience'];
    protected $attributes = ['audience' => 'public'];
    protected $casts = ['allow_multiple' => 'boolean', 'expires_at' => 'datetime'];

    public function options() { return $this->hasMany(PollOption::class); }
    public function votes()   { return $this->hasMany(PollVote::class); }
    public function post()    { return $this->belongsTo(Post::class); }
    public function author()  { return $this->belongsTo(User::class, 'author_id'); }
    public function topic()   { return $this->belongsTo(Category::class, 'category_id'); }

    public function canBeSeenBy(?User $viewer): bool
    {
        if ($viewer?->role === 'admin') {
            return true;
        }

        if (!\App\Core\Services\AudienceVisibility::canView((string) $this->audience, (int) $this->author_id, $viewer)) {
            return false;
        }

        // Same account-level privacy gate as Post::isVisibleTo: a private account's
        // public-audience poll still needs an approved follower (or the author).
        // Friends/only_me audiences already imply at least as strict a check.
        if ($this->audience === \App\Core\Services\AudienceVisibility::PUBLIC_
            && (!$viewer || $viewer->id !== $this->author_id)
            && $this->author && $this->author->is_private
            && !($viewer && $viewer->following()->where('following_id', $this->author_id)->exists())
        ) {
            return false;
        }

        return true;
    }

    public function canBeManagedBy(?User $viewer): bool
    {
        return $viewer !== null && ($viewer->role === 'admin' || $viewer->id === $this->author_id);
    }

    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    public function totalVotes(): int
    {
        return $this->options->sum('votes_count');
    }
}
