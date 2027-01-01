<?php

namespace App\Services\Badges;

use App\Jobs\CreateNotification;
use App\Models\Core\Badge;
use App\Models\Core\BadgeLog;
use App\Models\Core\UserBadge;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BadgeService
{
    public const METRICS = [
        'posts'              => 'Published posts',
        'comments'           => 'Comments written',
        'questions'          => 'Questions asked',
        'answers'            => 'Answers given',
        'accepted_answers'   => 'Answers accepted as best',
        'reputation'         => 'Q&A reputation points',
        'followers'          => 'Followers',
        'following'          => 'Members followed',
        'reactions_received' => 'Reactions received on posts',
        'post_views'         => 'Views on their posts',
        'posting_streak'     => 'Days in a row with a post',
        'events_created'     => 'Events organized',
        'reels_posted'       => 'Reels posted',
        'event_interest_received' => 'Going/interested received on their events',
        'reel_engagement_received' => 'Likes & comments received on their reels',
        'topics_followed'    => 'Topics followed',
        'samaj_helpfulness'  => 'Samaj mutual-aid responses + approved resource submissions (all-time)',
        'account_days'       => 'Days since joining',
        'email_verified'     => 'Email verified (1 = yes)',
        'pro_member'         => 'Active paid membership (1 = yes)',
        'role'               => 'User role is',
    ];

    public const PLACES = ['profile' => 'Profile header', 'post' => 'Post author', 'feed' => 'Home feed cards', 'comments' => 'Comments'];

    /** @var array<int, Collection> badges beside names, loaded once per request */
    private array $shown = [];

    public function settings(): array
    {
        return (app(SiteSettingsService::class)->get()['badges'] ?? []) + [
            'places' => array_keys(self::PLACES), 'max' => 4, 'requests' => true, 'selling' => false,
        ];
    }

    public function saveSettings(array $settings): void
    {
        app(SiteSettingsService::class)->merge(['badges' => $settings]);
    }

    // ── Beside names ─────────────────────────────────────────────

    public function preload(iterable $userIds): void
    {
        $ids = collect($userIds)->filter()->unique()->reject(fn ($id) => isset($this->shown[$id]));
        if ($ids->isEmpty()) return;

        $rows = UserBadge::current()->with('badge')->whereIn('user_id', $ids)->where('is_hidden', false)
            ->get()->filter(fn ($r) => $r->badge?->is_active)->groupBy('user_id');

        foreach ($ids as $id) {
            $this->shown[$id] = $this->ordered($rows->get($id, collect()));
        }
    }

    public function beside(int $userId): Collection
    {
        $this->preload([$userId]);
        return $this->shown[$userId];
    }

    /** Staff badges first, then the member's own order, then the admin's order. */
    public function ordered(Collection $rows): Collection
    {
        return $rows->sortBy(fn ($r) => [
            $r->badge->always_show ? 0 : 1, $r->position ?? PHP_INT_MAX, $r->badge->sort_order, $r->badge_id,
        ])->values();
    }

    // ── Giving and removing ──────────────────────────────────────

    public function award(User $user, Badge $badge, string $source, array $options = []): UserBadge
    {
        $row = UserBadge::firstOrNew(['user_id' => $user->id, 'badge_id' => $badge->id]);
        $level = $options['level'] ?? ($row->level ?: ($badge->levels ? 1 : 0));
        $isNew = !$row->exists || ($row->expires_at && $row->expires_at->isPast());
        $levelUp = !$isNew && $level > $row->level;

        $row->level = $level;
        if ($isNew || $source !== 'rule') {
            $row->source = $source;
            $row->expires_at = $options['expires_at'] ?? null;
            $row->reminded_at = null;
        }
        $row->save();
        unset($this->shown[$user->id]);

        $this->log($user->id, $badge->id, $levelUp ? 'level_up' : 'awarded', $source, $options);

        if (($isNew || $levelUp) && $badge->notify_award && ($options['notify'] ?? true)) {
            $name = trim($badge->name . ' ' . $badge->levelName($level));
            $this->notify($user, $badge, $badge->award_message ?: 'You earned the {badge_name} badge.', $name);
        }

        return $row;
    }

    public function remove(User $user, Badge $badge, string $source, array $options = []): void
    {
        $row = UserBadge::where('user_id', $user->id)->where('badge_id', $badge->id)->first();
        if (!$row) return;
        $row->delete();
        unset($this->shown[$user->id]);
        $this->log($user->id, $badge->id, $options['action'] ?? 'removed', $source, $options);

        if ($badge->notify_removal && ($options['notify'] ?? true)) {
            $this->notify($user, $badge, $badge->removal_message ?: 'The {badge_name} badge is no longer on your profile.', $badge->name);
        }
    }

    private function log(int $userId, int $badgeId, string $action, string $source, array $options): void
    {
        BadgeLog::create([
            'user_id' => $userId, 'badge_id' => $badgeId, 'action' => $action, 'source' => $source,
            'actor_id' => $options['actor_id'] ?? null, 'coins' => $options['coins'] ?? 0,
            'note' => $options['note'] ?? null,
        ]);
    }

    public function notify(User $user, Badge $badge, string $template, ?string $badgeName = null): void
    {
        $message = strtr($template, [
            '{badge_name}' => $badgeName ?: $badge->name, '{full_name}' => $user->name,
            '{username}' => $user->username, '{site_name}' => config('app.name'),
        ]);
        try {
            CreateNotification::dispatch($user->id, 'badge', [
                'title' => $badge->name, 'message' => $message, 'url' => '/badges/' . $badge->id,
            ]);
        } catch (\Throwable $e) {
            report($e); // a failed email or push must not undo the award
        }
    }

    // ── Automatic rules ──────────────────────────────────────────

    public function metric(User $user, string $metric): int|string
    {
        $count = fn (string $table, string $column) => DB::table($table)->where($column, $user->id);

        return match ($metric) {
            'posts'          => $count('posts', 'author_id')->where('status', 'published')->whereNull('deleted_at')->count(),
            'comments'       => $count('comments', 'user_id')->where('is_approved', true)->whereNull('deleted_at')->count(),
            'questions'      => $count('questions', 'user_id')->where('status', '!=', 'pending')->whereNull('deleted_at')->count(),
            'answers'        => $count('answers', 'user_id')->where('is_spam_hidden', false)->count(),
            'accepted_answers' => $count('answers', 'user_id')->where('is_best', true)->where('is_spam_hidden', false)->count(),
            'reputation'     => (int) $user->reputation,
            'followers'      => $count('followers', 'following_id')->count(),
            'following'      => $count('followers', 'follower_id')->count(),
            'reactions_received' => DB::table('reactions')->join('posts', 'posts.id', '=', 'reactions.post_id')
                ->where('posts.author_id', $user->id)
                ->whereNotNull('reactions.user_id')->where('reactions.user_id', '!=', $user->id)->count(),
            'post_views'     => (int) $count('posts', 'author_id')->where('status', 'published')->whereNull('deleted_at')->sum('view_count'),
            'posting_streak' => $this->streak($user),
            'events_created' => $count('events', 'user_id')->where('is_published', true)->count(),
            'reels_posted'   => $count('reels', 'user_id')->where('is_published', true)->count(),
            'event_interest_received' => (int) $count('events', 'user_id')->selectRaw('SUM(going_count + interested_count) as total')->value('total'),
            'reel_engagement_received' => (int) $count('reels', 'user_id')->selectRaw('SUM(likes_count + comments_count) as total')->value('total'),
            'topics_followed' => $count('topic_follows', 'user_id')->count(),
            'samaj_helpfulness' => $count('samaj_aid_responses', 'user_id')->count()
                + $count('samaj_resources', 'submitted_by_id')->where('status', 'approved')->count(),
            'account_days'   => (int) abs($user->created_at?->diffInDays(now()) ?? 0),
            'email_verified' => $user->email_verified_at ? 1 : 0,
            'pro_member'     => $count('subscriptions', 'user_id')->where('status', 'active')
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists() ? 1 : 0,
            'role'           => (string) $user->role,
            default          => 0,
        };
    }

    private function streak(User $user): int
    {
        $days = DB::table('posts')->where('author_id', $user->id)->where('status', 'published')
            ->whereNull('deleted_at')->whereNotNull('published_at')->where('published_at', '<=', now())
            ->selectRaw('DISTINCT DATE(published_at) as day')->orderByDesc('day')->limit(400)->pluck('day');

        $expected = now()->startOfDay();
        if ($days->first() !== $expected->toDateString()) $expected->subDay();

        $streak = 0;
        foreach ($days as $day) {
            if ($day !== $expected->toDateString()) break;
            $streak++;
            $expected->subDay();
        }
        return $streak;
    }

    /** Returns [qualifies, level]. Levels replace the number in the first condition. */
    public function check(User $user, Badge $badge, array &$cache = []): array
    {
        $value = function (string $metric) use ($user, &$cache) {
            return $cache[$metric] ??= $this->metric($user, $metric);
        };
        $meets = fn (array $rule) => $rule['metric'] === 'role'
            ? $value('role') === $rule['value']
            : $value($rule['metric']) >= (int) $rule['value'];

        $rules = $badge->rules ?? [];
        if (!$rules) return [false, 0];

        $level = 0;
        if ($badge->levels) {
            $first = $rules[0];
            foreach ($badge->levels as $i => $step) {
                if ($value($first['metric']) >= (int) $step['threshold']) $level = $i + 1;
            }
            $results = [$level > 0, ...array_map($meets, array_slice($rules, 1))];
        } else {
            $results = array_map($meets, $rules);
        }

        $ok = $badge->rule_match === 'any' ? in_array(true, $results, true) : !in_array(false, $results, true);
        if ($ok && $badge->levels) $level = max(1, $level);

        return [$ok, $level];
    }

    public function evaluate(User $user, ?Collection $badges = null): void
    {
        if ($user->is_banned) return;
        $badges ??= Badge::where('is_active', true)->whereNotNull('rules')->get();
        $held = UserBadge::where('user_id', $user->id)->get()->keyBy('badge_id');
        $cache = [];

        foreach ($badges as $badge) {
            if (!$badge->rules) continue;
            [$ok, $level] = $this->check($user, $badge, $cache);
            $row = $held->get($badge->id);

            if ($ok && (!$row || ($row->expires_at && $row->expires_at->isPast()))) {
                $this->award($user, $badge, 'rule', ['level' => $level]);
            } elseif ($ok && $level > $row->level) {
                $this->award($user, $badge, 'rule', ['level' => $level]);
            } elseif ($row && $row->source === 'rule' && !$badge->keep_earned) {
                if (!$ok) $this->remove($user, $badge, 'rule');
                elseif ($level < $row->level) $row->update(['level' => $level]);
            }
        }
    }

    /** Ends expired badges and warns three days ahead. */
    public function expire(): void
    {
        UserBadge::with(['user', 'badge'])->where('expires_at', '<=', now())->get()
            ->each(fn ($r) => $this->remove($r->user, $r->badge, 'system', ['action' => 'expired']));

        UserBadge::with(['user', 'badge'])->whereNull('reminded_at')
            ->whereBetween('expires_at', [now(), now()->addDays(3)])->get()
            ->each(function ($r) {
                $this->notify($r->user, $r->badge, 'Your {badge_name} badge ends on ' . $r->expires_at->format('j F') . '.');
                $r->update(['reminded_at' => now()]);
            });
    }

    // ── Buying with wallet coins ─────────────────────────────────

    public function buy(User $user, Badge $badge): ?string
    {
        if (!$this->settings()['selling'] || !$badge->is_active || !$badge->isSellable()) {
            return 'This badge is not for sale.';
        }

        return DB::transaction(function () use ($user, $badge) {
            User::whereKey($user->id)->lockForUpdate()->first(); // one purchase at a time per member
            $row = UserBadge::where('user_id', $user->id)->where('badge_id', $badge->id)->first();
            if ($row && !$row->expires_at) return 'You already have this badge.';

            $paid = DB::table('user_wallets')->where('user_id', $user->id)->where('coins', '>=', $badge->price_coins)
                ->update([
                    'coins' => DB::raw('coins - ' . (int) $badge->price_coins),
                    'total_spent' => DB::raw('total_spent + ' . (int) $badge->price_coins),
                ]);
            if (!$paid) return 'You do not have enough coins.';

            $from = $row?->expires_at?->isFuture() ? $row->expires_at : now();
            $this->award($user, $badge, 'purchase', [
                'coins' => $badge->price_coins,
                'expires_at' => $badge->duration_days ? $from->copy()->addDays($badge->duration_days) : null,
            ]);
            return null;
        });
    }
}
