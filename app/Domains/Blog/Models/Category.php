<?php

namespace App\Domains\Blog\Models;

use App\Models\QnA\Question;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Category extends Model
{
    protected $fillable = ['parent_id', 'slug', 'name_en', 'name_ne', 'meta_title', 'sort_order', 'is_active', 'is_exclusive', 'color', 'icon'];

    protected static function booted(): void
    {
        static::saved(fn() => self::forgetMenu());
        static::deleted(fn() => self::forgetMenu());
    }

    /** All categories in menu order, cached because every page shows them. */
    public static function menu(): Collection
    {
        return Cache::remember('menu_categories', 600, fn() => static::orderBy('sort_order')->get());
    }

    public static function forgetMenu(): void
    {
        Cache::forget('menu_categories');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_exclusive' => 'boolean'];
    }

    public function posts()
    {
        return $this->hasMany(Post::class);
    }

    public function questions()
    {
        return $this->hasMany(\App\Models\QnA\Question::class);
    }

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }
}
