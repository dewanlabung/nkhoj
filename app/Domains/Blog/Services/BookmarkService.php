<?php

namespace App\Domains\Blog\Services;

use App\Domains\Events\Models\Event;
use App\Domains\Recipes\Models\Recipe;
use App\Models\Blog\Bookmark;
use App\Models\Blog\BookmarkCollection;
use App\Models\Blog\Post;
use App\Models\SocialPages\SocialPage;
use Illuminate\Database\Eloquent\Model;

class BookmarkService
{
    private array $typeMap = [
        'post'   => Post::class,
        'page'   => SocialPage::class,
        'recipe' => Recipe::class,
        'event'  => Event::class,
        'poll'   => \App\Domains\Blog\Models\Poll::class,
    ];

    public function getTypeMap(): array
    {
        return $this->typeMap;
    }

    public function resolveModel(string $type): string
    {
        return $this->typeMap[$type];
    }

    public function toggle(string $type, int $id, int $userId, ?int $collectionId = null): bool
    {
        $modelClass = $this->resolveModel($type);
        $model      = $modelClass::findOrFail($id);
        abort_if($model instanceof \App\Domains\Blog\Models\Poll && !$model->canBeSeenBy(\App\Models\UserEngagement\User::find($userId)), 404);

        $existing = Bookmark::where('user_id', $userId)
            ->where('bookmarkable_type', $modelClass)
            ->where('bookmarkable_id', $model->id)
            ->first();

        if ($existing) {
            $existing->delete();
            return false;
        }

        Bookmark::create([
            'user_id'           => $userId,
            'bookmarkable_type' => $modelClass,
            'bookmarkable_id'   => $model->id,
            'collection_id'     => $collectionId,
        ]);

        return true;
    }

    public function togglePost(int $postId, int $userId): array
    {
        $post     = Post::findOrFail($postId);
        $existing = Bookmark::where('user_id', $userId)
            ->where('bookmarkable_type', Post::class)
            ->where('bookmarkable_id', $postId)
            ->first();

        if ($existing) {
            $existing->delete();
            $action = 'removed';
        } else {
            Bookmark::create([
                'user_id'           => $userId,
                'bookmarkable_type' => Post::class,
                'bookmarkable_id'   => $postId,
            ]);
            $action = 'saved';
        }

        $count = Bookmark::where('bookmarkable_type', Post::class)
            ->where('bookmarkable_id', $postId)
            ->count();

        return ['action' => $action, 'count' => $count];
    }

    public function createCollection(int $userId, string $name): BookmarkCollection
    {
        return BookmarkCollection::create([
            'user_id' => $userId,
            'name'    => $name,
            'slug'    => \Str::slug($name . '-' . $userId),
        ]);
    }
}
