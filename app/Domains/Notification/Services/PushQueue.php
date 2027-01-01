<?php

namespace App\Domains\Notification\Services;

use App\Models\UserEngagement\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Alerts are written to a queue and sent by the scheduler, so a slow or failing push
 * service never delays the person whose action caused the alert.
 */
class PushQueue
{
    /** What a member can switch off. Stored in notification_preferences as "push_<kind>". */
    public const KINDS = [
        'messages' => 'Private and page messages',
        'activity' => 'Replies, follows and other activity on your account',
        'topics'   => 'New posts in topics you follow (at most one an hour)',
        'news'     => 'Announcements from the site team',
    ];

    private const MAX_ATTEMPTS = 4;

    public function __construct(private WebPush $webPush) {}

    /** @return int devices the alert was queued for */
    public function toUsers(iterable $userIds, string $kind, string $title, string $body, string $url = '/notifications', ?string $ref = null): int
    {
        $ids = collect($userIds)->unique()->values();
        $queued = 0;
        foreach ($ids->chunk(500) as $chunk) {
            $off = DB::table('notification_preferences')->whereIn('user_id', $chunk)->where('type', "push_{$kind}")->where('push', false)->pluck('user_id');
            $subscriptions = DB::table('push_subscriptions as s')->join('users as u', 'u.id', '=', 's.user_id')
                ->whereIn('s.user_id', $chunk->diff($off))->where('u.is_banned', false)->get(['s.id', 's.user_id']);
            if ($subscriptions->isEmpty()) {
                continue;
            }
            $payload = json_encode([
                'title' => Str::limit($title, 80), 'body' => Str::limit($body, 160), 'url' => self::localPath($url), 'tag' => $ref,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $now = now();
            DB::table('push_messages')->insert($subscriptions->map(fn ($s) => [
                'user_id' => $s->user_id, 'subscription_id' => $s->id, 'kind' => $kind, 'ref' => $ref, 'payload' => $payload,
                'status' => 'queued', 'available_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ])->all());
            $queued += $subscriptions->count();
        }

        return $queued;
    }

    /** An alert may only ever open a page of this site. */
    public static function localPath(string $url): string
    {
        $path = str_starts_with($url, url('/') . '/') ? substr($url, strlen(url('/'))) : $url;

        return preg_match('#^/(?![/\\\\])[^\s\\\\]*$#', $path) ? $path : '/notifications';
    }

    /** @return array{sent: int, failed: int} */
    public function sendDue(int $limit = 300, int $seconds = 45): array
    {
        $started = time();
        $result = ['sent' => 0, 'failed' => 0];
        // A run that was cut off leaves rows marked as sending; give them back.
        DB::table('push_messages')->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(5))->update(['status' => 'queued']);

        $rows = DB::table('push_messages as m')->leftJoin('push_subscriptions as s', 's.id', '=', 'm.subscription_id')
            ->where('m.status', 'queued')->where('m.available_at', '<=', now())->orderBy('m.id')->limit($limit)
            ->get(['m.id', 'm.ref', 'm.payload', 'm.attempts', 'm.subscription_id', 'm.created_at', 's.endpoint', 's.p256dh', 's.auth']);

        foreach ($rows as $row) {
            if (time() - $started >= $seconds) {
                break;
            }
            $mine = DB::table('push_messages')->where('id', $row->id)->where('status', 'queued')->update(['status' => 'sending', 'updated_at' => now()]);
            if (!$mine) {
                continue;
            }
            // Gone, or too old to still be news.
            if (!$row->endpoint || now()->subDay()->gt($row->created_at) || $this->withdrawn($row->ref)) {
                $this->finish($row->id, 'expired');
                continue;
            }

            try {
                $status = $this->webPush->send($row->endpoint, $row->p256dh, $row->auth, $row->payload);
            } catch (\Throwable $e) {
                report($e);
                $status = 400;
            }

            if ($status >= 200 && $status < 300) {
                $this->finish($row->id, 'sent');
                $result['sent']++;
            } elseif (in_array($status, [404, 410], true)) {
                // The browser dropped the subscription.
                $this->finish($row->id, 'expired');
                DB::table('push_subscriptions')->where('id', $row->subscription_id)->delete();
            } elseif (($status === 0 || $status === 429 || $status >= 500) && $row->attempts + 1 < self::MAX_ATTEMPTS) {
                DB::table('push_messages')->where('id', $row->id)->update([
                    'status' => 'queued', 'attempts' => $row->attempts + 1,
                    'available_at' => now()->addMinutes(2 ** ($row->attempts + 1)), 'updated_at' => now(),
                ]);
            } else {
                $this->finish($row->id, 'failed');
                $result['failed']++;
            }
        }

        DB::table('push_messages')->where('created_at', '<', now()->subDays(14))->delete();

        return $result;
    }

    /** A post that was hidden, made private or removed after the alert was queued is not announced. */
    private function withdrawn(?string $ref): bool
    {
        return str_starts_with((string) $ref, 'post:') && !DB::table('posts')->where('id', (int) substr($ref, 5))
            ->where('status', 'published')->where('audience', 'public')->where('is_spam_hidden', false)->whereNull('deleted_at')->exists();
    }

    private function finish(int $id, string $status): void
    {
        DB::table('push_messages')->where('id', $id)->update(['status' => $status, 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
    }
}
