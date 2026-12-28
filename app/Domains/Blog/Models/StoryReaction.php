<?php

namespace App\Domains\Blog\Models;

use Illuminate\Database\Eloquent\Model;

class StoryReaction extends Model
{
    public $timestamps = false;
    protected $fillable = ['story_id', 'user_id', 'session_key', 'emoji'];
    protected $casts = ['created_at' => 'datetime'];

    public function story()
    {
        return $this->belongsTo(Story::class);
    }
}
