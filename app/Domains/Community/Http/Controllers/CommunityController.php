<?php

namespace App\Domains\Community\Http\Controllers;

use App\Domains\Blog\Models\Category as Topic;
use App\Domains\Community\Models\Community;
use App\Domains\Community\Models\CommunityAdmin;
use App\Domains\Community\Models\CommunityMember;
use App\Domains\Community\Models\CommunityPost;
use App\Domains\Community\Models\CommunityPostComment;
use App\Domains\Community\Models\CommunityPostLike;
use App\Http\Controllers\Controller;
use App\Jobs\CreateNotification;
use App\Services\ContentViews;
use App\Traits\SavesOptimizedThumbnail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommunityController extends Controller
{
    use SavesOptimizedThumbnail;

    public function index(Request $request)
    {
        $tab = $request->query('tab', 'all');
        $search = $request->query('q');
        $viewer = auth()->user();

        // members_count is a maintained counter column, not withCount() — see Community::members_count.
        $query = Community::visibleTo($viewer)->with('topic');

        if ($search) {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($request->filled('topic')) {
            $query->where('category_id', (int) $request->query('topic'));
        }

        if ($tab === 'mine' && $viewer) {
            $query->where(function ($q) use ($viewer) {
                $q->whereHas('admins', fn ($a) => $a->where('user_id', $viewer->id))
                  ->orWhereHas('members', fn ($m) => $m->where('user_id', $viewer->id)->where('status', 'approved'));
            });
        } elseif ($tab === 'featured') {
            $query->where('is_featured', true);
        }

        $communities = $query->orderByDesc('members_count')->paginate(12)->withQueryString();

        $topics = Topic::roots()->enabled()->orderBy('sort_order')->get();

        return view('communities.index', compact('communities', 'tab', 'search', 'topics'));
    }

    public function create()
    {
        abort_if(auth()->user()?->is_read_only, 403);

        $topics = Topic::roots()->enabled()->orderBy('sort_order')
            ->with(['children' => fn ($q) => $q->enabled()->orderBy('sort_order')])
            ->get()
            ->filter(fn (Topic $t) => $t->canBePostedToBy(auth()->user()));

        return view('communities.create', compact('topics'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'                   => 'required|string|max:120',
            'description'            => 'nullable|string|max:3000',
            'category_id'            => 'nullable|exists:categories,id',
            'privacy'                => 'required|in:public,closed,secret',
            'require_post_approval'  => 'nullable|boolean',
            'cover'                  => 'nullable|image|max:4096',
        ]);

        if (!empty($data['category_id'])) {
            $topic = Topic::find($data['category_id']);
            if (!$topic || !$topic->is_active) {
                throw ValidationException::withMessages(['category_id' => 'Pick a topic that is open to new posts.']);
            }
            if (!$topic->canBePostedToBy(auth()->user())) {
                throw ValidationException::withMessages(['category_id' => 'Only ' . lcfirst($topic->whoCanPostLabel()) . ' can create a community in ' . $topic->name_en . '.']);
            }
        }

        $slug = Str::slug($data['name']);
        $base = $slug ?: 'community';
        $i = 1;
        while (Community::where('slug', $slug)->exists()) { $slug = "{$base}-{$i}"; $i++; }

        $coverUrl = null;
        if ($request->hasFile('cover')) {
            $coverUrl = $this->saveOptimizedThumbnail($request->file('cover'), 'communities');
        }

        $community = DB::transaction(function () use ($data, $slug, $coverUrl) {
            $community = Community::create([
                'uuid'                   => Str::uuid(),
                'name'                   => $data['name'],
                'slug'                   => $slug,
                'description'            => $data['description'] ?? null,
                'category_id'            => $data['category_id'] ?? null,
                'created_by_id'          => auth()->id(),
                'privacy'                => $data['privacy'],
                'require_post_approval'  => $request->boolean('require_post_approval'),
                'cover_url'              => $coverUrl,
                'members_count'          => 1,
            ]);

            CommunityAdmin::create(['community_id' => $community->id, 'user_id' => auth()->id(), 'role' => 'admin']);
            CommunityMember::create(['community_id' => $community->id, 'user_id' => auth()->id(), 'status' => 'approved']);

            return $community;
        });

        return redirect("/communities/{$community->slug}")->with('success', 'Community created!');
    }

    public function show(Request $request, string $slug)
    {
        $community = Community::where('slug', $slug)->with(['topic', 'admins.user'])->firstOrFail();
        $viewer = auth()->user();

        abort_unless($community->isVisibleTo($viewer), 403, 'This community is private.');

        if (ContentViews::record('community', $community->id, $request)) {
            $community->increment('view_count');
        }

        $membershipStatus = $community->membershipStatusFor($viewer);
        $isAdminOrMod = $community->isAdminOrMod($viewer);
        $canPost = $community->canPost($viewer);

        $posts = CommunityPost::where('community_id', $community->id)
            ->when(!$isAdminOrMod, fn ($q) => $q->where(function ($qq) use ($viewer) {
                $qq->where('status', 'published');
                if ($viewer) {
                    $qq->orWhere('user_id', $viewer->id);
                }
            }))
            ->where('is_spam_hidden', false)
            ->with(['author', 'comments.user'])
            ->withCount('comments')
            ->latest()
            ->paginate(15);

        $pendingMembers = $isAdminOrMod
            ? CommunityMember::where('community_id', $community->id)->where('status', 'pending')->with('user')->latest()->get()
            : collect();

        return view('communities.show', compact(
            'community', 'posts', 'membershipStatus', 'isAdminOrMod', 'canPost', 'pendingMembers'
        ));
    }

    public function join(string $slug)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        $user = auth()->user();

        abort_if($community->membershipStatusFor($user) !== null, 422);

        $status = $community->privacy === 'public' ? 'approved' : 'pending';

        CommunityMember::create(['community_id' => $community->id, 'user_id' => $user->id, 'status' => $status]);

        if ($status === 'approved') {
            $community->increment('members_count');
            return back()->with('success', 'You joined ' . $community->name . '.');
        }

        foreach ($community->admins as $admin) {
            CreateNotification::dispatch($admin->user_id, 'community_join_request', [
                'title'   => 'New join request',
                'message' => $user->name . ' wants to join ' . $community->name,
                'url'     => "/communities/{$community->slug}",
            ]);
        }

        return back()->with('success', 'Your request to join has been sent for approval.');
    }

    public function leave(string $slug)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        $user = auth()->user();

        $adminCount = $community->admins()->count();
        $isAdmin = $community->isAdminOrMod($user);

        if ($isAdmin && $adminCount <= 1) {
            return back()->with('error', "You're the only admin — promote someone else before leaving.");
        }

        DB::transaction(function () use ($community, $user) {
            $member = CommunityMember::where('community_id', $community->id)->where('user_id', $user->id)->first();
            if ($member) {
                if ($member->status === 'approved') {
                    $community->decrement('members_count');
                }
                $member->delete();
            }
            CommunityAdmin::where('community_id', $community->id)->where('user_id', $user->id)->delete();
        });

        return redirect('/communities')->with('success', 'You left ' . $community->name . '.');
    }

    public function approveMember(string $slug, int $userId)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        abort_unless($community->isAdminOrMod(auth()->user()), 403);

        $member = CommunityMember::where('community_id', $community->id)->where('user_id', $userId)->where('status', 'pending')->firstOrFail();
        $member->update(['status' => 'approved']);
        $community->increment('members_count');

        CreateNotification::dispatch($userId, 'community_join_approved', [
            'title'   => 'Request approved',
            'message' => 'You\'re now a member of ' . $community->name . '.',
            'url'     => "/communities/{$community->slug}",
        ]);

        return back()->with('success', 'Member approved.');
    }

    public function rejectMember(string $slug, int $userId)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        abort_unless($community->isAdminOrMod(auth()->user()), 403);

        CommunityMember::where('community_id', $community->id)->where('user_id', $userId)->where('status', 'pending')->delete();

        return back()->with('success', 'Request rejected.');
    }

    public function storePost(Request $request, string $slug)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        $user = auth()->user();

        abort_unless($community->canPost($user), 403, 'Join this community to post.');

        $data = $request->validate(['body' => 'required|string|max:5000']);

        $status = $community->require_post_approval && !$community->isAdminOrMod($user) ? 'pending' : 'published';

        $post = CommunityPost::create([
            'uuid'         => Str::uuid(),
            'community_id' => $community->id,
            'user_id'      => $user->id,
            'body'         => $data['body'],
            'status'       => $status,
        ]);

        if ($status === 'published') {
            $community->increment('posts_count');
        } else {
            foreach ($community->admins as $admin) {
                CreateNotification::dispatch($admin->user_id, 'community_post_pending', [
                    'title'   => 'Post awaiting approval',
                    'message' => $user->name . ' posted in ' . $community->name,
                    'url'     => "/communities/{$community->slug}",
                ]);
            }
        }

        return back()->with('success', $status === 'published' ? 'Posted!' : 'Your post is awaiting approval.');
    }

    public function approvePost(string $slug, int $postId)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        abort_unless($community->isAdminOrMod(auth()->user()), 403);

        $post = CommunityPost::where('community_id', $community->id)->where('id', $postId)->where('status', 'pending')->firstOrFail();
        $post->update(['status' => 'published']);
        $community->increment('posts_count');

        return back()->with('success', 'Post approved.');
    }

    public function rejectPost(string $slug, int $postId)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        abort_unless($community->isAdminOrMod(auth()->user()), 403);

        CommunityPost::where('community_id', $community->id)->where('id', $postId)->where('status', 'pending')
            ->update(['status' => 'rejected']);

        return back()->with('success', 'Post rejected.');
    }

    public function destroyPost(string $slug, int $postId)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        $post = CommunityPost::where('community_id', $community->id)->where('id', $postId)->firstOrFail();

        abort_unless($post->user_id === auth()->id() || $community->isAdminOrMod(auth()->user()), 403);

        if ($post->status === 'published') {
            $community->decrement('posts_count');
        }
        $post->delete();

        return back()->with('success', 'Post deleted.');
    }

    public function toggleLike(int $postId)
    {
        $post = CommunityPost::findOrFail($postId);
        $user = auth()->user();

        $like = CommunityPostLike::where('community_post_id', $post->id)->where('user_id', $user->id)->first();

        if ($like) {
            $like->delete();
            $post->decrement('likes_count');
            $liked = false;
        } else {
            CommunityPostLike::create(['community_post_id' => $post->id, 'user_id' => $user->id]);
            $post->increment('likes_count');
            $liked = true;
        }

        return response()->json(['liked' => $liked, 'likes_count' => $post->fresh()->likes_count]);
    }

    public function storeComment(Request $request, int $postId)
    {
        $post = CommunityPost::with('community')->findOrFail($postId);
        abort_unless($post->community->canPost(auth()->user()), 403);

        $data = $request->validate(['body' => 'required|string|max:2000']);

        CommunityPostComment::create(['community_post_id' => $post->id, 'user_id' => auth()->id(), 'body' => $data['body']]);
        $post->increment('comments_count');

        if ($post->user_id !== auth()->id()) {
            CreateNotification::dispatch($post->user_id, 'community_post_comment', [
                'title'   => 'New comment',
                'message' => auth()->user()->name . ' commented on your post in ' . $post->community->name,
                'url'     => "/communities/{$post->community->slug}",
            ]);
        }

        return back()->with('success', 'Comment added.');
    }

    public function settings(string $slug)
    {
        $community = Community::where('slug', $slug)->with(['admins.user', 'topic'])->firstOrFail();
        abort_unless($community->isAdminOrMod(auth()->user()), 403);

        $topics = Topic::roots()->enabled()->orderBy('sort_order')->get();

        return view('communities.settings', compact('community', 'topics'));
    }

    public function updateSettings(Request $request, string $slug)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        $role = $community->adminRoleFor(auth()->user());
        abort_unless(in_array($role, ['admin', 'moderator'], true), 403);

        $data = $request->validate([
            'name'                  => 'required|string|max:120',
            'description'           => 'nullable|string|max:3000',
            'category_id'           => 'nullable|exists:categories,id',
            'privacy'               => 'required|in:public,closed,secret',
            'require_post_approval' => 'nullable|boolean',
            'cover'                 => 'nullable|image|max:4096',
        ]);

        $coverUrl = $community->cover_url;
        if ($request->hasFile('cover')) {
            $coverUrl = $this->saveOptimizedThumbnail($request->file('cover'), 'communities');
        }

        $community->update([
            'name'                  => $data['name'],
            'description'           => $data['description'] ?? null,
            'category_id'           => $data['category_id'] ?? null,
            'privacy'               => $data['privacy'],
            'require_post_approval' => $request->boolean('require_post_approval'),
            'cover_url'             => $coverUrl,
        ]);

        return back()->with('success', 'Community settings updated.');
    }

    public function setAdminRole(Request $request, string $slug, int $userId)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        abort_unless($community->adminRoleFor(auth()->user()) === 'admin', 403);

        $data = $request->validate(['role' => 'required|in:admin,moderator,editor']);

        abort_unless(
            CommunityMember::where('community_id', $community->id)->where('user_id', $userId)->where('status', 'approved')->exists(),
            422
        );

        CommunityAdmin::updateOrCreate(
            ['community_id' => $community->id, 'user_id' => $userId],
            ['role' => $data['role']]
        );

        return back()->with('success', 'Role updated.');
    }

    public function removeAdmin(string $slug, int $userId)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        abort_unless($community->adminRoleFor(auth()->user()) === 'admin', 403);
        abort_if($userId === auth()->id(), 422, "Leave the community to step down, don't remove yourself here.");

        CommunityAdmin::where('community_id', $community->id)->where('user_id', $userId)->delete();

        return back()->with('success', 'Removed as admin.');
    }
}
