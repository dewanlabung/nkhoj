<?php

namespace App\Models\MediaContent;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

class Reel extends Model
{
    protected $fillable = ['uuid', 'user_id', 'title', 'description', 'category_id', 'video_url', 'thumbnail_url', 'views_count', 'likes_count', 'comments_count', 'is_published'];

    public function user()     { return $this->belongsTo(User::class); }
    public function likes()    { return $this->hasMany(ReelLike::class); }
    public function comments() { return $this->hasMany(ReelComment::class)->latest(); }
    public function tags()     { return $this->belongsToMany(\App\Domains\Blog\Models\Tag::class, 'reel_tag'); }
    public function topic()    { return $this->belongsTo(\App\Domains\Blog\Models\Category::class, 'category_id'); }

    public function isLikedBy(User $user): bool
    {
        return $this->likes()->where('user_id', $user->id)->exists();
    }
}
