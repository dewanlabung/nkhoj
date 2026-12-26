<?php

namespace App\Domains\Blog\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

class PostRecipeRating extends Model
{
    protected $fillable = ['post_id', 'user_id', 'rating', 'review'];

    public function post()
    {
        return $this->belongsTo(Post::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
