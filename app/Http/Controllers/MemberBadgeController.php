<?php

namespace App\Http\Controllers;

use App\Models\Core\Badge;
use App\Models\Core\BadgeRequest;
use App\Models\Core\UserBadge;
use App\Models\UserEngagement\User;
use App\Models\UserEngagement\UserWallet;
use App\Services\Badges\BadgeService;
use Illuminate\Http\Request;

/** What members see: every badge, their own badges, requests and purchases. */
class MemberBadgeController extends Controller
{
    public function __construct(private BadgeService $service) {}

    public function index()
    {
        $user = auth()->user();
        if ($user) $this->service->evaluate($user);

        $held = $user ? UserBadge::current()->where('user_id', $user->id)->get()->keyBy('badge_id') : collect();
        $cache = [];
        $badges = Badge::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->reject(fn ($b) => $b->is_surprise && !$held->has($b->id));
        $progress = $user ? $badges->mapWithKeys(fn ($b) => [$b->id => $this->progress($user, $b, $held->get($b->id), $cache)]) : collect();

        return view('badges.index', [
            'groups' => $badges->groupBy(fn ($b) => $b->category ?: 'Badges'), 'held' => $held, 'progress' => $progress,
        ]);
    }

    public function show(int $id)
    {
        $badge = Badge::where('is_active', true)->findOrFail($id);
        $user = auth()->user();
        $held = $user ? UserBadge::current()->where('user_id', $user->id)->where('badge_id', $id)->first() : null;
        abort_if($badge->is_surprise && !$held, 404);
        $cache = [];
        $settings = $this->service->settings();

        return view('badges.show', [
            'badge' => $badge, 'held' => $held,
            'progress' => $user ? $this->progress($user, $badge, $held, $cache) : null,
            'holders' => UserBadge::current()->where('badge_id', $id)->where('is_hidden', false)->count(),
            'pending' => $user && BadgeRequest::where('user_id', $user->id)->where('badge_id', $id)->where('status', 'pending')->exists(),
            'canRequest' => $settings['requests'] && $badge->requestable && !$held,
            'canBuy' => $settings['selling'] && $badge->isSellable() && (!$held || $held->expires_at),
            'coins' => $user ? (int) UserWallet::where('user_id', $user->id)->value('coins') : 0,
            'metrics' => BadgeService::METRICS,
        ]);
    }

    /** Progress to the next level (or to earning it), from the first condition. */
    private function progress(User $user, Badge $badge, ?UserBadge $held, array &$cache): ?array
    {
        $rule = $badge->rules[0] ?? null;
        if (!$rule || $rule['metric'] === 'role') return null;

        $level = $held->level ?? 0;
        if ($badge->levels) {
            $next = $badge->levels[$level] ?? null;
            if (!$next) return null;
            [$target, $label] = [(int) $next['threshold'], $next['name']];
        } else {
            if ($held) return null;
            [$target, $label] = [(int) $rule['value'], $badge->name];
        }
        if ($target < 2) return null;

        $now = $cache[$rule['metric']] ??= $this->service->metric($user, $rule['metric']);
        return ['now' => min($now, $target), 'target' => $target, 'label' => $label,
            'metric' => strtolower(BadgeService::METRICS[$rule['metric']])];
    }

    public function member(string $username)
    {
        $member = User::where('username', $username)->firstOrFail();
        $rows = $this->service->ordered(UserBadge::current()->with('badge')->where('user_id', $member->id)
            ->where('is_hidden', false)->get()->filter(fn ($r) => $r->badge?->is_active));
        return view('badges.member', compact('member', 'rows'));
    }

    public function mine()
    {
        $this->service->evaluate(auth()->user());
        $rows = $this->service->ordered(UserBadge::current()->with('badge')->where('user_id', auth()->id())
            ->get()->filter(fn ($r) => $r->badge?->is_active));
        return view('badges.mine', compact('rows'));
    }

    public function saveMine(Request $request)
    {
        $data = $request->validate(['order' => 'required|array|max:500', 'order.*' => 'integer', 'hidden' => 'nullable|array']);
        $hidden = array_map('intval', $data['hidden'] ?? []);
        $rows = UserBadge::with('badge')->where('user_id', auth()->id())->get()->keyBy('id');

        foreach (array_values($data['order']) as $position => $id) {
            if ($row = $rows->get($id)) {
                $row->update(['position' => $position, 'is_hidden' => in_array($id, $hidden) && !$row->badge->always_show]);
            }
        }
        return back()->with('success', 'Your badges are saved.');
    }

    public function request(Request $request, int $id)
    {
        $badge = Badge::where('is_active', true)->where('requestable', true)->findOrFail($id);
        abort_unless($this->service->settings()['requests'], 404);

        $data = $request->validate([
            'note' => 'required|string|max:1000', 'files' => 'nullable|array|max:3',
            'files.*' => 'file|mimes:jpg,jpeg,png,webp,pdf|max:4096',
        ]);
        $userId = auth()->id();
        if (BadgeRequest::where('user_id', $userId)->where('badge_id', $id)->where('status', 'pending')->exists()
            || UserBadge::current()->where('user_id', $userId)->where('badge_id', $id)->exists()) {
            return back()->with('error', 'You already have this badge or a request waiting.');
        }

        // Proof files go to the private disk; only admins can download them.
        $files = collect($request->file('files', []))->map(fn ($f) => [
            'path' => $f->store('badge-proofs', 'local'), 'name' => basename($f->getClientOriginalName()),
        ])->values()->all();

        BadgeRequest::create(['user_id' => $userId, 'badge_id' => $badge->id, 'note' => $data['note'], 'files' => $files ?: null]);
        return back()->with('success', 'Request sent. You will get a notification when it is reviewed.');
    }

    public function buy(int $id)
    {
        $error = $this->service->buy(auth()->user(), Badge::findOrFail($id));
        return back()->with($error ? 'error' : 'success', $error ?: 'Badge bought.');
    }
}
