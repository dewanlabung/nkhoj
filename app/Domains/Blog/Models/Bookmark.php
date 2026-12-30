<?php

namespace App\Domains\Blog\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

class Bookmark extends Model
{
    protected $fillable = ['user_id', 'bookmarkable_type', 'bookmarkable_id', 'collection', 'collection_id'];

    /**
     * Saved rows name the same model in several ways (the old App\Models\X name, the shim, the domain class),
     * so every lookup has to accept all of them.
     */
    public static function typesFor(string $class): array
    {
        $families = [
            [Post::class, \App\Models\Blog\Post::class, 'App\\Models\\Post'],
            [Poll::class, \App\Models\MediaContent\Poll::class],
            [\App\Domains\Recipes\Models\Recipe::class, 'App\\Models\\Recipe'],
            [\App\Domains\Events\Models\Event::class, \App\Models\MediaContent\Event::class],
            [\App\Domains\QnA\Models\Question::class, \App\Models\QnA\Question::class, 'App\\Models\\Question'],
            [\App\Models\SocialPages\SocialPage::class, 'App\\Models\\SocialPage'],
        ];
        foreach ($families as $family) {
            if (in_array($class, $family, true)) {
                return $family;
            }
        }

        return [$class];
    }

    public function bookmarkable()
    {
        return $this->morphTo();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
