<?php

namespace App\Domains\Notification\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $fillable = ['user_id', 'type', 'data', 'read_at'];
    protected $casts = ['data' => 'array', 'read_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{0: string, 1: string} the sentence to show and the page it opens */
    public function summary(): array
    {
        $data = $this->data ?? [];
        $who = fn (string $key) => $data[$key] ?? 'Someone';

        $text = match ($this->type) {
            'comment'  => $who('commenter') . ' commented on "' . ($data['post_title'] ?? 'your post') . '"',
            'follow'   => $who('follower') . ' followed you',
            'new_post' => $who('author_name') . ' published "' . ($data['post_title'] ?? 'a new post') . '"',
            'reaction' => 'Someone reacted to your post',
            default    => $data['message'] ?? $data['title'] ?? 'New notification',
        };
        $url = match ($this->type) {
            'comment', 'new_post', 'reaction' => isset($data['post_slug']) ? '/posts/' . $data['post_slug'] : '/notifications',
            'follow' => isset($data['username']) ? '/profile/' . $data['username'] : '/notifications',
            default  => $data['url'] ?? '/notifications',
        };

        return [$text, $url];
    }

    public function isUnread(): bool
    {
        return is_null($this->read_at);
    }
}
