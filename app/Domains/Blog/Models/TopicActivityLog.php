<?php

namespace App\Domains\Blog\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

class TopicActivityLog extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['post_id', 'previous_category_id', 'new_category_id', 'source', 'causer_id'];

    public function post()
    {
        return $this->belongsTo(Post::class);
    }

    public function previousTopic()
    {
        return $this->belongsTo(Category::class, 'previous_category_id');
    }

    public function newTopic()
    {
        return $this->belongsTo(Category::class, 'new_category_id');
    }

    public function causer()
    {
        return $this->belongsTo(User::class, 'causer_id');
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            'bulk_move' => 'Bulk Move',
            'rule'      => 'Rule',
            'composer'  => 'Composer',
            default     => 'Manual',
        };
    }

    public static function record(int $postId, ?int $previousTopicId, ?int $newTopicId, string $source, ?int $causerId = null): void
    {
        static::create([
            'post_id'              => $postId,
            'previous_category_id' => $previousTopicId,
            'new_category_id'      => $newTopicId,
            'source'               => $source,
            'causer_id'            => $causerId,
        ]);
    }
}
