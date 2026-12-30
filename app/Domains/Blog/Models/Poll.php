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
        return $viewer?->role === 'admin' || \App\Core\Services\AudienceVisibility::canView((string) $this->audience, (int) $this->author_id, $viewer);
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
