<?php

namespace App\Domains\Recipes\Models;

use App\Domains\Blog\Models\Bookmark;
use App\Domains\Blog\Models\Category;
use App\Models\UserEngagement\User;
use App\Traits\GetsAutoThumbnail;
use Illuminate\Database\Eloquent\Model;

class Recipe extends Model
{
    use GetsAutoThumbnail;

    public function autoThumbnailField(): string { return 'thumbnail_url'; }
    public function autoThumbnailTopicName(): ?string { return $this->topic?->name_en; }
    public function autoThumbnailAccentColor(): ?string { return $this->topic?->color; }

    protected $fillable = [
        'uuid', 'user_id', 'title', 'slug', 'description', 'body', 'notes', 'category_id',
        'ai_recipe_topic_id', 'cuisine_type', 'meal_type', 'difficulty', 'prep_time', 'cook_time', 'servings',
        'ingredients', 'thumbnail_url', 'is_published', 'is_featured',
        'rating_avg', 'ratings_count',
    ];

    protected $casts = [
        'ingredients'  => 'array',
        'is_published' => 'boolean',
        'is_featured'  => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tags()
    {
        return $this->belongsToMany(\App\Domains\Blog\Models\Tag::class, 'recipe_tag');
    }

    /** The site-wide Topic this recipe is filed under. */
    public function topic()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /** The AI recipe topic this draft was generated from, if any — null for human-authored recipes. */
    public function aiRecipeTopic()
    {
        return $this->belongsTo(\App\Domains\Recipes\Models\AiRecipeTopic::class);
    }

    public function ratings()
    {
        return $this->hasMany(RecipeRating::class);
    }

    public function likes()
    {
        return $this->hasMany(RecipeLike::class);
    }

    public function bookmarks()
    {
        return $this->morphMany(Bookmark::class, 'bookmarkable');
    }

    public function isLikedBy(?User $user): bool
    {
        return $user && $this->likes()->where('user_id', $user->id)->exists();
    }

    public function customFieldValues()
    {
        return $this->morphMany(\App\Domains\Admin\Models\CustomFieldValue::class, 'valuable');
    }

    /** This recipe's saved custom field values, keyed by custom_field_id. */
    public function customFieldValueMap(): array
    {
        return $this->customFieldValues()->pluck('value', 'custom_field_id')->all();
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    public function getDifficultyColorAttribute(): string
    {
        return match ($this->difficulty) {
            'easy'   => 'bg-green-100 text-green-700',
            'medium' => 'bg-amber-100 text-amber-700',
            'hard'   => 'bg-red-100 text-red-700',
            default  => 'bg-gray-100 text-gray-600',
        };
    }
}
