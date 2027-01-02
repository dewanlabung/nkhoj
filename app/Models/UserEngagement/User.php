<?php

namespace App\Models\UserEngagement;

use App\Core\Traits\HasBans;
use App\Core\Traits\HasRoles;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Models\LoggingAnalytics\LoginHistory;
use App\Models\SocialPages\SocialAccount;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasBans, HasRoles;

    protected $fillable = [
        'uuid',
        'name',
        'username',
        'email',
        'email_visibility',
        'password',
        'avatar_url',
        'cover_url',
        'role',
        'bio',
        'relationship_status',
        'work_info',
        'education_info',
        'is_private',
        'country_code',
        'website',
        'social_links',
        'is_banned',
        'spam_status',
        'spam_status_at',
        'is_read_only',
        'behaviour_score',
        'last_seen_at',
        'last_seen_visibility',
        'email_verified_at',
        'ai_credits_used',
        'ai_credits_reset_at',
        'first_name',
        'last_name',
        'balance',
        'reward_system',
        'profile_view_count',
        'extra_permissions',
        'two_factor_secret',
        'two_factor_enabled',
        'two_factor_confirmed_at',
        'two_factor_recovery_codes',
        'deletion_requested_at',
        'data_export_token',
        'data_export_requested_at',
        'data_export_ready_at',
        'recovery_email',
        'recovery_email_verified_at',
        'recovery_token',
        'recovery_token_expires_at',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at'  => 'datetime',
            'last_seen_at'       => 'datetime',
            'ai_credits_reset_at'=> 'datetime',
            'is_banned'          => 'boolean',
            'is_private'         => 'boolean',
            'spam_status_at'     => 'datetime',
            'is_read_only'       => 'boolean',
            'reward_system'      => 'boolean',
            'social_links'       => 'array',
            'extra_permissions'  => 'array',
            'password'           => 'hashed',
            'balance'                  => 'decimal:2',
            'two_factor_enabled'          => 'boolean',
            'two_factor_confirmed_at'    => 'datetime',
            'two_factor_recovery_codes'  => 'array',
            'deletion_requested_at'        => 'datetime',
            'data_export_requested_at'     => 'datetime',
            'data_export_ready_at'         => 'datetime',
            'recovery_email_verified_at'   => 'datetime',
            'recovery_token_expires_at'    => 'datetime',
        ];
    }

    public function countryName(): ?string
    {
        return $this->country_code ? config('countries.' . $this->country_code) : null;
    }

    public function displayName(): string
    {
        if ($this->username) return $this->username;
        $full = trim($this->first_name . ' ' . $this->last_name);
        if ($full) return $full;
        return $this->name;
    }


    public static function socialPlatforms(): array
    {
        return [
            'twitter'   => 'X (Twitter)',
            'instagram' => 'Instagram',
            'facebook'  => 'Facebook',
            'youtube'   => 'YouTube',
            'whatsapp'  => 'WhatsApp',
            'linkedin'  => 'LinkedIn',
            'tiktok'    => 'TikTok',
            'pinterest' => 'Pinterest',
            'snapchat'  => 'Snapchat',
            'telegram'  => 'Telegram',
            'discord'   => 'Discord',
            'reddit'    => 'Reddit',
            'bluesky'   => 'Bluesky',
            'twitch'    => 'Twitch',
            'website'   => 'Personal Website URL',
        ];
    }

    public function lastSeenLabel(): string
    {
        if (!$this->last_seen_at) return 'Never';
        $diff = now()->diffInMinutes($this->last_seen_at);
        if ($diff < 5)   return 'Just Now';
        if ($diff < 60)  return $diff . 'm ago';
        if ($diff < 1440) return round($diff / 60) . 'h ago';
        return $this->last_seen_at->format('d M Y');
    }

    public function getSocialLink(string $platform): string
    {
        return $this->social_links[$platform] ?? '';
    }

    public function posts()
    {
        return $this->hasMany(\App\Models\Blog\Post::class, 'author_id');
    }

    /** Accepted followers only — a pending follow request doesn't count as a follower yet. */
    public function followers()
    {
        return $this->belongsToMany(User::class, 'followers', 'following_id', 'follower_id')->wherePivot('status', 'accepted');
    }

    /** Accounts this user actively, successfully follows (excludes requests still pending approval). */
    public function following()
    {
        return $this->belongsToMany(User::class, 'followers', 'follower_id', 'following_id')->wherePivot('status', 'accepted');
    }

    /** People who've asked to follow this user's locked profile and are awaiting approval. */
    public function pendingFollowRequests()
    {
        return $this->belongsToMany(User::class, 'followers', 'following_id', 'follower_id')->wherePivot('status', 'pending');
    }

    public function hasPendingFollowRequestTo(int $targetId): bool
    {
        return \DB::table('followers')
            ->where('follower_id', $this->id)
            ->where('following_id', $targetId)
            ->where('status', 'pending')
            ->exists();
    }

    /** Accounts this user has blocked. Stored one-directional — see Block and hasBlockRelationshipWith(). */
    public function blockedUsers()
    {
        return $this->belongsToMany(User::class, 'blocks', 'blocker_id', 'blocked_id');
    }

    public function hasBlocked(int $otherUserId): bool
    {
        return \DB::table('blocks')->where('blocker_id', $this->id)->where('blocked_id', $otherUserId)->exists();
    }

    public function isBlockedBy(int $otherUserId): bool
    {
        return \DB::table('blocks')->where('blocker_id', $otherUserId)->where('blocked_id', $this->id)->exists();
    }

    /**
     * True if either user has blocked the other. A block is stored one-directional
     * (only the blocker's row exists) but read as mutual everywhere — the single
     * function every feed/profile/comment/message check must call, so the rule
     * can't drift out of sync between features.
     */
    public function hasBlockRelationshipWith(int $otherUserId): bool
    {
        if ($this->id === $otherUserId) {
            return false;
        }

        return \DB::table('blocks')
            ->where(function ($q) use ($otherUserId) {
                $q->where('blocker_id', $this->id)->where('blocked_id', $otherUserId);
            })
            ->orWhere(function ($q) use ($otherUserId) {
                $q->where('blocker_id', $otherUserId)->where('blocked_id', $this->id);
            })
            ->exists();
    }

    /** Whether $viewer may see this user's full profile and posts (always true unless locked or blocked). */
    public function isVisibleTo(?User $viewer): bool
    {
        if ($viewer && $viewer->id === $this->id) {
            return true;
        }
        if ($viewer && $viewer->hasBlockRelationshipWith($this->id)) {
            return false;
        }
        if (!$this->is_private) {
            return true;
        }

        return $viewer !== null && $viewer->following()->where('following_id', $this->id)->exists();
    }

    /**
     * True if this user and $otherUserId follow each other (not just one-directional) —
     * AND both follows are actually approved, not merely requested. A pending row (created
     * while waiting on a private account's approval) must not count, or a "friends"-only
     * post/email/last-seen would leak to someone a private account hasn't approved yet.
     */
    public function isMutualFollowOf(int $otherUserId): bool
    {
        if ($this->id === $otherUserId) {
            return true;
        }

        $thisFollowsOther = \DB::table('followers')
            ->where('follower_id', $this->id)
            ->where('following_id', $otherUserId)
            ->where('status', 'accepted')
            ->exists();

        if (!$thisFollowsOther) {
            return false;
        }

        return \DB::table('followers')
            ->where('follower_id', $otherUserId)
            ->where('following_id', $this->id)
            ->where('status', 'accepted')
            ->exists();
    }

    public function canEmailBeViewedBy(?User $viewer): bool
    {
        return \App\Core\Services\AudienceVisibility::canView($this->email_visibility, $this->id, $viewer);
    }

    public function canLastSeenBeViewedBy(?User $viewer): bool
    {
        return \App\Core\Services\AudienceVisibility::canView($this->last_seen_visibility, $this->id, $viewer);
    }

    public function comments()
    {
        return $this->hasMany(\App\Models\Blog\Comment::class);
    }

    public function bookmarks()
    {
        return $this->hasMany(\App\Models\Blog\Bookmark::class);
    }

    public function hasSaved(string $type, int $id): bool
    {
        return $this->bookmarks()
            ->where('bookmarkable_type', $type)
            ->where('bookmarkable_id', $id)
            ->exists();
    }

    public function customFieldValues()
    {
        return $this->morphMany(\App\Domains\Admin\Models\CustomFieldValue::class, 'valuable');
    }

    /** This user's saved custom field values, keyed by custom_field_id. */
    public function customFieldValueMap(): array
    {
        return $this->customFieldValues()->pluck('value', 'custom_field_id')->all();
    }

    public function nkhojNotifications()
    {
        return $this->hasMany(\App\Models\Notifications\Notification::class)->latest();
    }

    public function questions()
    {
        return $this->hasMany(\App\Models\QnA\Question::class);
    }

    public function answers()
    {
        return $this->hasMany(\App\Models\QnA\Answer::class);
    }

    public function recipeRatings()
    {
        return $this->hasMany(\App\Domains\Blog\Models\PostRecipeRating::class);
    }

    public function userSessions()
    {
        return $this->hasMany(\App\Models\UserEngagement\UserSession::class)->orderByDesc('last_active_at');
    }

    public function deviceTokens()
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function notificationPreferences()
    {
        return $this->hasMany(\App\Models\Notifications\NotificationPreference::class);
    }

    public function otpCodes()
    {
        return $this->hasMany(\App\Models\LoggingAnalytics\OtpCode::class);
    }

    public function emailVerificationOtpIsValid(string $code): bool
    {
        $otp = $this->otpCodes()
            ->where('type', 'email_verification')
            ->first();

        return $otp && $otp->code === $code && !$otp->isExpired();
    }

    public function sendEmailVerificationNotification(): void
    {
        $otp = \App\Models\LoggingAnalytics\OtpCode::createForEmailVerification($this);
        $this->notify(new \App\Notifications\VerifyEmailWithOtpNotification($otp->code));
    }


    public function isPendingDeletion(): bool
    {
        return $this->deletion_requested_at !== null;
    }

    public function completionScore(): array
    {
        $steps = [
            'avatar'   => ['label' => 'Profile photo',        'done' => (bool) $this->avatar_url,          'url' => '/account/personal-info'],
            'country'  => ['label' => 'Country',               'done' => (bool) $this->countryName(),       'url' => '/account/personal-info#country'],
            'bio'      => ['label' => 'Bio',                   'done' => (bool) $this->bio,                 'url' => '/account/personal-info'],
            'verified' => ['label' => 'Email verified',        'done' => (bool) $this->email_verified_at,   'url' => '/account/personal-info'],
            'twofa'    => ['label' => 'Two-factor auth',       'done' => (bool) $this->two_factor_enabled,  'url' => '/account/security'],
            'post'     => ['label' => 'Published first post',  'done' => $this->posts()->published()->exists(), 'url' => '/posts/create'],
            'website'  => ['label' => 'Website / social link', 'done' => (bool) $this->website,             'url' => '/account/personal-info'],
        ];
        $done    = collect($steps)->where('done', true)->count();
        $percent = (int) round($done / count($steps) * 100);
        return ['percent' => $percent, 'steps' => $steps, 'done' => $done, 'total' => count($steps)];
    }

    public function loginHistories()
    {
        return $this->hasMany(LoginHistory::class)->latest('created_at');
    }

    public function socialAccounts()
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function unreadNotificationCount(): int
    {
        return $this->nkhojNotifications()->whereNull('read_at')->count();
    }

    /**
     * Scope: users who have opted into at least one channel for a given notification type.
     * Mirrors BeDesk's whereNeedsNotificationFor() pattern.
     */
    public function scopeWantsNotification($query, string $type, string $channel = 'in_app')
    {
        return $query->whereHas('notificationPreferences', function ($q) use ($type, $channel) {
            $q->where('type', $type)->where($channel, true);
        })->orWhereDoesntHave('notificationPreferences', function ($q) use ($type) {
            $q->where('type', $type);
        });
    }


    public function subscriptions()
    {
        return $this->hasMany(\App\Models\Memberships\Subscription::class);
    }

    public function activeSubscription(): ?\App\Models\Memberships\Subscription
    {
        return $this->subscriptions()
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->with('plan')
            ->latest()
            ->first();
    }

    public function hasPro(): bool
    {
        if ($this->isAdmin() || $this->isEditor()) return true;
        return $this->activeSubscription() !== null;
    }

    /**
     * Get user's notification subscription preferences
     */
    public function notificationSubscriptions()
    {
        return $this->hasMany(\App\Models\Notifications\NotificationSubscription::class);
    }

    public function isSuspected(): bool
    {
        return $this->spam_status === 'suspected';
    }

    public function isSpammer(): bool
    {
        return $this->spam_status === 'spammer';
    }

    public function spamStatusLabel(): string
    {
        return match ($this->spam_status) {
            'suspected' => 'Suspected',
            'spammer'   => 'Spammer',
            default     => 'Regular Account',
        };
    }

    public function announcementDismissals()
    {
        return $this->hasMany(\App\Domains\Announcement\Models\AnnouncementDismissal::class, 'user_id');
    }
}
