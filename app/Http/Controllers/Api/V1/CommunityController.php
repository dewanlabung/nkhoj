<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Community\Models\Community;
use App\Domains\Community\Models\CommunityAdmin;
use App\Domains\Community\Models\CommunityMember;
use App\Domains\Community\Models\CommunityPost;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CommunityController extends ContentController
{
    public function index(Request $request)
    {
        $query = Community::where('privacy', 'public')
            ->select('id', 'uuid', 'name', 'slug', 'description', 'category_id', 'privacy', 'cover_url', 'icon_url', 'members_count', 'posts_count', 'is_featured');

        if ($s = $request->query('q')) {
            $query->where('name', 'like', "%{$s}%");
        }

        return $this->paged($query->orderByDesc('members_count'));
    }

    public function show(string $slug)
    {
        $community = Community::where('slug', $slug)->with('topic')->firstOrFail();
        abort_unless($community->isVisibleTo(request()->user()), 403, 'This community is private.');

        return $this->one($community);
    }

    public function mine(Request $request)
    {
        $userId = $request->user()->id;

        return $this->paged(Community::whereHas('members', fn ($q) => $q->where('user_id', $userId)->where('status', 'approved'))->latest('id'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'                  => 'required|string|max:120',
            'description'           => 'nullable|string|max:3000',
            'category_id'           => 'nullable|exists:categories,id',
            'privacy'               => 'required|in:public,closed,secret',
            'require_post_approval' => 'nullable|boolean',
            'cover'                 => 'nullable|image|max:4096',
        ]);

        $community = DB::transaction(function () use ($data, $request) {
            $community = Community::create([
                'uuid'                  => Str::uuid(),
                'name'                  => $data['name'],
                'slug'                  => $this->slug('communities', $data['name'], 'community'),
                'description'           => $data['description'] ?? null,
                'category_id'           => $data['category_id'] ?? null,
                'created_by_id'         => $request->user()->id,
                'privacy'               => $data['privacy'],
                'require_post_approval' => (bool) ($data['require_post_approval'] ?? false),
                'cover_url'             => $this->image('cover', 'communities'),
                'members_count'         => 1,
            ]);

            CommunityAdmin::create(['community_id' => $community->id, 'user_id' => $request->user()->id, 'role' => 'admin']);
            CommunityMember::create(['community_id' => $community->id, 'user_id' => $request->user()->id, 'status' => 'approved']);

            return $community;
        });

        return $this->one($community->only('id', 'slug'), 201);
    }

    public function join(Request $request, string $slug)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        $user = $request->user();

        abort_if($community->membershipStatusFor($user) !== null, 422, 'Already a member or pending.');

        $status = $community->privacy === 'public' ? 'approved' : 'pending';
        CommunityMember::create(['community_id' => $community->id, 'user_id' => $user->id, 'status' => $status]);

        if ($status === 'approved') {
            $community->increment('members_count');
        }

        return $this->one(['status' => $status]);
    }

    public function leave(Request $request, string $slug)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        $user = $request->user();

        $adminCount = $community->admins()->count();
        if ($community->isAdminOrMod($user) && $adminCount <= 1) {
            abort(422, "You're the only admin — promote someone else before leaving.");
        }

        $member = CommunityMember::where('community_id', $community->id)->where('user_id', $user->id)->first();
        if ($member) {
            if ($member->status === 'approved') {
                $community->decrement('members_count');
            }
            $member->delete();
        }
        CommunityAdmin::where('community_id', $community->id)->where('user_id', $user->id)->delete();

        return $this->done('Left community.');
    }

    public function posts(Request $request, string $slug)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        abort_unless($community->isVisibleTo($request->user()), 403, 'This community is private.');

        return $this->paged(
            CommunityPost::where('community_id', $community->id)->visible()
                ->with('author:id,name,username,avatar_url')
                ->latest()
        );
    }

    public function storePost(Request $request, string $slug)
    {
        $community = Community::where('slug', $slug)->firstOrFail();
        abort_unless($community->canPost($request->user()), 403, 'Join this community to post.');

        $data = $request->validate(['body' => 'required|string|max:5000']);
        $status = $community->require_post_approval && !$community->isAdminOrMod($request->user()) ? 'pending' : 'published';

        $post = CommunityPost::create([
            'uuid'         => Str::uuid(),
            'community_id' => $community->id,
            'user_id'      => $request->user()->id,
            'body'         => $data['body'],
            'status'       => $status,
        ]);

        if ($status === 'published') {
            $community->increment('posts_count');
        }

        return $this->one($post->only('id', 'uuid', 'status'), 201);
    }
}
