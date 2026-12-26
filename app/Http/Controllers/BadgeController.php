<?php

namespace App\Http\Controllers;

use App\Models\Core\Badge;
use App\Models\Core\BadgeLog;
use App\Models\Core\BadgeRequest;
use App\Models\Core\UserBadge;
use App\Models\UserEngagement\User;
use App\Services\Badges\BadgeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Admin side of the Badges module. */
class BadgeController extends Controller
{
    public function __construct(private BadgeService $badges) {}

    public static function icons(): array
    {
        return [
            'none'        => '',
            'award'       => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C8.686 2 6 4.686 6 8s2.686 6 6 6 6-2.686 6-6-2.686-6-6-6zm0 10c-2.206 0-4-1.794-4-4s1.794-4 4-4 4 1.794 4 4-1.794 4-4 4zm-1 4v6l1-1 1 1v-6c-.33.04-.66.06-1 .06s-.67-.02-1-.06z"/></svg>',
            'crown'       => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm2 3a1 1 0 000 2h10a1 1 0 000-2H7z"/></svg>',
            'flame'       => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 23a7.5 7.5 0 01-5.138-12.963C8.204 8.774 11.5 6.5 11 1.5c6 4 9 8 3 14 1 0 2.5 0 3-1.5.5 1.5.5 2.5.5 3 0 2.485-2.015 6-5.5 6z"/></svg>',
            'diamond'     => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M6.5 2h11l4.5 6-10 14L2 8l4.5-6zm1.25 2L5 7h14l-2.75-3h-8.5zM4.06 9L12 20.39 19.94 9H4.06z"/></svg>',
            'star'        => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>',
            'target'      => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.477 2 2 6.477 2 12s4.477 10 10 10 10-4.477 10-10S17.523 2 12 2zm0 18a8 8 0 110-16 8 8 0 010 16zm0-12a4 4 0 100 8 4 4 0 000-8zm0 6a2 2 0 110-4 2 2 0 010 4z"/></svg>',
            'ghost'       => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a8 8 0 018 8v12l-3-3-3 3-3-3-3 3-3-3-3 3V10A8 8 0 0112 2zm0 2a6 6 0 00-6 6v10l1-1 3 3 3-3 3 3 3-3 1 1V10a6 6 0 00-6-6zm-2 7a1 1 0 110 2 1 1 0 010-2zm4 0a1 1 0 110 2 1 1 0 010-2z"/></svg>',
            'shield-check'=> '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm-2 11l-2-2 1.41-1.41L10 9.17l4.59-4.58L16 6l-6 6z"/></svg>',
            'shield'      => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg>',
            'group'       => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg>',
            'trophy'      => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M19 5h-2V3H7v2H5c-1.1 0-2 .9-2 2v1c0 2.55 1.92 4.63 4.39 4.94A5.01 5.01 0 0011 15.9V18H9v2h6v-2h-2v-2.1a5.01 5.01 0 003.61-2.96C19.08 12.63 21 10.55 21 8V7c0-1.1-.9-2-2-2zM5 8V7h2v3.82C5.86 10.4 5 9.3 5 8zm14 0c0 1.3-.86 2.4-2 2.82V7h2v1z"/></svg>',
            'bolt'        => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M7 2v11h3v9l7-12h-4l4-8z"/></svg>',
            'user'        => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>',
            'coffee'      => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M2 21h18v-2H2v2zm2-4h14l1-9H3l1 9zm9-15c-1.1 0-2 .9-2 2v4h2V4c0-.55.45-1 1-1s1 .45 1 1v3h2V4c0-2.21-1.79-4-4-4zm3 7H8V6h2v1h4V6h2v3z"/></svg>',
            'gear'        => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M19.14 12.94c.04-.3.06-.61.06-.94s-.02-.64-.07-.94l2.03-1.58a.49.49 0 00.12-.61l-1.92-3.32a.49.49 0 00-.59-.22l-2.39.96a6.97 6.97 0 00-1.62-.94l-.36-2.54A.484.484 0 0014 2h-4c-.25 0-.46.18-.49.42l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87a.48.48 0 00.12.61l2.03 1.58c-.05.3-.09.63-.09.94s.02.64.07.94l-2.03 1.58a.49.49 0 00-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.37 1.04.7 1.62.94l.36 2.54c.05.24.24.41.49.41h4c.25 0 .46-.18.49-.42l.36-2.54c.59-.24 1.13-.57 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32a.48.48 0 00-.12-.61l-2.01-1.58zM12 15.6c-1.98 0-3.6-1.62-3.6-3.6s1.62-3.6 3.6-3.6 3.6 1.62 3.6 3.6-1.62 3.6-3.6 3.6z"/></svg>',
            'camera'      => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 4h8l2 3h4v13H2V7h4zm4 5a4.5 4.5 0 100 9 4.5 4.5 0 000-9z"/></svg>',
            'heart'       => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 21C7 17 3 13.500 3 9a4.500 4.500 0 019-1.500A4.500 4.500 0 0121 9c0 4.500-4 8-9 12z"/></svg>',
            'pencil'      => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M3 17l11-11 4 4L7 21H3zM15.500 4.500l2-2 4 4-2 2z"/></svg>',
            'chat'        => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M3 4h18v13H10l-5 4v-4H3z"/></svg>',
            'calendar'    => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 2h2v2h8V2h2v2h3v17H3V4h3zM5 10v9h14v-9z"/></svg>',
            'check'       => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M9 19l-6-6 2.500-2.500L9 14l9.500-9.500L21 7z"/></svg>',
        ];
    }

    /** Editors may design badges; everything that touches members is admin only. */
    private function requireAdmin(bool $adminOnly = true): void
    {
        abort_unless(auth()->check() && in_array(auth()->user()->role, $adminOnly ? ['admin'] : ['admin', 'editor']), 403);
    }

    public function index()
    {
        $this->requireAdmin(false);
        $badges = Badge::withCount('holders')->orderBy('sort_order')->orderBy('id')->get();
        $stats = [
            'Active badges'       => $badges->where('is_active', true)->count() . ' / ' . $badges->count(),
            'Members with badges' => UserBadge::current()->distinct()->count('user_id'),
            'Awarded this month'  => BadgeLog::where('action', 'awarded')->where('created_at', '>=', now()->startOfMonth())->count(),
            'Pending requests'    => BadgeRequest::where('status', 'pending')->count(),
        ];
        $latest = BadgeLog::with(['user', 'badge'])->where('action', 'awarded')->latest('id')->limit(8)->get();

        return view('admin.badges.index', compact('badges', 'stats', 'latest'));
    }

    public function create()
    {
        $this->requireAdmin(false);
        return $this->form(new Badge(['color' => '#6366f1', 'color2' => '#ec4899', 'icon' => 'star', 'shape' => 'circle',
            'finish' => 'solid', 'is_active' => true, 'notify_award' => true, 'keep_earned' => true, 'rule_match' => 'all']));
    }

    public function edit(int $id)
    {
        $this->requireAdmin(false);
        return $this->form(Badge::findOrFail($id));
    }

    private function form(Badge $badge)
    {
        return view('admin.badges.form', ['badge' => $badge, 'icons' => self::icons(), 'metrics' => BadgeService::METRICS,
            'categories' => Badge::whereNotNull('category')->distinct()->pluck('category')]);
    }

    public function store(Request $request)
    {
        $this->requireAdmin(false);
        $data = $this->validated($request);
        $data['sort_order'] ??= Badge::max('sort_order') + 1;
        $badge = Badge::create($data);
        return redirect('/admin/badges/' . $badge->id . '/edit')->with('success', 'Badge created.');
    }

    public function update(Request $request, int $id)
    {
        $this->requireAdmin(false);
        $badge = Badge::findOrFail($id);
        $data = $this->validated($request, $badge);
        $data['sort_order'] ??= $badge->sort_order;
        $badge->update($data);
        return back()->with('success', 'Badge saved.');
    }

    private function validated(Request $request, ?Badge $badge = null): array
    {
        $color = ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $data = $request->validate([
            'name' => 'required|string|max:80', 'name_ne' => 'nullable|string|max:80',
            'category' => 'nullable|string|max:60', 'description' => 'nullable|string|max:500',
            'how_to_get' => 'nullable|string|max:500',
            'icon' => ['nullable', Rule::in(array_keys(self::icons()))],
            'shape' => ['required', Rule::in(array_keys(Badge::SHAPES))],
            'finish' => ['required', Rule::in(Badge::FINISHES)],
            'color' => ['required', ...array_slice($color, 1)], 'color2' => $color,
            'image' => 'nullable|file|mimes:png,webp|max:512', 'remove_image' => 'nullable|boolean',
            'rule_match' => 'required|in:all,any',
            'rules' => 'nullable|array|max:8',
            'rules.*.metric' => ['required', Rule::in(array_keys(BadgeService::METRICS))],
            'rules.*.value' => 'required|string|max:40',
            'levels' => 'nullable|array|max:5',
            'levels.*.name' => 'required|string|max:30', 'levels.*.color' => ['required', $color[1]],
            'levels.*.threshold' => 'required|integer|min:1',
            'request_hint' => 'nullable|string|max:300',
            'price_coins' => 'nullable|integer|min:0|max:1000000', 'duration_days' => 'nullable|integer|min:0|max:3650',
            'award_message' => 'nullable|string|max:300', 'removal_message' => 'nullable|string|max:300',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        foreach (['is_active', 'keep_earned', 'requestable', 'notify_award', 'notify_removal', 'always_show', 'is_surprise'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['price_coins'] = (int) ($data['price_coins'] ?? 0);
        $data['duration_days'] = (int) ($data['duration_days'] ?? 0);
        $data['rules'] = array_values($data['rules'] ?? []) ?: null;
        $data['levels'] = $data['rules'] && $data['rules'][0]['metric'] !== 'role'
            ? (collect($data['levels'] ?? [])->sortBy(fn ($l) => (int) $l['threshold'])->values()->all() ?: null)
            : null;

        if ($request->boolean('remove_image') || $request->hasFile('image')) {
            if ($badge?->image_path) Storage::disk('public')->delete($badge->image_path);
            $data['image_path'] = $request->hasFile('image') ? $request->file('image')->store('badge-art', 'public') : null;
        }
        unset($data['image'], $data['remove_image']);

        return $data;
    }

    public function destroy(int $id)
    {
        $this->requireAdmin(false);
        $badge = Badge::findOrFail($id);
        if ($badge->image_path) Storage::disk('public')->delete($badge->image_path);
        BadgeRequest::where('badge_id', $id)->get()
            ->each(fn ($r) => Storage::disk('local')->delete(array_column($r->files ?? [], 'path')));
        $badge->delete();
        return redirect('/admin/badges')->with('success', 'Badge deleted.');
    }

    public function starter()
    {
        $this->requireAdmin(false);
        foreach (config('badges.starter') as $i => $badge) {
            Badge::firstOrCreate(['name' => $badge['name']], $badge + ['is_active' => false, 'sort_order' => $i + 1]);
        }
        return back()->with('success', 'Starter badges added, switched off. Review each one, then turn it on.');
    }

    public function toggle(int $id)
    {
        $this->requireAdmin(false);
        $badge = Badge::findOrFail($id);
        $badge->update(['is_active' => !$badge->is_active]);
        return back()->with('success', $badge->name . ($badge->is_active ? ' is on.' : ' is off.'));
    }

    /** One batch of the "check everyone" button, for hosts without a cron job. */
    public function checkAll()
    {
        $this->requireAdmin();
        $this->badges->expire();
        $after = Cache::get('badge_check_after', 0);
        $users = User::where('is_banned', false)->where('id', '>', $after)->orderBy('id')->limit(100)->get();
        $rules = Badge::where('is_active', true)->whereNotNull('rules')->get();
        $users->each(fn ($user) => $this->badges->evaluate($user, $rules));

        if ($users->count() < 100) {
            Cache::forget('badge_check_after');
            return back()->with('success', 'All members have been checked.');
        }
        Cache::put('badge_check_after', $users->last()->id, 3600);
        $left = User::where('is_banned', false)->where('id', '>', $users->last()->id)->count();
        return back()->with('success', "Checked 100 members. {$left} left — press the button again.");
    }

    // ── Members ──────────────────────────────────────────────────

    public function members(Request $request)
    {
        $this->requireAdmin();
        $member = null;
        $held = collect();
        $matches = collect();

        if ($q = trim((string) $request->query('q'))) {
            $matches = User::where('username', $q)->orWhere('name', 'like', '%' . $q . '%')
                ->orWhere('username', 'like', '%' . $q . '%')->limit(10)->get();
        }
        if ($id = $request->integer('user')) {
            $member = User::findOrFail($id);
            $held = UserBadge::with('badge')->where('user_id', $id)->get();
        }

        return view('admin.badges.members', [
            'member' => $member, 'held' => $held, 'matches' => $matches,
            'badges' => Badge::orderBy('name')->get(),
            'roles' => User::distinct()->pluck('role')->filter(),
        ]);
    }

    public function bulk(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'badge_id' => 'required|exists:badges,id', 'action' => 'required|in:give,remove',
            'target' => 'required|in:usernames,role,pro', 'usernames' => 'required_if:target,usernames|nullable|string|max:40000',
            'role' => 'required_if:target,role|nullable|string|max:40',
            'level' => 'nullable|integer|min:1|max:5', 'ends_on' => 'nullable|date|after:today', 'note' => 'nullable|string|max:300',
        ]);
        $badge = Badge::findOrFail($data['badge_id']);

        $query = User::query();
        if ($data['target'] === 'usernames') {
            $names = collect(preg_split('/[\s,]+/', $data['usernames']))->map(fn ($n) => ltrim($n, '@'))->filter()->unique()->take(1000);
            $query->whereIn('username', $names);
        } elseif ($data['target'] === 'role') {
            $query->where('role', $data['role']);
        } else {
            $query->whereIn('id', \DB::table('subscriptions')->where('status', 'active')
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->select('user_id'));
        }

        $options = [
            'actor_id' => auth()->id(), 'note' => $data['note'] ?? null, 'notify' => $request->boolean('notify'),
            'expires_at' => empty($data['ends_on']) ? null : \Carbon\Carbon::parse($data['ends_on'])->endOfDay(),
        ];
        if ($badge->levels) $options['level'] = min((int) ($data['level'] ?? 1), count($badge->levels));

        $count = 0;
        set_time_limit(300);
        $query->chunkById(200, function ($users) use ($badge, $data, $options, &$count) {
            foreach ($users as $user) {
                $data['action'] === 'give'
                    ? $this->badges->award($user, $badge, 'manual', $options)
                    : $this->badges->remove($user, $badge, 'manual', $options);
                $count++;
            }
        });

        return back()->with('success', ($data['action'] === 'give' ? 'Gave' : 'Removed') . " {$badge->name}: {$count} member(s).");
    }

    // ── Requests ─────────────────────────────────────────────────

    public function requests(Request $request)
    {
        $this->requireAdmin();
        $status = in_array($request->query('status'), ['approved', 'rejected']) ? $request->query('status') : 'pending';
        $requests = BadgeRequest::with(['user', 'badge'])->where('status', $status)->latest()->paginate(20)->withQueryString();
        return view('admin.badges.requests', compact('requests', 'status'));
    }

    public function decide(Request $request, int $id)
    {
        $this->requireAdmin();
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'nullable|string|max:300']);
        $item = BadgeRequest::with(['user', 'badge'])->where('status', 'pending')->findOrFail($id);
        $approved = $data['decision'] === 'approve';

        $item->update(['status' => $approved ? 'approved' : 'rejected', 'reason' => $data['reason'] ?? null,
            'decided_by' => auth()->id(), 'decided_at' => now()]);

        if ($approved) {
            $this->badges->award($item->user, $item->badge, 'request', ['actor_id' => auth()->id()]);
        } else {
            $this->badges->notify($item->user, $item->badge,
                'Your request for {badge_name} was not approved.' . ($item->reason ? ' Reason: ' . $item->reason : ''));
        }
        return back()->with('success', $approved ? 'Request approved.' : 'Request rejected.');
    }

    public function proof(int $id, int $index)
    {
        $this->requireAdmin();
        $file = BadgeRequest::findOrFail($id)->files[$index] ?? null;
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);
        return Storage::disk('local')->download($file['path'], $file['name'], ['X-Content-Type-Options' => 'nosniff']);
    }

    // ── History, sales, settings ─────────────────────────────────

    public function history(Request $request)
    {
        $this->requireAdmin();
        $sales = $request->boolean('sales');
        $logs = BadgeLog::with(['user', 'badge'])->when($sales, fn ($q) => $q->where('source', 'purchase')->where('coins', '>', 0))
            ->latest('id')->paginate(30)->withQueryString();
        return view('admin.badges.history', compact('logs', 'sales'));
    }

    public function salesCsv()
    {
        $this->requireAdmin();
        // A leading =, +, - or @ would run as a formula in a spreadsheet.
        $safe = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : $v;

        return response()->streamDownload(function () use ($safe) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Member', 'Username', 'Badge', 'Coins']);
            BadgeLog::with(['user', 'badge'])->where('source', 'purchase')->where('coins', '>', 0)->chunkById(500, function ($logs) use ($out, $safe) {
                foreach ($logs as $log) {
                    fputcsv($out, [$log->created_at, $safe($log->user?->name), $safe($log->user?->username), $safe($log->badge?->name), $log->coins]);
                }
            });
            fclose($out);
        }, 'badge-sales.csv', ['Content-Type' => 'text/csv']);
    }

    public function settings()
    {
        $this->requireAdmin();
        return view('admin.badges.settings', ['settings' => $this->badges->settings()]);
    }

    public function saveSettings(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate(['max' => 'required|integer|min:1|max:10', 'places' => 'nullable|array',
            'places.*' => Rule::in(array_keys(BadgeService::PLACES))]);
        $this->badges->saveSettings(['max' => (int) $data['max'], 'places' => $data['places'] ?? [],
            'requests' => $request->boolean('requests'), 'selling' => $request->boolean('selling')]);
        return back()->with('success', 'Settings saved.');
    }
}
