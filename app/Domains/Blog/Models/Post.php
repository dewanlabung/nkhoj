<?php

namespace App\Domains\Blog\Models;

use App\Models\UserEngagement\User;
use App\Traits\GetsAutoThumbnail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Post extends Model
{
    use HasFactory, SoftDeletes, GetsAutoThumbnail;

    public function autoThumbnailField(): string { return 'thumbnail_url'; }
    public function autoThumbnailTopicName(): ?string { return $this->category?->name_en; }
    public function autoThumbnailAccentColor(): ?string { return $this->category?->color; }

    protected $fillable = [
        'uuid', 'author_id', 'samaj_id', 'category_id', 'slug',
        'title', 'excerpt', 'body', 'status', 'audience',
        'is_featured', 'is_pro', 'view_count', 'published_at',
        'seo_title', 'seo_desc', 'thumbnail_url',
        'scheduled_at', 'post_format',
        'event_start_at', 'event_end_at', 'event_organizer', 'event_venue',
        'event_address', 'event_lat', 'event_lng',
        'event_schedule', 'event_highlights', 'event_speakers',
        'event_registration_type', 'event_faq',
        'optional_url', 'sources', 'article_faq',
        'is_sensitive', 'is_promoted', 'promoted_until', 'repost_of_id', 'is_spam_hidden',
        'recipe_cuisine_type', 'recipe_meal_type', 'recipe_difficulty',
        'recipe_prep_time', 'recipe_cook_time', 'recipe_servings',
        'recipe_ingredients', 'recipe_notes', 'recipe_rating_avg', 'recipe_ratings_count',
    ];

    protected function casts(): array
    {
        return [
            'body'             => 'array',
            'is_featured'      => 'boolean',
            'is_pro'           => 'boolean',
            'published_at'     => 'datetime',
            'scheduled_at'     => 'datetime',
            'event_start_at'   => 'datetime',
            'event_end_at'     => 'datetime',
            'event_schedule'   => 'array',
            'event_highlights' => 'array',
            'event_speakers'   => 'array',
            'event_faq'        => 'array',
            'sources'          => 'array',
            'article_faq'      => 'array',
            'is_sensitive'     => 'boolean',
            'is_spam_hidden'   => 'boolean',
            'is_promoted'      => 'boolean',
            'promoted_until'   => 'datetime',
            'recipe_ingredients' => 'array',
            'recipe_rating_avg'  => 'decimal:2',
        ];
    }

    public function repost(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Post::class, 'repost_of_id');
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** Null unless this article was published inside a Samaj (group), scoped by samaj_id. */
    public function samaj()
    {
        return $this->belongsTo(\App\Domains\Samaj\Models\Samaj::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class);
    }

    public function series()
    {
        return $this->belongsTo(PostSeries::class, 'series_id');
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published')
                     ->where('is_spam_hidden', false)
                     ->whereNotNull('published_at')
                     ->where('published_at', '<=', now());
    }

    /**
     * Social audience filter (public/friends/only_me), as a single SQL query — safe to chain
     * into any feed/listing query. Separate from the unrelated "visibility" (public/members/
     * private) field DashboardController::update() already validates for a membership-gating
     * concept that doesn't have a column yet; this one is "audience".
     */
    public function scopeVisibleTo($query, ?\App\Models\UserEngagement\User $viewer)
    {
        $viewerId = $viewer?->id;

        return $query->where(function ($q) use ($viewerId) {
            $q->where(function ($q1) use ($viewerId) {
                // A private account hides even its own public-audience posts from
                // everyone but an approved follower — the account-level privacy gate
                // (User::is_private) always wins over a post's own, more permissive
                // audience. The friends/only_me audiences already imply at least as
                // strict a check, so this only has to bite for the public audience.
                $q1->where('audience', \App\Core\Services\AudienceVisibility::PUBLIC_)
                   ->where(function ($q1a) use ($viewerId) {
                       $q1a->whereDoesntHave('author', fn ($a) => $a->where('is_private', true));

                       if ($viewerId) {
                           $q1a->orWhereExists(function ($sub) use ($viewerId) {
                               $sub->selectRaw(1)->from('followers as fpriv')
                                   ->where('fpriv.follower_id', $viewerId)
                                   ->whereColumn('fpriv.following_id', 'posts.author_id')
                                   ->where('fpriv.status', 'accepted');
                           });
                       }
                   });
            });

            if ($viewerId) {
                $q->orWhere('author_id', $viewerId)
                  ->orWhere(function ($q2) use ($viewerId) {
                      $q2->where('audience', \App\Core\Services\AudienceVisibility::FRIENDS)
                         // Both directions must be an approved follow, not merely a pending
                         // request — see User::isMutualFollowOf, the same rule in one place.
                         ->whereExists(function ($sub) use ($viewerId) {
                             $sub->selectRaw(1)->from('followers as f1')
                                 ->whereColumn('f1.follower_id', 'posts.author_id')
                                 ->where('f1.following_id', $viewerId)
                                 ->where('f1.status', 'accepted');
                         })
                         ->whereExists(function ($sub) use ($viewerId) {
                             $sub->selectRaw(1)->from('followers as f2')
                                 ->where('f2.follower_id', $viewerId)
                                 ->whereColumn('f2.following_id', 'posts.author_id')
                                 ->where('f2.status', 'accepted');
                         });
                  });
            }
        })->where(function ($q) use ($viewer) {
            // An article published inside a Samaj is only as visible as its parent
            // Samaj — same rule as Event::scopeVisibleTo and Question::scopeVisibleTo;
            // the audience check above is independent of, not a substitute for, this.
            $q->whereNull('samaj_id')->orWhereHas('samaj', fn ($s) => $s->visibleTo($viewer));
        })->when($viewerId, function ($q) use ($viewerId) {
            // A block between the viewer and the author hides the post either way —
            // see User::hasBlockRelationshipWith, the single place this rule lives.
            $q->whereNotExists(function ($sub) use ($viewerId) {
                $sub->selectRaw(1)->from('blocks')
                    ->where(function ($w) use ($viewerId) {
                        $w->where('blocker_id', $viewerId)->whereColumn('blocked_id', 'posts.author_id');
                    })
                    ->orWhere(function ($w) use ($viewerId) {
                        $w->whereColumn('blocker_id', 'posts.author_id')->where('blocked_id', $viewerId);
                    });
            });
        });
    }

    /** Single-row check for a show()-style controller action; use scopeVisibleTo for lists. */
    public function isVisibleTo(?\App\Models\UserEngagement\User $viewer): bool
    {
        if ($viewer && $viewer->hasBlockRelationshipWith($this->author_id)) {
            return false;
        }

        if (!\App\Core\Services\AudienceVisibility::canView($this->audience, $this->author_id, $viewer)) {
            return false;
        }

        // Same account-level privacy gate as scopeVisibleTo's public-audience branch:
        // a private account's public post still needs an approved follower (or the
        // author). Friends/only_me already imply at least this, via canView() above.
        if ($this->audience === \App\Core\Services\AudienceVisibility::PUBLIC_
            && (!$viewer || $viewer->id !== $this->author_id)
            && $this->author && $this->author->is_private
            && !($viewer && $viewer->following()->where('following_id', $this->author_id)->exists())
        ) {
            return false;
        }

        return $this->samaj_id === null || ($this->samaj && $this->samaj->isVisibleTo($viewer));
    }

    /** For post lists: every column except the (large) article body. */
    public function scopeWithoutBody($query)
    {
        $columns = Cache::rememberForever('posts_list_columns', fn() =>
            array_values(array_diff(Schema::getColumnListing('posts'), ['body']))
        );

        return $query->select(array_map(fn($column) => "posts.$column", $columns));
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeWithoutTopic($query)
    {
        return $query->whereNull('category_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(\App\Models\Blog\Comment::class);
    }

    public function reactions()
    {
        return $this->hasMany(Reaction::class);
    }

    public function bookmarks()
    {
        return $this->hasMany(Bookmark::class);
    }

    public function recipeRatings(): HasMany
    {
        return $this->hasMany(PostRecipeRating::class);
    }

    public function isRecipe(): bool
    {
        return $this->post_format === 'recipe';
    }

    public function getRecipeDifficultyColorAttribute(): string
    {
        return match ($this->recipe_difficulty) {
            'easy'   => 'bg-green-100 text-green-700',
            'medium' => 'bg-amber-100 text-amber-700',
            'hard'   => 'bg-red-100 text-red-700',
            default  => 'bg-gray-100 text-gray-600',
        };
    }

    public function reactionCounts(): array
    {
        return $this->reactions()->selectRaw('emoji, count(*) as total')
            ->groupBy('emoji')->pluck('total', 'emoji')->toArray();
    }

    public function readingTimeMinutes(): int
    {
        $words = str_word_count(strip_tags($this->excerpt . ' ' . json_encode($this->body)));
        return max(1, (int) ceil($words / 200));
    }

    /** Admin-defined extra fields for recipe posts only (field_for 'recipe'). */
    public function customFieldValues()
    {
        return $this->morphMany(\App\Domains\Admin\Models\CustomFieldValue::class, 'valuable');
    }

    /** This post's saved custom field values, keyed by custom_field_id. */
    /** Labels for whatever this post is still missing: SEO meta, Sources, FAQ. Admin content-health list. */
    public function missingContentFields(): array
    {
        $missing = [];
        if (!trim((string) $this->seo_title) || !trim((string) $this->seo_desc)) {
            $missing[] = 'SEO';
        }
        if (!collect($this->sources ?? [])->contains(fn ($s) => !empty($s['label']) || !empty($s['url']))) {
            $missing[] = 'Sources';
        }
        if (!collect($this->article_faq ?? [])->contains(fn ($f) => !empty($f['q']) && !empty($f['a']))) {
            $missing[] = 'FAQ';
        }
        return $missing;
    }

    public function customFieldValueMap(): array
    {
        return $this->customFieldValues()->pluck('value', 'custom_field_id')->all();
    }
}
