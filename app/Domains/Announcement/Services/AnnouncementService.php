<?php

namespace App\Domains\Announcement\Services;

use App\Domains\Announcement\Jobs\SendAnnouncementNotifications;
use App\Domains\Announcement\Models\Announcement;
use App\Domains\Announcement\Models\AnnouncementDismissal;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Backend logic for announcements.
 * Settings come from storage/app/site_settings.json through SiteSettingsService,
 * the same store the other admin settings pages use.
 */
class AnnouncementService
{
    public const CACHE_KEY = 'announcements:live';
    public const GUEST_COOKIE = 'dismissed_announcements';

    public function __construct(private SiteSettingsService $settings) {}

    /* ---------- settings ---------- */

    public function settings(): array
    {
        $s = $this->settings->get();
        return [
            'enabled'          => (bool) ($s['announcements_enabled'] ?? true),
            'guests_enabled'   => (bool) ($s['announcements_guests_enabled'] ?? true),
            'default_closable' => (bool) ($s['announcements_default_closable'] ?? true),
            'max_visible'      => (int) ($s['announcements_max_visible'] ?? 3),
            'cache_seconds'    => (int) ($s['announcements_cache_seconds'] ?? 60),
        ];
    }

    public function saveSettings(array $input): void
    {
        $this->settings->merge([
            'announcements_enabled'           => (bool) ($input['enabled'] ?? false),
            'announcements_guests_enabled'    => (bool) ($input['guests_enabled'] ?? false),
            'announcements_default_closable'  => (bool) ($input['default_closable'] ?? false),
            'announcements_max_visible'       => max(1, min(10, (int) ($input['max_visible'] ?? 3))),
            'announcements_cache_seconds'     => max(0, min(3600, (int) ($input['cache_seconds'] ?? 60))),
        ]);
        $this->flush();
    }

    /* ---------- reading for the page ---------- */

    /** Announcements the current viewer should see, newest first. */
    public function visibleFor(Request $request): array
    {
        $cfg = $this->settings();
        if (!$cfg['enabled']) {
            return [];
        }
        $user = $request->user();
        if (!$user && !$cfg['guests_enabled']) {
            return [];
        }

        $live = $cfg['cache_seconds'] > 0
            ? Cache::remember(self::CACHE_KEY, $cfg['cache_seconds'], fn () => Announcement::live()->latest('starts_at')->get())
            : Announcement::live()->latest('starts_at')->get();

        $dismissed = $user
            ? $user->announcementDismissals()->pluck('announcement_id')->all()
            : $this->guestDismissed($request);

        return $live
            ->filter(fn (Announcement $a) => $this->matchesAudience($a, $user))
            ->reject(fn (Announcement $a) => $a->closable && in_array($a->id, $dismissed, true))
            ->take($cfg['max_visible'])
            ->values()
            ->all();
    }

    private function matchesAudience(Announcement $a, $user): bool
    {
        return match ($a->audience) {
            'everyone' => true,
            'visitors' => $user === null,
            'members'  => $user !== null,
            'admins'   => $user !== null && $user->isAdmin(),
            default    => false,
        };
    }

    /* ---------- dismissing ---------- */

    /** Returns the cookie to queue for guests, or null for signed-in users. */
    public function dismiss(Request $request, Announcement $a): ?\Symfony\Component\HttpFoundation\Cookie
    {
        if (!$a->closable) {
            abort(403, 'This announcement cannot be closed.');
        }
        $user = $request->user();
        if ($user) {
            AnnouncementDismissal::firstOrCreate([
                'announcement_id' => $a->id,
                'user_id'         => $user->id,
            ]);
            return null;
        }
        $ids = array_unique([...$this->guestDismissed($request), $a->id]);
        return cookie(self::GUEST_COOKIE, implode(',', $ids), 60 * 24 * 365);
    }

    private function guestDismissed(Request $request): array
    {
        $raw = (string) $request->cookie(self::GUEST_COOKIE, '');
        return array_values(array_filter(array_map('intval', explode(',', $raw))));
    }

    /* ---------- admin writes ---------- */

    public function save(Announcement $a, array $data): Announcement
    {
        $a->fill($data)->save();
        $this->notifyIfDue($a);
        $this->flush();
        return $a;
    }

    /** Notices go out once the announcement has started; `announcements:notify` sends later ones. */
    public function notifyIfDue(Announcement $a): void
    {
        if ($a->send_notification && !$a->notified_at && $a->audience !== 'visitors' && $a->status() === 'active') {
            // Sent in the request: the server may have no queue worker.
            SendAnnouncementNotifications::dispatchSync($a->id);
        }
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        \App\Support\PageCache::flush();
    }
}
