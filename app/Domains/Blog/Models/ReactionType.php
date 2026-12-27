<?php

namespace App\Domains\Blog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * The admin-manageable set of reactions people can leave on a post or a
 * comment (see admin/shell/menu.blade.php → Customization → Reactions).
 * `key` is what gets stored in reactions.emoji / comment_reactions.emoji.
 */
class ReactionType extends Model
{
    public const CACHE_KEY = 'reaction_types.active';

    protected $fillable = ['key', 'label_en', 'label_ne', 'emoji', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }

    /** Active reaction types, cached — used by the post/comment reaction pickers and their endpoints. */
    public static function options(): \Illuminate\Support\Collection
    {
        return Cache::remember(self::CACHE_KEY, 300, fn () => static::active()->get(['key', 'label_en', 'label_ne', 'emoji']));
    }

    public static function activeKeys(): array
    {
        return static::options()->pluck('key')->all();
    }

    public static function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::flushCache());
        static::deleted(fn () => static::flushCache());
    }
}
