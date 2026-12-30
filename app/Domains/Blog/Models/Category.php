<?php

namespace App\Domains\Blog\Models;

use App\Models\QnA\Question;
use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * A Topic a member can pick when posting, follow, mute and browse on its own
 * page. The underlying table is still "categories" (every post keeps its
 * category_id), so this one model serves both the legacy Category call sites
 * and the newer Topics admin/front-end.
 */
class Category extends Model
{
    protected $fillable = [
        'parent_id', 'slug', 'name_en', 'name_ne', 'description', 'meta_title',
        'sort_order', 'is_active', 'is_exclusive', 'is_featured', 'color', 'icon',
        'cover_image', 'who_can_post', 'allowed_post_types', 'posts_need_approval',
    ];

    const WHO_CAN_POST = [
        'everyone' => 'Everyone',
        'authors'  => 'Authors & Staff',
        'pro'      => 'Pro Members & Staff',
        'staff'    => 'Admins & Editors',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => self::forgetMenu());
        static::deleted(fn () => self::forgetMenu());
    }

    /** All topics in menu order, cached because every page shows them. */
    public static function menu(): Collection
    {
        return Cache::remember('menu_categories', 600, fn () => static::orderBy('sort_order')->get());
    }

    /**
     * Topic pills for the homepage's Category Tabs row. $sortMode 'trending' re-ranks
     * the same followed+featured set by recent content activity (the same algorithm
     * the Category Grid widget uses for its own "Trending" sort mode), instead of the
     * default manual order (followed topics first, then featured, by sort_order).
     */
    public static function topicBar(?User $user, int $limit = 8, string $sortMode = 'manual'): Collection
    {
        $enabled = static::enabled()->orderBy('sort_order')->get();

        $followedIds = $user
            ? DB::table('topic_follows')->where('user_id', $user->id)->pluck('category_id')->all()
            : [];

        $followed = $enabled->whereIn('id', $followedIds);
        $featured = $enabled->where('is_featured', true);
        $tabs = $followed->merge($featured)->unique('id')->values();

        if ($sortMode === 'trending') {
            $scores = \App\Models\Core\Widget::topicTrendingScores();
            $tabs = $tabs->sortByDesc(fn ($t) => $scores[$t->id] ?? 0)->values();
        }

        return $tabs->take(max(1, $limit))->values();
    }

    public static function forgetMenu(): void
    {
        Cache::forget('menu_categories');
    }

    protected function casts(): array
    {
        return [
            'is_active'           => 'boolean',
            'is_exclusive'        => 'boolean',
            'is_featured'         => 'boolean',
            'allowed_post_types'  => 'array',
            'posts_need_approval' => 'boolean',
        ];
    }

    public function posts()
    {
        return $this->hasMany(Post::class);
    }

    public function questions()
    {
        return $this->hasMany(\App\Models\QnA\Question::class);
    }

    public function events()
    {
        return $this->hasMany(\App\Domains\Events\Models\Event::class);
    }

    public function reels()
    {
        return $this->hasMany(\App\Models\MediaContent\Reel::class);
    }

    public function recipes()
    {
        return $this->hasMany(\App\Domains\Recipes\Models\Recipe::class);
    }

    public function polls()
    {
        return $this->hasMany(Poll::class);
    }

    public function communities()
    {
        return $this->hasMany(\App\Domains\Community\Models\Community::class);
    }

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('sort_order');
    }

    public function rules()
    {
        return $this->hasMany(TopicRule::class, 'category_id');
    }

    public function activityLogs()
    {
        return $this->hasMany(TopicActivityLog::class, 'new_category_id');
    }

    public function followers()
    {
        return $this->belongsToMany(User::class, 'topic_follows', 'category_id', 'user_id')->withPivot('created_at');
    }

    public function mutedBy()
    {
        return $this->belongsToMany(User::class, 'topic_mutes', 'category_id', 'user_id');
    }

    public function scopeEnabled($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeRoots($query)
    {
        return $query->whereNull('parent_id');
    }

    public function displayName(): string
    {
        return $this->name_ne ?: $this->name_en;
    }

    public function isFollowedBy(?int $userId): bool
    {
        return $userId && $this->followers()->where('user_id', $userId)->exists();
    }

    public function isMutedBy(?int $userId): bool
    {
        return $userId && $this->mutedBy()->where('user_id', $userId)->exists();
    }

    public function whoCanPostLabel(): string
    {
        return self::WHO_CAN_POST[$this->who_can_post] ?? 'Everyone';
    }

    /** Can the given user choose this topic when posting? Staff can always use any topic. */
    public function canBePostedToBy(?User $user): bool
    {
        if (!$user) return false;
        if ($user->isMod()) return true;

        return match ($this->who_can_post) {
            'staff'   => false,
            'authors' => $user->role === 'reporter',
            'pro'     => method_exists($user, 'hasPro') && $user->hasPro(),
            default   => true,
        };
    }

    /** Null/empty means every post type is allowed. */
    public function allowsPostType(?string $format): bool
    {
        $allowed = $this->allowed_post_types ?? [];
        return empty($allowed) || !$format || in_array($format, $allowed, true);
    }
}
