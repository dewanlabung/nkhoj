<?php

namespace App\Domains\Announcement\Models;

use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    protected $table = 'site_announcements';

    protected $fillable = [
        'name', 'title', 'message', 'link_url', 'type', 'audience', 'closable',
        'starts_at', 'ends_at', 'send_notification', 'notification_message',
    ];

    protected $casts = [
        'closable' => 'boolean',
        'send_notification' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'notified_at' => 'datetime',
    ];

    /** Status is computed from the dates, never stored. */
    public function status(): string
    {
        $now = now();
        if ($this->starts_at->gt($now)) return 'scheduled';
        if ($this->ends_at->lt($now)) return 'expired';
        return 'active';
    }

    public function scopeLive($query)
    {
        $now = now();
        return $query->where('starts_at', '<=', $now)->where('ends_at', '>=', $now);
    }
}
