<?php

namespace App\Domains\Blog\Concerns;

use App\Domains\Blog\Models\Post as DomainPost;
use App\Jobs\CreateNotification;

/** How a post's text, tags and follower notices are saved, shared by the website and the app API. */
trait SavesPostContent
{
    private function textToBlocks(string $text): array
    {
        $blocks = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if ($line) {
                $blocks[] = ['type' => 'paragraph', 'content' => $line];
            }
        }
        return $blocks;
    }

    private function syncTags(DomainPost $post, string $tagInput): void
    {
        $names = array_filter(array_map('trim', explode(',', $tagInput)));

        // #words written in the title, excerpt or text count as tags too.
        $text = collect($post->body)->pluck('content')->filter(fn ($c) => is_string($c))
            ->prepend($post->excerpt)->prepend($post->title)->implode("\n");
        $names = array_merge($names, \App\Services\Hashtags::inText(strip_tags($text)));

        $tagIds = [];
        foreach ($names as $name) {
            if ($tag = \App\Services\Hashtags::findOrCreate($name)) {
                $tagIds[] = $tag->id;
            }
        }
        $post->tags()->sync(array_unique($tagIds));
    }

    private function notifyFollowersOfNewPost(DomainPost $post): void
    {
        $author   = auth()->user();
        $followers = $author->followers()->pluck('users.id');
        $payload  = [
            'post_slug'    => $post->slug,
            'post_title'   => $post->title,
            'author_name'  => $author->name,
            'author_username' => $author->username,
        ];
        foreach ($followers as $followerId) {
            CreateNotification::dispatch($followerId, 'new_post', $payload);
        }
    }
}
