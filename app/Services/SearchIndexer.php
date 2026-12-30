<?php

namespace App\Services;

use App\Domains\Events\Models\Event;
use App\Domains\Place\Models\SocialPage;
use App\Domains\QnA\Models\Question;
use App\Domains\Recipes\Models\Recipe;
use App\Domains\Blog\Models\Post;
use App\Models\Core\SearchIndex;
use App\Models\Core\SearchIndexBuild;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What gets indexed for site search, and how to turn one row of each
 * content type into a search_index row. Mirrors the modules listed in
 * Admin > Tools > Search Index's "what is indexed" checklist.
 */
class SearchIndexer
{
    /** Indexable type keys, in the order a rebuild walks them. */
    public const TYPES = ['post', 'question', 'recipe', 'event', 'page'];

    public static function label(string $type): string
    {
        return match ($type) {
            'post'     => 'Blog posts: title, excerpt and body',
            'question' => 'Questions: title and content',
            'recipe'   => 'Recipes: title, description and body',
            'event'    => 'Events: title and description',
            'page'     => 'Pages: name and bio',
            default    => ucfirst($type),
        };
    }

    /** Eligible rows for a type, ordered by id — the base query a rebuild chunks through. */
    public static function query(string $type): Builder
    {
        return match ($type) {
            'post'     => Post::published()->orderBy('id'),
            'question' => Question::where('status', '!=', 'pending')->orderBy('id'),
            'recipe'   => Recipe::published()->orderBy('id'),
            'event'    => Event::where('is_published', true)->orderBy('id'),
            'page'     => SocialPage::where('status', 'active')->orderBy('id'),
            default    => throw new \InvalidArgumentException("Unknown search index type [{$type}]"),
        };
    }

    /** The model class for a type, for observer registration and single-row lookups. */
    public static function modelClass(string $type): string
    {
        return match ($type) {
            'post'     => Post::class,
            'question' => Question::class,
            'recipe'   => Recipe::class,
            'event'    => Event::class,
            'page'     => SocialPage::class,
            default    => throw new \InvalidArgumentException("Unknown search index type [{$type}]"),
        };
    }

    /**
     * instanceof, not an exact class match: several of these have a deprecated
     * App\Models\* shim subclass that most controllers actually instantiate.
     */
    public static function typeFor(Model $model): ?string
    {
        return match (true) {
            $model instanceof Post     => 'post',
            $model instanceof Question => 'question',
            $model instanceof Recipe   => 'recipe',
            $model instanceof Event    => 'event',
            $model instanceof SocialPage => 'page',
            default => null,
        };
    }

    /** Whether this model instance currently belongs in the index (published/active/etc). */
    public static function isEligible(Model $model, string $type): bool
    {
        return match ($type) {
            'post'     => $model->status === 'published' && !$model->is_spam_hidden && $model->published_at && $model->published_at <= now(),
            'question' => $model->status !== 'pending',
            'recipe'   => (bool) $model->is_published,
            'event'    => (bool) $model->is_published,
            'page'     => $model->status === 'active',
            default    => false,
        };
    }

    public static function title(Model $model, string $type): string
    {
        return (string) ($model->title ?? $model->name ?? '');
    }

    public static function bodyText(Model $model, string $type): string
    {
        return match ($type) {
            'post'     => $model->excerpt . ' ' . collect($model->body ?? [])->pluck('content')->implode(' '),
            'question' => (string) $model->content,
            'recipe'   => $model->description . ' ' . $model->body,
            'event'    => (string) $model->description,
            'page'     => (string) $model->bio,
            default    => '',
        };
    }

    public static function url(Model $model, string $type): string
    {
        return match ($type) {
            'post'     => '/posts/' . $model->slug,
            'question' => '/questions/' . $model->slug,
            'recipe'   => '/recipe/' . $model->slug,
            'event'    => '/events/' . ($model->slug ?? $model->uuid),
            'page'     => '/pages/' . $model->slug,
            default    => '/',
        };
    }

    /** Upsert a single model into the index, or remove it if it's no longer eligible. */
    public static function indexOne(Model $model, ?string $type = null): void
    {
        $type ??= self::typeFor($model);
        if (!$type) {
            return;
        }

        if (!self::isEligible($model, $type)) {
            self::removeOne($type, $model->getKey());
            return;
        }

        SearchIndex::updateOrCreate(
            ['indexable_type' => $type, 'indexable_id' => $model->getKey()],
            [
                'title'      => self::title($model, $type),
                'body'       => strip_tags(self::bodyText($model, $type)),
                'url'        => self::url($model, $type),
                'is_active'  => true,
                'indexed_at' => now(),
            ]
        );
    }

    public static function removeOne(string $type, int $id): void
    {
        SearchIndex::where('indexable_type', $type)->where('indexable_id', $id)->delete();
    }

    /** Whether the last build finished, and finished with everything that's eligible now. */
    public static function needsRebuild(): bool
    {
        $build = SearchIndexBuild::latest('id')->first();
        if (!$build || $build->status !== 'complete') {
            return true;
        }

        $total = 0;
        foreach (self::TYPES as $type) {
            $total += self::query($type)->count();
        }

        return SearchIndex::where('is_active', true)->count() !== $total;
    }
}
