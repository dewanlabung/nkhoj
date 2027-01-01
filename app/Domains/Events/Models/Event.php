<?php

namespace App\Domains\Events\Models;

use App\Models\UserEngagement\User;
use App\Traits\GetsAutoThumbnail;
use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    use GetsAutoThumbnail;

    public function autoThumbnailField(): string { return 'thumbnail_url'; }
    public function autoThumbnailTopicName(): ?string { return $this->topic?->name_en; }
    public function autoThumbnailAccentColor(): ?string { return $this->topic?->color; }

    protected $fillable = [
        'uuid', 'user_id', 'samaj_id', 'title', 'slug', 'description',
        'category', 'category_id', 'event_type', 'starts_at', 'ends_at',
        'venue', 'location', 'organizer',
        'registration_url', 'ticket_price', 'thumbnail_url',
        'is_published', 'is_featured',
    ];

    protected $casts = [
        'starts_at'    => 'datetime',
        'ends_at'      => 'datetime',
        'ticket_price' => 'decimal:2',
        'is_published' => 'boolean',
        'is_featured'  => 'boolean',
    ];

    public function organizer()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function samaj()
    {
        return $this->belongsTo(\App\Domains\Samaj\Models\Samaj::class);
    }

    /**
     * Site-wide (samaj_id null) events are visible to everyone; a Samaj-hosted event
     * is only as visible as its parent Samaj — a closed/secret Samaj's event must not
     * leak through the public /events routes, same rule as Post::isVisibleTo for articles.
     */
    public function isVisibleTo(?User $viewer): bool
    {
        return $this->samaj_id === null || ($this->samaj && $this->samaj->isVisibleTo($viewer));
    }

    public function scopeVisibleTo($query, ?User $viewer)
    {
        return $query->where(function ($q) use ($viewer) {
            $q->whereNull('samaj_id')->orWhereHas('samaj', fn ($s) => $s->visibleTo($viewer));
        });
    }

    public function attendees()
    {
        return $this->hasMany(EventAttendee::class);
    }

    public function tags()
    {
        return $this->belongsToMany(\App\Domains\Blog\Models\Tag::class, 'event_tag');
    }

    /**
     * The site-wide Topic this event is filed under (distinct from the "category" string
     * column above, which is the Event Categories taxonomy — a kind of event, not a Topic).
     */
    public function topic()
    {
        return $this->belongsTo(\App\Domains\Blog\Models\Category::class, 'category_id');
    }

    public function getIsFreeAttribute(): bool
    {
        return is_null($this->ticket_price) || $this->ticket_price == 0;
    }

    public function isAttendingBy(?User $user, string $status = 'going'): bool
    {
        if (!$user) return false;
        return $this->attendees()->where('user_id', $user->id)->where('status', $status)->exists();
    }

    public function customFieldValues()
    {
        return $this->morphMany(\App\Domains\Admin\Models\CustomFieldValue::class, 'valuable');
    }

    public function bookmarks()
    {
        return $this->morphMany(\App\Models\Blog\Bookmark::class, 'bookmarkable');
    }

    /**
     * Some controllers still type-hint the deprecated App\Models\MediaContent\Event proxy.
     * Without this, a value saved through a proxy-typed instance and one read through this
     * class would get different morph type strings and never find each other.
     */
    public function getMorphClass(): string
    {
        return self::class;
    }

    /** This event's saved custom field values, keyed by custom_field_id. */
    public function customFieldValueMap(): array
    {
        return $this->customFieldValues()->pluck('value', 'custom_field_id')->all();
    }
}
