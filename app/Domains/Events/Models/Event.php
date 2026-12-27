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
        'uuid', 'user_id', 'title', 'slug', 'description',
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
}
