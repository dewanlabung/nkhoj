<?php

namespace App\Domains\Account\Http\Controllers;

use App\Domains\Account\Services\BlockService;
use App\Domains\Account\Services\FollowService;
use App\Domains\Admin\Services\CustomFieldValues;
use App\Http\Controllers\Controller;
use App\Models\MediaContent\Story;
use App\Models\MediaContent\StoryHighlight;
use App\Models\UserEngagement\User;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(private FollowService $followService, private BlockService $blockService) {}

    public function show(string $username)
    {
        $user   = User::where('username', $username)->firstOrFail();
        $viewer = auth()->user();

        // The blocker still needs to reach the profile to manage the block (unblock);
        // the blocked side gets nothing — existence isn't revealed, same as a poll or
        // post the viewer may not see.
        if ($viewer && $viewer->hasBlocked($user->id)) {
            return view('profile.blocked', ['user' => $user]);
        }
        abort_if($viewer && $user->hasBlocked($viewer->id), 404);

        if (!$user->isVisibleTo($viewer)) {
            $isRequested = $viewer ? $viewer->hasPendingFollowRequestTo($user->id) : false;
            return view('profile.private', [
                'user'          => $user,
                'followerCount' => $user->followers()->count(),
                'isRequested'   => $isRequested,
            ]);
        }

        $posts = $user->posts()
            ->withoutBody()
            ->with(['category', 'tags'])
            ->published()
            ->visibleTo(auth()->user())
            ->latest('published_at')
            ->paginate(12);

        $followerCount  = $user->followers()->count();
        $followingCount = $user->following()->count();
        $totalViews     = $user->posts()->published()->sum('view_count');
        $isFollowing    = auth()->check()
            ? auth()->user()->following()->where('following_id', $user->id)->exists()
            : false;

        $followerUsers  = $user->followers()->select('users.id', 'users.name', 'users.username', 'users.avatar_url')->limit(6)->get();
        $followingUsers = $user->following()->select('users.id', 'users.name', 'users.username', 'users.avatar_url')->limit(6)->get();

        $activeStories = Story::where('user_id', $user->id)->active()->latest()->get();
        $highlights    = StoryHighlight::with(['stories' => fn($q) => $q->active()])
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        $categoryBreakdown = $user->posts()
            ->published()
            ->selectRaw('category_id, count(*) as total')
            ->groupBy('category_id')
            ->with('category')
            ->get()
            ->map(fn($row) => ['name' => $row->category?->name_ne ?? $row->category?->name_en ?? 'Uncategorized', 'slug' => $row->category?->slug, 'count' => (int) $row->total])
            ->sortByDesc('count')
            ->values();

        $customFields = CustomFieldValues::forDisplay($user, 'user');

        return view('profile.show', compact(
            'user', 'posts', 'followerCount', 'followingCount', 'totalViews',
            'isFollowing', 'followerUsers', 'followingUsers', 'categoryBreakdown',
            'activeStories', 'highlights', 'customFields'
        ));
    }

    public function follow(Request $request, int $userId)
    {
        if (!auth()->check()) {
            return response()->json(['error' => 'Login required'], 401);
        }

        if (auth()->id() === $userId) {
            return response()->json(['error' => 'Cannot follow yourself'], 422);
        }

        $action = $this->followService->toggle(auth()->user(), $userId);
        if ($action === 'blocked') {
            return response()->json(['error' => 'Not available.'], 422);
        }
        $count  = $this->followService->followerCount($userId);

        return response()->json(compact('action', 'count'));
    }

    public function followRequests()
    {
        $requesters = auth()->user()->pendingFollowRequests()
            ->select('users.id', 'users.name', 'users.username', 'users.avatar_url')
            ->latest('followers.created_at')
            ->get();

        return view('account.follow-requests', compact('requesters'));
    }

    public function approveFollowRequest(int $requesterId)
    {
        $this->followService->approve(auth()->user(), $requesterId);
        return back()->with('success', 'Follow request approved.');
    }

    public function declineFollowRequest(int $requesterId)
    {
        $this->followService->decline(auth()->user(), $requesterId);
        return back()->with('success', 'Follow request declined.');
    }

    public function block(Request $request, int $userId)
    {
        if (auth()->id() === $userId) {
            return back()->with('error', 'Cannot block yourself.');
        }

        $this->blockService->block(auth()->user(), $userId);

        return back()->with('success', 'Account blocked.');
    }

    public function unblock(Request $request, int $userId)
    {
        $this->blockService->unblock(auth()->user(), $userId);

        return back()->with('success', 'Account unblocked.');
    }

    public function blockedUsers()
    {
        $blocked = $this->blockService->blockedByMe(auth()->user());

        return view('account.blocked-users', compact('blocked'));
    }
}
