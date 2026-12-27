<?php

namespace App\Domains\Blog\Concerns;

use App\Services\Hashtags;

/** Same tag-parsing rules as posts (SavesPostContent), for any other model with a tags() relation. */
trait SyncsTags
{
    private function syncTagsOnto($model, string $tagInput, string $extraText = ''): void
    {
        $names = array_filter(array_map('trim', explode(',', $tagInput)));

        if ($extraText !== '') {
            $names = array_merge($names, Hashtags::inText(strip_tags($extraText)));
        }

        $tagIds = [];
        foreach ($names as $name) {
            if ($tag = Hashtags::findOrCreate($name)) {
                $tagIds[] = $tag->id;
            }
        }

        $model->tags()->sync(array_unique($tagIds));
    }
}
