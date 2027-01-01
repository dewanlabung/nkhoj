<?php

namespace App\Domains\Samaj\Models;

use App\Domains\Blog\Models\Category;
use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Samaj extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid', 'name', 'slug', 'description', 'rules', 'mission', 'goals', 'category_id', 'created_by_id',
        'privacy', 'require_post_approval', 'member_post_limit_per_day',
        'module_qna', 'module_articles', 'module_timeline', 'module_proposals', 'module_events', 'module_aid', 'module_resources', 'module_chapters',
        'cover_url', 'icon_url', 'members_count', 'posts_count', 'is_featured',
    ];

    protected function casts(): array
    {
        return [
            'require_post_approval'     => 'boolean',
            'member_post_limit_per_day' => 'integer',
            'module_qna'            => 'boolean',
            'module_articles'       => 'boolean',
            'module_timeline'       => 'boolean',
            'module_proposals'      => 'boolean',
            'module_events'         => 'boolean',
            'module_aid'            => 'boolean',
            'module_resources'      => 'boolean',
            'module_chapters'       => 'boolean',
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
        return $this->hasMany(SamajAdmin::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(SamajMember::class);
    }

    /** Approved members only, as actual User models (for member lists / mention pickers). */
    public function approvedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'samaj_members')
            ->wherePivot('status', 'approved')
            ->withTimestamps();
    }

    public function posts(): HasMany
    {
        return $this->hasMany(SamajPost::class);
    }

    public function timelineEntries(): HasMany
    {
        return $this->hasMany(SamajTimelineEntry::class);
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(SamajProposal::class);
    }

    public function aidPosts(): HasMany
    {
        return $this->hasMany(SamajAidPost::class);
    }

    public function resources(): HasMany
    {
        return $this->hasMany(SamajResource::class);
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(SamajChapter::class);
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

    /** The creator/owner can never be removed or demoted from admins — enforced here, not just in the UI. */
    public function isOwner(?User $user): bool
    {
        return $user !== null && $user->id === $this->created_by_id;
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

    /** The member row backing pin/notification-level state — admins get one too (same table, no admin-only gap). */
    public function memberRowFor(?User $user): ?SamajMember
    {
        if (!$user) {
            return null;
        }

        return $this->members->firstWhere('user_id', $user->id);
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

    /**
     * Whether an ordinary member has hit their daily post cap — admins/mods are always
     * exempt, and 0 means the Samaj's admin turned the limit off entirely.
     */
    public function memberHitDailyPostLimit(?User $user): bool
    {
        if ($this->isAdminOrMod($user) || $this->member_post_limit_per_day <= 0 || !$user) {
            return false;
        }

        $postsToday = SamajPost::where('samaj_id', $this->id)
            ->where('user_id', $user->id)
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        return $postsToday >= $this->member_post_limit_per_day;
    }

    /**
     * Chapters have no admin-moderation gate at creation (unlike the Aid board and Resource
     * directory — see SamajChapter's docblock), so this is the only thing stopping a member
     * from spamming new chapter names: at most one new chapter per member per week. Admins
     * and mods are exempt, same as the daily post limit above.
     */
    public function memberHitChapterCreationLimit(?User $user): bool
    {
        if ($this->isAdminOrMod($user) || !$user) {
            return false;
        }

        return SamajChapter::where('samaj_id', $this->id)
            ->where('created_by_id', $user->id)
            ->where('created_at', '>=', now()->subWeek())
            ->exists();
    }

    /** Admins able to approve another admin's timeline entry (everyone but its author — see SamajTimelineEntry). */
    public function adminCount(): int
    {
        return $this->admins->count();
    }
}
