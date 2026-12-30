<?php

namespace App\Domains\Notification\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationPreference extends Model
{
    protected $fillable = ['user_id', 'type', 'in_app', 'email', 'push'];

    protected $casts = [
        'in_app' => 'boolean',
        'email'  => 'boolean',
        'push'   => 'boolean',
    ];

    /** The notification types the app actually dispatches, with a user-facing label each. */
    public static function types(): array
    {
        return [
            'follow'            => 'Someone follows you',
            'follow_request'    => 'Someone requests to follow your locked profile',
            'new_post'          => 'Someone you follow publishes a new post',
            'comment'           => 'Someone comments on your post',
            'reaction'          => 'Someone reacts to a comment on your post',
            'badge'             => 'You earn a badge',
            'hashtags'          => 'Digest of new posts in hashtags you follow',
            'page_message'      => 'You get a message on a page you manage',
            'page_admin_invite' => 'You are invited to help manage a page',
        ];
    }

    public static function defaultsFor(int $userId): void
    {
        $defaults = app(\App\Services\SiteSettingsService::class)->get()['notifications']['defaults'] ?? [];
        foreach (array_keys(static::types()) as $type) {
            $d = $defaults[$type] ?? ['in_app' => true, 'email' => false, 'push' => false];
            static::firstOrCreate(
                ['user_id' => $userId, 'type' => $type],
                ['in_app' => (bool) ($d['in_app'] ?? true), 'email' => (bool) ($d['email'] ?? false), 'push' => (bool) ($d['push'] ?? false)]
            );
        }
    }
}
