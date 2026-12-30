<?php

namespace App\Domains\Notification\Services;

use App\Domains\Blog\Models\Post;
use App\Domains\Notification\Models\Notification;
use App\Models\UserEngagement\DirectMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Turns things that happen on the site into phone and desktop alerts. */
class PushTriggers
{
    public function __construct(private PushQueue $queue) {}

    public function saved(Model $model): void
    {
        if ($model instanceof Notification && $model->wasRecentlyCreated) {
            [$text, $url] = $model->summary();
            $kind = $model->type === 'page_message' ? 'messages' : 'activity';
            // Liking, unliking and liking again must not ring someone's phone each time.
            $ref = 'n:' . md5("{$model->user_id}|{$text}|{$url}");
            if (!DB::table('push_messages')->where('ref', $ref)->where('created_at', '>', now()->subMinutes(10))->exists()) {
                $this->queue->toUsers([$model->user_id], $kind, config('app.name'), $text, $url, $ref);
            }
        } elseif ($model instanceof DirectMessage && $model->wasRecentlyCreated) {
            // The words stay private: an alert can be read on a locked screen.
            $others = DB::table('conversation_participants')->where('conversation_id', $model->conversation_id)
                ->where('user_id', '!=', $model->sender_id)->pluck('user_id');
            // One waiting alert per conversation is enough, however fast someone types.
            $ref = "chat:{$model->conversation_id}";
            $waiting = DB::table('push_messages')->where('ref', $ref)->where('status', 'queued')->pluck('user_id');
            $this->queue->toUsers($others->diff($waiting), 'messages', $model->sender->name, 'Sent you a message', "/inbox/{$model->conversation_id}", $ref);
        } elseif ($model instanceof Post && ($model->wasRecentlyCreated || $model->wasChanged('status'))) {
            $this->newInTopic($model);
        }
    }

    private function newInTopic(Post $post): void
    {
        if ($post->status !== 'published' || !$post->category_id || ($post->audience ?? 'public') !== 'public'
            || ($post->published_at && $post->published_at->isFuture())) {
            return;
        }
        $ref = "post:{$post->id}";
        if (DB::table('push_messages')->where('ref', $ref)->exists()) {
            return;
        }
        $followers = DB::table('topic_follows')->where('category_id', $post->category_id)->where('user_id', '!=', $post->author_id)
            ->whereNotIn('user_id', DB::table('topic_mutes')->where('category_id', $post->category_id)->select('user_id'))
            ->whereNotIn('user_id', DB::table('push_messages')->where('kind', 'topics')->where('created_at', '>', now()->subHour())->select('user_id'))
            ->pluck('user_id');
        if ($followers->isEmpty()) {
            return;
        }
        $topic = DB::table('categories')->where('id', $post->category_id)->value('name_en');
        $this->queue->toUsers($followers, 'topics', "New in {$topic}", $post->title, "/posts/{$post->slug}", $ref);
    }
}
