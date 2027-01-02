<?php

namespace App\Domains\Pages\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NavigationItem extends Model
{
    protected $fillable = [
        'label', 'url', 'type', 'target_id', 'language',
        'sort_order', 'is_active', 'parent_id', 'open_in',
    ];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn() => self::forgetMenu());
        static::deleted(fn() => self::forgetMenu());
    }

    /** Top-level English menu with children, cached because every page shows it. */
    public static function menu(): Collection
    {
        return Cache::remember('menu_navigation', 600, fn() => static::where('is_active', true)
            ->whereNull('parent_id')
            ->where('language', 'en')
            ->orderBy('sort_order')
            ->with(['children' => fn($q) => $q->where('is_active', true)])
            ->get());
    }

    public static function forgetMenu(): void
    {
        Cache::forget('menu_navigation');
    }

    public function children(): HasMany
    {
        return $this->hasMany(NavigationItem::class, 'parent_id')->orderBy('sort_order');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(NavigationItem::class, 'parent_id');
    }

    public function resolvedUrl(): string
    {
        if ($this->type === 'home') return '/';
        if ($this->type === 'custom' || $this->url) {
            return $this->url ?? '#';
        }
        if ($this->type === 'category' && $this->target_id) {
            $cat = \App\Models\Blog\Category::find($this->target_id);
            return $cat ? "/category/{$cat->slug}" : '#';
        }
        if ($this->type === 'page' && $this->target_id) {
            $page = \App\Models\SocialPages\Page::find($this->target_id);
            return $page ? "/pages/{$page->slug}" : '#';
        }
        if ($this->type === 'tag' && $this->target_id) {
            $tag = \App\Models\Blog\Tag::find($this->target_id);
            return $tag ? "/tag/{$tag->slug}" : '#';
        }
        return '#';
    }
}
