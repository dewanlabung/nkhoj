<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajAdmin;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Models\SamajPost;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SamajController extends ContentController
{
    public function index(Request $request)
    {
        $query = Samaj::where('privacy', 'public')
            ->select('id', 'uuid', 'name', 'slug', 'description', 'category_id', 'privacy', 'cover_url', 'icon_url', 'members_count', 'posts_count', 'is_featured');

        if ($s = $request->query('q')) {
            $query->where('name', 'like', "%{$s}%");
        }

        return $this->paged($query->orderByDesc('members_count'));
    }

    public function show(string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->with('topic')->firstOrFail();
        abort_unless($samaj->isVisibleTo(request()->user()), 403, 'This Samaj is private.');

        return $this->one($samaj);
    }

    public function mine(Request $request)
    {
        $userId = $request->user()->id;

        return $this->paged(Samaj::whereHas('members', fn ($q) => $q->where('user_id', $userId)->where('status', 'approved'))->latest('id'));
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

        $defaults = app(\App\Services\Samaj\SamajSettingsService::class)->defaults();

        $samaj = DB::transaction(function () use ($data, $request, $defaults) {
            $samaj = Samaj::create([
                'uuid'                       => Str::uuid(),
                'name'                       => $data['name'],
                'slug'                       => $this->slug('samajs', $data['name'], 'samaj'),
                'description'                => $data['description'] ?? null,
                'category_id'                => $data['category_id'] ?? null,
                'created_by_id'              => $request->user()->id,
                'privacy'                    => $data['privacy'],
                'require_post_approval'      => (bool) ($data['require_post_approval'] ?? false),
                'member_post_limit_per_day'  => $defaults['default_member_post_limit_per_day'],
                'cover_url'                  => $this->image('cover', 'samaj'),
                'members_count'              => 1,
                'module_qna'                 => $defaults['default_module_qna'],
                'module_articles'            => $defaults['default_module_articles'],
                'module_timeline'            => $defaults['default_module_timeline'],
                'module_proposals'           => $defaults['default_module_proposals'],
                'module_events'              => $defaults['default_module_events'],
            ]);

            SamajAdmin::create(['samaj_id' => $samaj->id, 'user_id' => $request->user()->id, 'role' => 'admin']);
            SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $request->user()->id, 'status' => 'approved']);

            return $samaj;
        });

        return $this->one($samaj->only('id', 'slug'), 201);
    }

    public function join(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();

        abort_if($samaj->membershipStatusFor($user) !== null, 422, 'Already a member or pending.');

        $status = $samaj->privacy === 'public' ? 'approved' : 'pending';
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $user->id, 'status' => $status]);

        if ($status === 'approved') {
            $samaj->increment('members_count');
        }

        return $this->one(['status' => $status]);
    }

    public function leave(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();

        abort_if($samaj->isOwner($user), 422, "As the Samaj's creator you can't leave — transfer it or ask an admin to delete it instead.");

        $adminCount = $samaj->admins()->count();
        if ($samaj->isAdminOrMod($user) && $adminCount <= 1) {
            abort(422, "You're the only admin — promote someone else before leaving.");
        }

        $member = SamajMember::where('samaj_id', $samaj->id)->where('user_id', $user->id)->first();
        if ($member) {
            if ($member->status === 'approved') {
                $samaj->decrement('members_count');
            }
            $member->delete();
        }
        SamajAdmin::where('samaj_id', $samaj->id)->where('user_id', $user->id)->delete();

        return $this->done('Left Samaj.');
    }

    public function posts(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isVisibleTo($request->user()), 403, 'This Samaj is private.');

        return $this->paged(
            SamajPost::where('samaj_id', $samaj->id)->visible()
                ->with('author:id,name,username,avatar_url')
                ->latest()
        );
    }

    public function togglePin(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();
        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to pin it.');

        $member = $samaj->memberRowFor($user);
        $member->update(['pinned_at' => $member->pinned_at ? null : now()]);

        return $this->one(['pinned' => (bool) $member->pinned_at]);
    }

    public function setNotificationLevel(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();
        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to manage its notifications.');

        $data = $request->validate(['level' => 'required|in:all,highlights,off']);
        $samaj->memberRowFor($user)->update(['notification_level' => $data['level']]);

        return $this->one(['notification_level' => $data['level']]);
    }

    public function storePost(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->canPost($request->user()), 403, 'Join this Samaj to post.');
        abort_if($samaj->memberHitDailyPostLimit($request->user()), 429, "You've reached this Samaj's limit of {$samaj->member_post_limit_per_day} posts a day. Try again tomorrow.");

        $data = $request->validate(['body' => 'required|string|max:5000']);
        $status = $samaj->require_post_approval && !$samaj->isAdminOrMod($request->user()) ? 'pending' : 'published';

        $post = SamajPost::create([
            'uuid'     => Str::uuid(),
            'samaj_id' => $samaj->id,
            'user_id'  => $request->user()->id,
            'body'     => $data['body'],
            'status'   => $status,
        ]);

        if ($status === 'published') {
            $samaj->increment('posts_count');
        }

        return $this->one($post->only('id', 'uuid', 'status'), 201);
    }
}
