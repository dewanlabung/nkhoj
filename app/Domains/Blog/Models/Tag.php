<?php

namespace App\Domains\Blog\Models;

use App\Models\QnA\Question;
use Illuminate\Database\Eloquent\Model;

class Tag extends Model
{
    protected $fillable = ['slug', 'name_en', 'name_ne'];

    protected $appends = ['name'];

    public function getNameAttribute(): string
    {
        return $this->name_en ?? $this->slug;
    }

    public function posts()
    {
        return $this->belongsToMany(Post::class);
    }

    public function questions()
    {
        return $this->belongsToMany(\App\Models\QnA\Question::class, 'question_tag');
    }

    public function events()
    {
        return $this->belongsToMany(\App\Domains\Events\Models\Event::class, 'event_tag');
    }

    public function reels()
    {
        return $this->belongsToMany(\App\Models\MediaContent\Reel::class, 'reel_tag');
    }

    public function recipes()
    {
        return $this->belongsToMany(\App\Domains\Recipes\Models\Recipe::class, 'recipe_tag');
    }
}
