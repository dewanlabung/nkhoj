<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Models\UserEngagement\User;
use App\Services\SpamGuard\SpamGuardService;
use Illuminate\Http\Request;

/**
 * Account-level moderation: Suspected / Spammer status and read-only
 * enforcement. AI Spam Guard acts through this; it also exists on its own
 * for staff to use directly.
 */
class SpamControlController extends BaseAdminController
{
    public function __construct(private SpamGuardService $spamGuard)
    {
    }

    public function index(Request $request)
    {
        $this->requireAdmin();

        $status = $request->get('status', 'flagged');

        $users = User::query()
            ->when($status === 'flagged', fn ($q) => $q->where('spam_status', '!=', 'regular'))
            ->when($status !== 'flagged' && $status !== 'all', fn ($q) => $q->where('spam_status', $status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%' . $request->search . '%')
                ->orWhere('username', 'like', '%' . $request->search . '%')
                ->orWhere('email', 'like', '%' . $request->search . '%')))
            ->orderByDesc('spam_status_at')
            ->paginate(25)
            ->withQueryString();

        $counts = [
            'suspected' => User::where('spam_status', 'suspected')->count(),
            'spammer'   => User::where('spam_status', 'spammer')->count(),
            'read_only' => User::where('is_read_only', true)->count(),
        ];

        return view('admin.spam-control.index', compact('users', 'status', 'counts'));
    }

    public function markSuspected(int $id)
    {
        $this->requireAdmin();
        $this->spamGuard->markSuspected(User::findOrFail($id));
        return back()->with('success', 'Account marked as Suspected.');
    }

    public function markSpammer(int $id)
    {
        $this->requireAdmin();
        $this->spamGuard->markSpammer(User::findOrFail($id));
        return back()->with('success', 'Account marked as Spammer.');
    }

    public function markRegular(int $id)
    {
        $this->requireAdmin();
        $this->spamGuard->markRegular(User::findOrFail($id));
        return back()->with('success', 'Account restored to Regular.');
    }

    public function toggleReadOnly(int $id)
    {
        $this->requireAdmin();
        $user = User::findOrFail($id);
        $user->update(['is_read_only' => !$user->is_read_only]);
        return back()->with('success', $user->is_read_only ? 'Account set to read-only.' : 'Read-only removed.');
    }
}
