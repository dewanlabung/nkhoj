<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajAdmin;
use App\Domains\Samaj\Models\SamajAidResponse;
use App\Domains\Samaj\Models\SamajChapterMember;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Models\SamajPost;
use App\Domains\Samaj\Models\SamajResource;
use App\Domains\Samaj\Models\SamajResourceVouch;
use App\Jobs\CreateNotification;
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
                'module_aid'                 => $defaults['default_module_aid'],
                'module_resources'           => $defaults['default_module_resources'],
                'module_chapters'            => $defaults['default_module_chapters'],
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
            \App\Domains\Samaj\Services\SamajWelcome::send($samaj, $user);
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

    public function toggleBuddy(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();
        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to be a welcome buddy.');

        $member = $samaj->memberRowFor($user);
        $member->update(['is_buddy' => !$member->is_buddy]);

        return $this->one(['is_buddy' => (bool) $member->is_buddy]);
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
        $status = ($samaj->require_post_approval || \App\Services\PostApproval::holdsNew($request->user())) && !$samaj->isAdminOrMod($request->user()) ? 'pending' : 'published';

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

    public function aidPosts(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isVisibleTo($request->user()), 403, 'This Samaj is private.');
        abort_unless($samaj->module_aid, 404);

        return $this->paged(
            $samaj->aidPosts()->open()
                ->with(['user:id,name,username,avatar_url', 'responses.user:id,name,username,avatar_url'])
                ->latest()
        );
    }

    public function storeAidPost(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();
        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to post on its aid board.');
        abort_unless($samaj->module_aid, 404);

        $data = $request->validate([
            'type'  => 'required|in:offer,need',
            'title' => 'required|string|max:160',
            'body'  => 'nullable|string|max:2000',
        ]);

        $post = $samaj->aidPosts()->create([
            'user_id' => $user->id,
            'type'    => $data['type'],
            'title'   => $data['title'],
            'body'    => $data['body'] ?? null,
            'status'  => 'open',
        ]);

        return $this->one($post->only('id', 'type', 'title', 'status'), 201);
    }

    public function respondToAidPost(Request $request, string $slug, int $postId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();
        abort_unless($samaj->canPost($user), 403);

        $post = $samaj->aidPosts()->where('id', $postId)->open()->firstOrFail();
        abort_if($post->user_id === $user->id, 403, "You can't respond to your own post.");

        $data = $request->validate(['message' => 'nullable|string|max:300']);

        SamajAidResponse::updateOrCreate(
            ['aid_post_id' => $post->id, 'user_id' => $user->id],
            ['message' => $data['message'] ?? null]
        );

        CreateNotification::dispatch($post->user_id, 'samaj_aid_response', [
            'title'   => ($post->type === 'need' ? 'Someone can help: ' : 'Someone is interested: ') . $post->title,
            'message' => $user->name . ($data['message'] ?? '' ? ' — "' . $data['message'] . '"' : '') . ' responded to your post in ' . $samaj->name . '.',
            'url'     => "/samaj/{$samaj->slug}",
        ]);

        return $this->done('Response sent.');
    }

    public function resolveAidPost(Request $request, string $slug, int $postId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();

        $post = $samaj->aidPosts()->where('id', $postId)->firstOrFail();
        abort_unless($post->user_id === $user->id || $samaj->isAdminOrMod($user), 403);

        $post->update(['status' => 'resolved', 'resolved_at' => now()]);

        return $this->done('Marked as resolved.');
    }

    public function resources(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isVisibleTo($request->user()), 403, 'This Samaj is private.');
        abort_unless($samaj->module_resources, 404);

        return $this->paged(
            $samaj->resources()->approved()->withCount('vouches')
                ->orderByRaw(\App\Domains\Samaj\Services\EngagementRanking::decayedScoreSql('vouches_count') . ' DESC')
        );
    }

    public function storeResource(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();
        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to add to its resource directory.');
        abort_unless($samaj->module_resources, 404);

        $data = $request->validate([
            'category'  => 'required|in:' . implode(',', array_keys(SamajResource::categories())),
            'name'      => 'required|string|max:160',
            'phone'     => 'nullable|string|max:40',
            'address'   => 'nullable|string|max:255',
            'languages' => 'nullable|string|max:160',
            'notes'     => 'nullable|string|max:1000',
        ]);

        $resource = $samaj->resources()->create($data + ['submitted_by_id' => $user->id, 'status' => 'pending']);

        return $this->one($resource->only('id', 'name', 'category', 'status'), 201);
    }

    public function vouchResource(Request $request, string $slug, int $resourceId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();
        abort_unless($samaj->canPost($user), 403);

        $resource = $samaj->resources()->where('id', $resourceId)->where('status', 'approved')->firstOrFail();

        $vouch = SamajResourceVouch::where('resource_id', $resource->id)->where('user_id', $user->id)->first();
        if ($vouch) {
            $vouch->delete();
            return $this->one(['vouched' => false]);
        }

        SamajResourceVouch::create(['resource_id' => $resource->id, 'user_id' => $user->id]);

        return $this->one(['vouched' => true]);
    }

    public function chapters(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isVisibleTo($request->user()), 403, 'This Samaj is private.');
        abort_unless($samaj->module_chapters, 404);

        return $this->paged($samaj->chapters()->orderByDesc('members_count'));
    }

    public function storeChapter(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();
        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to start a chapter.');
        abort_unless($samaj->module_chapters, 404);
        abort_if($samaj->memberHitChapterCreationLimit($user), 429, 'You can start one new chapter a week — try again later.');

        $data = $request->validate(['name' => 'required|string|max:80']);
        abort_if($samaj->chapters()->where('name', $data['name'])->exists(), 422, 'A chapter with that name already exists.');

        $similar = \App\Domains\Samaj\Services\ChapterNameSimilarity::closestMatch($samaj, $data['name']);
        if ($similar && !$request->boolean('confirm')) {
            return response()->json([
                'needs_confirmation' => true,
                'message'            => "A chapter close to \"{$data['name']}\" already exists: \"{$similar->name}\". Resend with confirm=true to create it anyway.",
                'similar_chapter'    => $similar->only('id', 'name'),
            ], 409);
        }

        $chapter = $samaj->chapters()->create(['created_by_id' => $user->id, 'name' => $data['name']]);
        SamajChapterMember::create(['chapter_id' => $chapter->id, 'user_id' => $user->id]);
        $chapter->increment('members_count');

        return $this->one($chapter->only('id', 'name', 'members_count'), 201);
    }

    public function joinChapter(Request $request, string $slug, int $chapterId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();
        abort_unless($samaj->canPost($user), 403);

        $chapter = $samaj->chapters()->where('id', $chapterId)->firstOrFail();
        abort_if($chapter->hasMember($user), 422, "You're already in this chapter.");

        DB::transaction(function () use ($samaj, $chapter, $user) {
            $existing = SamajChapterMember::where('user_id', $user->id)
                ->whereIn('chapter_id', $samaj->chapters()->pluck('id'))
                ->first();
            if ($existing) {
                $existing->chapter()->decrement('members_count');
                $existing->delete();
            }

            SamajChapterMember::create(['chapter_id' => $chapter->id, 'user_id' => $user->id]);
            $chapter->increment('members_count');
        });

        return $this->done("Joined {$chapter->name}.");
    }

    public function leaveChapter(Request $request, string $slug, int $chapterId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = $request->user();

        $chapter = $samaj->chapters()->where('id', $chapterId)->firstOrFail();
        $membership = SamajChapterMember::where('chapter_id', $chapter->id)->where('user_id', $user->id)->first();

        if ($membership) {
            $membership->delete();
            $chapter->decrement('members_count');
        }

        return $this->done('Left the chapter.');
    }
}
