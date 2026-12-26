<?php

namespace App\Console\Commands;

use App\Domains\Blog\Models\Post;
use App\Services\Topics;
use Illuminate\Console\Command;

class FileOldPostsIntoTopics extends Command
{
    protected $signature = 'topics:file-old-posts';
    protected $description = 'File posts that have no topic yet, by the configured word and hashtag rules';

    public function handle(Topics $topics): int
    {
        $settings = $topics->settings();
        if (!$settings['file_old_posts']) {
            $this->info('File Old Posts is off in Admin > Topics > Settings.');
            return self::SUCCESS;
        }

        $filed = 0;
        Post::withoutTopic()->with('tags')->latest()->limit((int) $settings['posts_per_step'])
            ->get()->each(function (Post $post) use ($topics, &$filed) {
                if ($topics->fileByRules($post)) $filed++;
            });

        $this->info("{$filed} post(s) filed.");

        return self::SUCCESS;
    }
}
