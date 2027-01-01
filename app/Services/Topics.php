<?php

namespace App\Services;

use App\Domains\Blog\Models\Category as Topic;
use App\Domains\Blog\Models\Post;
use App\Domains\Blog\Models\TopicActivityLog;
use App\Domains\Blog\Models\TopicRule;
use App\Models\UserEngagement\User;
use Illuminate\Support\Facades\DB;

/** Settings, rule filing and follow/mute helpers for the Topics feature. */
class Topics
{
    public function settings(): array
    {
        return (app(SiteSettingsService::class)->get()['topics'] ?? []) + [
            'timeline_requirement' => 'required', // required | optional | off
            'author_can_change'    => 'not_allowed', // not_allowed | while_editable | always
            'strict_mode'          => false,
            'skip_post_types'      => [],
            'file_new_posts'       => true,
            'file_old_posts'       => false,
            'posts_per_step'       => 500,
            'show_topic_on_posts'  => true,
            'show_topic_bar'       => true,
            'only_my_topics'       => true,
            'mute_topics'          => true,
        ];
    }

    public function saveSettings(array $settings): void
    {
        app(SiteSettingsService::class)->merge(['topics' => $settings]);
    }

    public function followedIds(int $userId): array
    {
        return DB::table('topic_follows')->where('user_id', $userId)->pluck('category_id')->all();
    }

    public function mutedIds(int $userId): array
    {
        return DB::table('topic_mutes')->where('user_id', $userId)->pluck('category_id')->all();
    }

    public function follow(int $userId, int $topicId): void
    {
        DB::table('topic_follows')->insertOrIgnore([
            'user_id' => $userId, 'category_id' => $topicId, 'created_at' => now(),
        ]);
        DB::table('topic_mutes')->where('user_id', $userId)->where('category_id', $topicId)->delete();
    }

    public function unfollow(int $userId, int $topicId): void
    {
        DB::table('topic_follows')->where('user_id', $userId)->where('category_id', $topicId)->delete();
    }

    public function toggleMute(int $userId, int $topicId): bool
    {
        $row = ['user_id' => $userId, 'category_id' => $topicId];

        if (DB::table('topic_mutes')->where($row)->delete()) {
            return false;
        }

        DB::table('topic_mutes')->insert($row + ['created_at' => now()]);
        $this->unfollow($userId, $topicId);

        return true;
    }

    /** Posts in every topic the member follows, newest first. */
    public function feed(int $userId)
    {
        return Post::published()->with(['author', 'category'])
            ->visibleTo(\App\Models\UserEngagement\User::find($userId))
            ->whereIn('category_id', $this->followedIds($userId))
            ->latest('published_at');
    }

    /**
     * Apply word/hashtag rules to a post that was saved without a topic.
     * Hashtags are checked first, then word rules in the order added.
     */
    public function fileByRules(Post $post): ?Topic
    {
        if ($post->category_id) return null;

        $hashtags = $post->tags->pluck('name_en')->all();
        $text = $post->title . ' ' . $post->excerpt;

        $rule = TopicRule::matchFor($hashtags, $text);
        if (!$rule) return null;

        $post->update(['category_id' => $rule->category_id]);
        TopicActivityLog::record($post->id, null, $rule->category_id, 'rule');

        return $rule->topic;
    }

    public function moveToTopic(Post $post, ?int $topicId, string $source, ?User $causer): void
    {
        $previous = $post->category_id;
        $post->update(['category_id' => $topicId]);
        TopicActivityLog::record($post->id, $previous, $topicId, $source, $causer?->id);
    }
}
