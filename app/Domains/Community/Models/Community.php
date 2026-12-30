<?php

namespace App\Domains\Community\Models;

use App\Domains\Blog\Models\Category;
use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Community extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid', 'name', 'slug', 'description', 'category_id', 'created_by_id',
        'privacy', 'require_post_approval', 'cover_url', 'icon_url',
        'members_count', 'posts_count', 'is_featured',
    ];

    protected function casts(): array
    {
        return [
            'require_post_approval' => 'boolean',
            'is_featured'           => 'boolean',
        ];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function admins(): HasMany
    {
        return $this->hasMany(CommunityAdmin::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(CommunityMember::class);
    }

    /** Approved members only, as actual User models (for member lists / mention pickers). */
    public function approvedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'community_members')
            ->wherePivot('status', 'approved')
            ->withTimestamps();
    }

    public function posts(): HasMany
    {
        return $this->hasMany(CommunityPost::class);
    }

    public function scopeVisibleTo($query, ?User $viewer)
    {
        if ($viewer === null) {
            return $query->where('privacy', 'public');
        }

        $viewerId = $viewer->id;

        return $query->where(function ($q) use ($viewerId) {
            $q->where('privacy', 'public')
              ->orWhereHas('members', fn ($m) => $m->where('user_id', $viewerId)->where('status', 'approved'))
              ->orWhereHas('admins', fn ($a) => $a->where('user_id', $viewerId));
        });
    }

    public function adminRoleFor(?User $user): ?string
    {
        if (!$user) {
            return null;
        }

        return $this->admins->firstWhere('user_id', $user->id)?->role;
    }

    public function isAdminOrMod(?User $user): bool
    {
        return $this->adminRoleFor($user) !== null;
    }

    public function membershipStatusFor(?User $user): ?string
    {
        if (!$user) {
            return null;
        }

        if ($this->isAdminOrMod($user)) {
            return 'approved';
        }

        return $this->members->firstWhere('user_id', $user->id)?->status;
    }

    /** Whether $user is allowed to read posts/members (public, or an approved member/admin). */
    public function isVisibleTo(?User $user): bool
    {
        if ($this->privacy === 'public') {
            return true;
        }

        return $this->membershipStatusFor($user) === 'approved';
    }

    public function canPost(?User $user): bool
    {
        return $this->membershipStatusFor($user) === 'approved';
    }
}
