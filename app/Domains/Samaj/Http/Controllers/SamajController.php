<?php

namespace App\Domains\Samaj\Http\Controllers;

use App\Domains\Blog\Models\Category as Topic;
use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajAdmin;
use App\Domains\Samaj\Models\SamajAidPost;
use App\Domains\Samaj\Models\SamajAidResponse;
use App\Domains\Samaj\Models\SamajChapter;
use App\Domains\Samaj\Models\SamajChapterMember;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Models\SamajPost;
use App\Domains\Samaj\Models\SamajPostComment;
use App\Domains\Samaj\Models\SamajPostLike;
use App\Domains\Samaj\Models\SamajResource;
use App\Domains\Samaj\Models\SamajResourceVouch;
use App\Http\Controllers\Controller;
use App\Jobs\CreateNotification;
use App\Services\ContentViews;
use App\Traits\SavesOptimizedThumbnail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SamajController extends Controller
{
    use SavesOptimizedThumbnail;

    public function index(Request $request)
    {
        $tab = $request->query('tab', 'all');
        $search = $request->query('q');
        $viewer = auth()->user();

        // members_count is a maintained counter column, not withCount() — see Samaj::members_count.
        $query = Samaj::visibleTo($viewer)->with('topic');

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
        } elseif ($tab === 'invited' && $viewer) {
            $query->whereHas('members', fn ($m) => $m->where('user_id', $viewer->id)->where('status', 'invited'));
        } elseif ($tab === 'featured') {
            $query->where('is_featured', true);
        }

        $samajs = $query->orderByDesc('members_count')->paginate(12)->withQueryString();

        $topics = Topic::roots()->enabled()->orderBy('sort_order')->get();

        // "Discover" strip only on the plain default view — not while searching, filtering
        // by topic, or looking at a specific tab, where it would just be noise alongside
        // results the viewer already asked for.
        $recommended = ($viewer && $tab === 'all' && !$search && !$request->filled('topic'))
            ? \App\Domains\Samaj\Services\SamajRecommendations::forUser($viewer)
            : collect();

        return view('samaj.index', compact('samajs', 'tab', 'search', 'topics', 'recommended'));
    }

    public function create()
    {
        abort_if(auth()->user()?->is_read_only, 403);

        $topics = Topic::roots()->enabled()->orderBy('sort_order')
            ->with(['children' => fn ($q) => $q->enabled()->orderBy('sort_order')])
            ->get()
            ->filter(fn (Topic $t) => $t->canBePostedToBy(auth()->user()));

        $defaults = app(\App\Services\Samaj\SamajSettingsService::class)->defaults();

        return view('samaj.create', compact('topics', 'defaults'));
    }

    public function store(Request $request)
    {
        $defaults = app(\App\Services\Samaj\SamajSettingsService::class)->defaults();

        $data = $request->validate([
            'name'                       => 'required|string|max:120',
            'description'                => 'nullable|string|max:3000',
            'mission'                    => 'nullable|string|max:2000',
            'goals'                      => 'nullable|string|max:2000',
            'category_id'                => 'nullable|exists:categories,id',
            'privacy'                    => 'required|in:public,closed,secret',
            'require_post_approval'      => 'nullable|boolean',
            'member_post_limit_per_day'  => 'nullable|integer|min:0|max:1000',
            'module_qna'                 => 'nullable|boolean',
            'module_articles'            => 'nullable|boolean',
            'module_timeline'            => 'nullable|boolean',
            'module_proposals'           => 'nullable|boolean',
            'module_events'              => 'nullable|boolean',
            'module_aid'                 => 'nullable|boolean',
            'module_resources'           => 'nullable|boolean',
            'module_chapters'            => 'nullable|boolean',
            'cover'                      => 'nullable|image|max:4096',
        ]);

        if (!empty($data['category_id'])) {
            $topic = Topic::find($data['category_id']);
            if (!$topic || !$topic->is_active) {
                throw ValidationException::withMessages(['category_id' => 'Pick a topic that is open to new posts.']);
            }
            if (!$topic->canBePostedToBy(auth()->user())) {
                throw ValidationException::withMessages(['category_id' => 'Only ' . lcfirst($topic->whoCanPostLabel()) . ' can create a Samaj in ' . $topic->name_en . '.']);
            }
        }

        $slug = Str::slug($data['name']);
        $base = $slug ?: 'samaj';
        $i = 1;
        while (Samaj::where('slug', $slug)->exists()) { $slug = "{$base}-{$i}"; $i++; }

        $coverUrl = null;
        if ($request->hasFile('cover')) {
            $coverUrl = $this->saveOptimizedThumbnail($request->file('cover'), 'samaj');
        }

        $requirePostApproval = $request->boolean('require_post_approval');
        $postLimit = $data['member_post_limit_per_day'] ?? $defaults['default_member_post_limit_per_day'];
        $moduleFlags = [
            'module_qna'        => $request->boolean('module_qna', $defaults['default_module_qna']),
            'module_articles'   => $request->boolean('module_articles', $defaults['default_module_articles']),
            'module_timeline'   => $request->boolean('module_timeline', $defaults['default_module_timeline']),
            'module_proposals'  => $request->boolean('module_proposals', $defaults['default_module_proposals']),
            'module_events'     => $request->boolean('module_events', $defaults['default_module_events']),
            'module_aid'        => $request->boolean('module_aid', $defaults['default_module_aid']),
            'module_resources'  => $request->boolean('module_resources', $defaults['default_module_resources']),
            'module_chapters'   => $request->boolean('module_chapters', $defaults['default_module_chapters']),
        ];

        $samaj = DB::transaction(function () use ($data, $slug, $coverUrl, $requirePostApproval, $postLimit, $moduleFlags) {
            $samaj = Samaj::create([
                'uuid'                       => Str::uuid(),
                'name'                       => $data['name'],
                'slug'                       => $slug,
                'description'                => $data['description'] ?? null,
                'mission'                    => $data['mission'] ?? null,
                'goals'                      => $data['goals'] ?? null,
                'category_id'                => $data['category_id'] ?? null,
                'created_by_id'              => auth()->id(),
                'privacy'                    => $data['privacy'],
                'require_post_approval'      => $requirePostApproval,
                'member_post_limit_per_day'  => $postLimit,
                'cover_url'                  => $coverUrl,
                'members_count'              => 1,
                ...$moduleFlags,
            ]);

            SamajAdmin::create(['samaj_id' => $samaj->id, 'user_id' => auth()->id(), 'role' => 'admin']);
            SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => auth()->id(), 'status' => 'approved']);

            return $samaj;
        });

        return redirect("/samaj/{$samaj->slug}")->with('success', 'Samaj created!');
    }

    public function show(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->with(['topic', 'admins.user'])->firstOrFail();
        $viewer = auth()->user();

        abort_unless($samaj->isVisibleTo($viewer), 403, 'This Samaj is private.');

        if (ContentViews::record('samaj', $samaj->id, $request)) {
            $samaj->increment('view_count');
        }

        $membershipStatus = $samaj->membershipStatusFor($viewer);
        $isAdminOrMod = $samaj->isAdminOrMod($viewer);
        $canPost = $samaj->canPost($viewer);

        // "Most relevant" ranks by time-decayed engagement (likes+comments) like the FB
        // Groups sort control, but aging out like Hacker News's ranking so an old
        // high-engagement post doesn't outrank everything forever — see EngagementRanking.
        // "newest" is the plain chronological feed. Default matches the pre-redesign behaviour.
        $sort = $request->query('sort') === 'relevant' ? 'relevant' : 'newest';

        $posts = SamajPost::where('samaj_id', $samaj->id)
            ->where('status', 'published')
            ->where('is_spam_hidden', false)
            ->with(['author', 'comments.user'])
            ->withCount('comments')
            ->when($sort === 'relevant', fn ($q) => $q->orderByRaw(\App\Domains\Samaj\Services\EngagementRanking::decayedScoreSql('likes_count + comments_count') . ' DESC')->latest())
            ->when($sort === 'newest', fn ($q) => $q->latest())
            ->paginate(15)
            ->withQueryString();

        $pendingMembers = $isAdminOrMod
            ? SamajMember::where('samaj_id', $samaj->id)->where('status', 'pending')->with('user')->latest()->get()
            : collect();

        // A dedicated queue (FB's "View pending posts"), separate from the main wall so admins
        // aren't hunting for "Awaiting approval" badges mixed into the regular feed. A non-admin
        // author still sees their own pending post here (same as before the redesign), just not
        // mixed into everyone else's wall.
        $pendingPosts = SamajPost::where('samaj_id', $samaj->id)->where('status', 'pending')
            ->when(!$isAdminOrMod, fn ($q) => $viewer ? $q->where('user_id', $viewer->id) : $q->whereRaw('1=0'))
            ->with('author')->latest()->get();

        $pendingResources = ($isAdminOrMod && $samaj->module_resources)
            ? $samaj->resources()->pending()->with('submittedBy')->latest()->get()
            : collect();

        $memberRow = $samaj->memberRowFor($viewer);
        $isPinned = (bool) $memberRow?->pinned_at;
        $notificationLevel = $memberRow?->notification_level ?? 'all';
        $isBuddy = (bool) $memberRow?->is_buddy;

        $memberAvatars = $samaj->approvedUsers()->limit(6)->get(['users.id', 'users.name', 'users.avatar_url']);

        // Member directory: owner first, then admins/moderators, then everyone else —
        // a role is visible on the page itself now, not only in the admin-only Settings list.
        $memberDirectory = SamajMember::where('samaj_id', $samaj->id)->approved()->with('user')
            ->get()
            ->filter(fn ($m) => $m->user !== null)
            ->map(function ($m) use ($samaj) {
                $m->role = $samaj->isOwner($m->user) ? 'owner' : ($samaj->adminRoleFor($m->user) ?? 'member');
                return $m;
            })
            ->sortBy(fn ($m) => [
                'owner' => 0, 'admin' => 1, 'moderator' => 2, 'editor' => 3, 'member' => 4,
            ][$m->role] . $m->user->name)
            ->values();

        // A Samaj-scoped search ("Search this group") across its own Wall posts, Q&A and
        // Articles — only the content types this Samaj actually has turned on.
        $searchQuery = trim((string) $request->query('q', ''));
        $searchResults = collect();
        if ($searchQuery !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $searchQuery) . '%';

            $searchResults = $searchResults
                ->concat(
                    SamajPost::where('samaj_id', $samaj->id)->where('status', 'published')
                        ->where('body', 'like', $like)->with('author')->latest()->limit(20)->get()
                        ->map(fn ($p) => ['kind' => 'post', 'title' => \Illuminate\Support\Str::limit(strip_tags($p->body), 80), 'url' => "/samaj/{$samaj->slug}#samaj-post-{$p->id}", 'author' => $p->author?->name, 'date' => $p->created_at])
                )
                ->when($samaj->module_qna, fn ($c) => $c->concat(
                    \App\Domains\QnA\Models\Question::where('samaj_id', $samaj->id)->where('status', '!=', 'pending')
                        ->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('content', 'like', $like))
                        ->with('user')->latest()->limit(20)->get()
                        ->map(fn ($q) => ['kind' => 'question', 'title' => $q->title, 'url' => "/questions/{$q->slug}", 'author' => $q->user?->name, 'date' => $q->created_at])
                ))
                ->when($samaj->module_articles, fn ($c) => $c->concat(
                    \App\Domains\Blog\Models\Post::where('samaj_id', $samaj->id)->published()
                        ->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('body', 'like', $like))
                        ->with('author')->latest('published_at')->limit(20)->get()
                        ->map(fn ($p) => ['kind' => 'article', 'title' => $p->title, 'url' => "/posts/{$p->slug}", 'author' => $p->author?->name, 'date' => $p->published_at])
                ))
                ->sortByDesc('date')
                ->values();
        }

        $timelineEntries = $samaj->module_timeline
            ? ($isAdminOrMod
                ? $samaj->timelineEntries()->with(['author', 'approvedBy'])->orderByDesc('occurred_on')->get()
                : $samaj->timelineEntries()->visible()->with('author')->orderByDesc('occurred_on')->get())
            : collect();

        $proposals = $samaj->module_proposals
            ? $samaj->proposals()->with('author')->latest()->get()
            : collect();

        // Q&A and Articles reuse the site-wide Questions/Posts tables, scoped by samaj_id,
        // rather than separate Samaj-only tables (see .claude/new-module-playbook.md decision).
        $samajQuestions = $samaj->module_qna
            ? \App\Domains\QnA\Models\Question::where('samaj_id', $samaj->id)->where('status', '!=', 'pending')
                ->with('user')->withCount('answers')->latest()->limit(5)->get()
            : collect();

        $samajArticles = $samaj->module_articles
            ? \App\Domains\Blog\Models\Post::where('samaj_id', $samaj->id)->published()
                ->with('author')->latest('published_at')->limit(5)->get()
            : collect();

        // Reuses the site-wide Events table, scoped by samaj_id — same decision as Q&A/Articles.
        $samajEvents = $samaj->module_events
            ? \App\Domains\Events\Models\Event::where('samaj_id', $samaj->id)->where('is_published', true)
                ->where('starts_at', '>=', now())->with('organizer')->orderBy('starts_at')->get()
            : collect();

        $aidPosts = $samaj->module_aid
            ? $samaj->aidPosts()->open()->with(['user', 'responses.user'])->latest()->get()
            : collect();

        $samajResources = $samaj->module_resources
            ? $samaj->resources()->approved()->withCount('vouches')->with('vouches')
                ->orderByRaw(\App\Domains\Samaj\Services\EngagementRanking::decayedScoreSql('vouches_count') . ' DESC')->get()
            : collect();

        $samajChapters = $samaj->module_chapters
            ? $samaj->chapters()->withCount('members')->with('members')->orderByDesc('members_count')->get()
            : collect();

        $mostHelpful = ($samaj->module_aid || $samaj->module_resources)
            ? \App\Domains\Samaj\Services\SamajHelpfulness::topForMonth($samaj)
            : collect();

        // Shown only until every step that applies is done, then it disappears for good.
        $onboardingChecklist = collect();
        if ($viewer && $membershipStatus === 'approved') {
            $viewerMember = SamajMember::where('samaj_id', $samaj->id)->where('user_id', $viewer->id)->first();
            if ($viewerMember) {
                $steps = \App\Domains\Samaj\Services\SamajOnboardingChecklist::forMember($samaj, $viewer, $viewerMember);
                if ($steps->contains(fn ($s) => !$s['done'])) {
                    $onboardingChecklist = $steps;
                }
            }
        }

        return view('samaj.show', compact(
            'samaj', 'posts', 'membershipStatus', 'isAdminOrMod', 'canPost', 'pendingMembers', 'pendingPosts', 'pendingResources',
            'timelineEntries', 'proposals', 'samajQuestions', 'samajArticles', 'samajEvents', 'aidPosts', 'samajResources', 'samajChapters',
            'mostHelpful', 'onboardingChecklist', 'sort', 'isPinned', 'notificationLevel', 'isBuddy', 'memberAvatars', 'memberDirectory',
            'searchQuery', 'searchResults'
        ));
    }

    public function join(string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();

        $existing = SamajMember::where('samaj_id', $samaj->id)->where('user_id', $user->id)->first();

        // A standing invite is accepted by joining, not re-requested.
        if ($existing && $existing->status === 'invited') {
            return $this->acceptInvite($slug);
        }

        abort_if($existing !== null, 422);

        $status = $samaj->privacy === 'public' ? 'approved' : 'pending';

        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $user->id, 'status' => $status]);

        if ($status === 'approved') {
            $samaj->increment('members_count');
            \App\Domains\Samaj\Services\BuddyPairing::assign($samaj, $user);
            return back()->with('success', 'You joined ' . $samaj->name . '.');
        }

        foreach ($samaj->admins as $admin) {
            CreateNotification::dispatch($admin->user_id, 'samaj_join_request', [
                'title'   => 'New join request',
                'message' => $user->name . ' wants to join ' . $samaj->name,
                'url'     => "/samaj/{$samaj->slug}",
            ]);
        }

        return back()->with('success', 'Your request to join has been sent for approval.');
    }

    public function leave(string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();

        abort_if($samaj->isOwner($user), 422, "As the Samaj's creator you can't leave — transfer it or ask an admin to delete it instead.");

        DB::transaction(function () use ($samaj, $user) {
            $member = SamajMember::where('samaj_id', $samaj->id)->where('user_id', $user->id)->first();
            if ($member) {
                if ($member->status === 'approved') {
                    $samaj->decrement('members_count');
                }
                $member->delete();
            }
            SamajAdmin::where('samaj_id', $samaj->id)->where('user_id', $user->id)->delete();
        });

        return redirect('/samaj')->with('success', 'You left ' . $samaj->name . '.');
    }

    public function approveMember(string $slug, int $userId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isAdminOrMod(auth()->user()), 403);

        $member = SamajMember::where('samaj_id', $samaj->id)->where('user_id', $userId)->where('status', 'pending')->firstOrFail();
        $member->update(['status' => 'approved']);
        $samaj->increment('members_count');

        CreateNotification::dispatch($userId, 'samaj_join_approved', [
            'title'   => 'Request approved',
            'message' => 'You\'re now a member of ' . $samaj->name . '.',
            'url'     => "/samaj/{$samaj->slug}",
        ]);

        \App\Domains\Samaj\Services\BuddyPairing::assign($samaj, $member->user);

        return back()->with('success', 'Member approved.');
    }

    public function rejectMember(string $slug, int $userId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isAdminOrMod(auth()->user()), 403);

        SamajMember::where('samaj_id', $samaj->id)->where('user_id', $userId)->where('status', 'pending')->delete();

        return back()->with('success', 'Request rejected.');
    }

    public function invite(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isAdminOrMod(auth()->user()), 403);

        $data = $request->validate(['username' => 'required|string|exists:users,username']);

        $target = \App\Models\UserEngagement\User::where('username', $data['username'])->firstOrFail();

        abort_if(
            SamajMember::where('samaj_id', $samaj->id)->where('user_id', $target->id)->exists(),
            422,
            'That person already has a membership status with this Samaj.'
        );

        SamajMember::create([
            'samaj_id'      => $samaj->id,
            'user_id'       => $target->id,
            'invited_by_id' => auth()->id(),
            'status'        => 'invited',
        ]);

        CreateNotification::dispatch($target->id, 'samaj_invite', [
            'title'   => 'You\'re invited to join ' . $samaj->name,
            'message' => auth()->user()->name . ' invited you to join ' . $samaj->name . '.',
            'url'     => "/samaj/{$samaj->slug}",
        ]);

        return back()->with('success', 'Invited ' . $target->name . '.');
    }

    public function acceptInvite(string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();

        $invite = SamajMember::where('samaj_id', $samaj->id)->where('user_id', $user->id)->where('status', 'invited')->firstOrFail();
        $invite->update(['status' => 'approved']);
        $samaj->increment('members_count');
        \App\Domains\Samaj\Services\BuddyPairing::assign($samaj, $user);

        return back()->with('success', 'You joined ' . $samaj->name . '.');
    }

    public function declineInvite(string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();

        SamajMember::where('samaj_id', $samaj->id)->where('user_id', $user->id)->where('status', 'invited')->delete();

        return back()->with('success', 'Invite declined.');
    }

    public function storePost(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();

        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to post.');
        abort_if($samaj->memberHitDailyPostLimit($user), 429, "You've reached this Samaj's limit of {$samaj->member_post_limit_per_day} posts a day. Try again tomorrow.");

        $data = $request->validate(['body' => 'required|string|max:5000']);

        $status = $samaj->require_post_approval && !$samaj->isAdminOrMod($user) ? 'pending' : 'published';

        $post = SamajPost::create([
            'uuid'     => Str::uuid(),
            'samaj_id' => $samaj->id,
            'user_id'  => $user->id,
            'body'     => $data['body'],
            'status'   => $status,
        ]);

        if ($status === 'published') {
            $samaj->increment('posts_count');
        } else {
            foreach ($samaj->admins as $admin) {
                CreateNotification::dispatch($admin->user_id, 'samaj_post_pending', [
                    'title'   => 'Post awaiting approval',
                    'message' => $user->name . ' posted in ' . $samaj->name,
                    'url'     => "/samaj/{$samaj->slug}",
                ]);
            }
        }

        return back()->with('success', $status === 'published' ? 'Posted!' : 'Your post is awaiting approval.');
    }

    public function approvePost(string $slug, int $postId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isAdminOrMod(auth()->user()), 403);

        $post = SamajPost::where('samaj_id', $samaj->id)->where('id', $postId)->where('status', 'pending')->firstOrFail();
        $post->update(['status' => 'published']);
        $samaj->increment('posts_count');

        return back()->with('success', 'Post approved.');
    }

    public function rejectPost(string $slug, int $postId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isAdminOrMod(auth()->user()), 403);

        SamajPost::where('samaj_id', $samaj->id)->where('id', $postId)->where('status', 'pending')
            ->update(['status' => 'rejected']);

        return back()->with('success', 'Post rejected.');
    }

    public function destroyPost(string $slug, int $postId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $post = SamajPost::where('samaj_id', $samaj->id)->where('id', $postId)->firstOrFail();

        abort_unless($post->user_id === auth()->id() || $samaj->isAdminOrMod(auth()->user()), 403);

        if ($post->status === 'published') {
            $samaj->decrement('posts_count');
        }
        $post->delete();

        return back()->with('success', 'Post deleted.');
    }

    public function toggleLike(int $postId)
    {
        $post = SamajPost::findOrFail($postId);
        $user = auth()->user();

        $like = SamajPostLike::where('samaj_post_id', $post->id)->where('user_id', $user->id)->first();

        if ($like) {
            $like->delete();
            $post->decrement('likes_count');
            $liked = false;
        } else {
            SamajPostLike::create(['samaj_post_id' => $post->id, 'user_id' => $user->id]);
            $post->increment('likes_count');
            $liked = true;
        }

        return response()->json(['liked' => $liked, 'likes_count' => $post->fresh()->likes_count]);
    }

    public function storeComment(Request $request, int $postId)
    {
        $post = SamajPost::with('samaj')->findOrFail($postId);
        abort_unless($post->samaj->canPost(auth()->user()), 403);

        $data = $request->validate(['body' => 'required|string|max:2000']);

        SamajPostComment::create(['samaj_post_id' => $post->id, 'user_id' => auth()->id(), 'body' => $data['body']]);
        $post->increment('comments_count');

        if ($post->user_id !== auth()->id()) {
            CreateNotification::dispatch($post->user_id, 'samaj_post_comment', [
                'title'   => 'New comment',
                'message' => auth()->user()->name . ' commented on your post in ' . $post->samaj->name,
                'url'     => "/samaj/{$post->samaj->slug}",
            ]);
        }

        return back()->with('success', 'Comment added.');
    }

    public function settings(string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->with(['admins.user', 'topic'])->firstOrFail();
        abort_unless($samaj->isAdminOrMod(auth()->user()), 403);

        $topics = Topic::roots()->enabled()->orderBy('sort_order')->get();

        return view('samaj.settings', compact('samaj', 'topics'));
    }

    public function updateSettings(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $role = $samaj->adminRoleFor(auth()->user());
        abort_unless(in_array($role, ['admin', 'moderator'], true), 403);

        $data = $request->validate([
            'name'                      => 'required|string|max:120',
            'description'               => 'nullable|string|max:3000',
            'rules'                     => 'nullable|string|max:3000',
            'mission'                   => 'nullable|string|max:2000',
            'goals'                     => 'nullable|string|max:2000',
            'category_id'               => 'nullable|exists:categories,id',
            'privacy'                   => 'required|in:public,closed,secret',
            'require_post_approval'     => 'nullable|boolean',
            'member_post_limit_per_day' => 'nullable|integer|min:0|max:1000',
            'module_qna'                => 'nullable|boolean',
            'module_articles'           => 'nullable|boolean',
            'module_timeline'           => 'nullable|boolean',
            'module_proposals'          => 'nullable|boolean',
            'module_events'             => 'nullable|boolean',
            'module_aid'                => 'nullable|boolean',
            'module_resources'          => 'nullable|boolean',
            'module_chapters'           => 'nullable|boolean',
            'cover'                     => 'nullable|image|max:4096',
        ]);

        $coverUrl = $samaj->cover_url;
        if ($request->hasFile('cover')) {
            $coverUrl = $this->saveOptimizedThumbnail($request->file('cover'), 'samaj');
        }

        $samaj->update([
            'name'                      => $data['name'],
            'description'               => $data['description'] ?? null,
            'rules'                     => $data['rules'] ?? null,
            'mission'                   => $data['mission'] ?? null,
            'goals'                     => $data['goals'] ?? null,
            'category_id'               => $data['category_id'] ?? null,
            'privacy'                   => $data['privacy'],
            'require_post_approval'     => $request->boolean('require_post_approval'),
            'member_post_limit_per_day' => $data['member_post_limit_per_day'] ?? $samaj->member_post_limit_per_day,
            'module_qna'                => $request->boolean('module_qna'),
            'module_articles'           => $request->boolean('module_articles'),
            'module_timeline'           => $request->boolean('module_timeline'),
            'module_proposals'          => $request->boolean('module_proposals'),
            'module_events'             => $request->boolean('module_events'),
            'module_aid'                => $request->boolean('module_aid'),
            'module_resources'          => $request->boolean('module_resources'),
            'module_chapters'          => $request->boolean('module_chapters'),
            'cover_url'                 => $coverUrl,
        ]);

        return back()->with('success', 'Samaj settings updated.');
    }

    /** Clears the cover photo without needing a replacement upload. */
    public function removeCover(string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isAdminOrMod(auth()->user()), 403);

        $samaj->update(['cover_url' => null]);

        return back()->with('success', 'Cover photo removed.');
    }

    public function setAdminRole(Request $request, string $slug, int $userId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->adminRoleFor(auth()->user()) === 'admin', 403);

        $data = $request->validate(['role' => 'required|in:admin,moderator,editor']);

        abort_unless(
            SamajMember::where('samaj_id', $samaj->id)->where('user_id', $userId)->where('status', 'approved')->exists(),
            422
        );

        SamajAdmin::updateOrCreate(
            ['samaj_id' => $samaj->id, 'user_id' => $userId],
            ['role' => $data['role']]
        );

        return back()->with('success', 'Role updated.');
    }

    public function removeAdmin(string $slug, int $userId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->adminRoleFor(auth()->user()) === 'admin', 403);
        abort_if($userId === auth()->id(), 422, "Leave the Samaj to step down, don't remove yourself here.");
        abort_if($userId === $samaj->created_by_id, 422, "The Samaj's creator can't be removed as admin.");

        SamajAdmin::where('samaj_id', $samaj->id)->where('user_id', $userId)->delete();

        return back()->with('success', 'Removed as admin.');
    }

    public function storeTimelineEntry(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
        abort_unless($samaj->isAdminOrMod($user), 403);
        abort_unless($samaj->module_timeline, 404);

        $data = $request->validate([
            'type'        => 'required|in:milestone,meeting,event,announcement',
            'title'       => 'required|string|max:160',
            'body'        => 'nullable|string|max:5000',
            'occurred_on' => 'required|date',
        ]);

        // A lone admin's own entry would otherwise be permanently stuck awaiting a second
        // approver that doesn't exist yet — see the class docblock on SamajTimelineEntry.
        $autoApprove = $samaj->adminCount() <= 1;

        $samaj->timelineEntries()->create([
            'created_by_id' => $user->id,
            'type'          => $data['type'],
            'title'         => $data['title'],
            'body'          => $data['body'] ?? null,
            'occurred_on'   => $data['occurred_on'],
            'status'        => $autoApprove ? 'approved' : 'pending',
            'approved_by_id'=> $autoApprove ? $user->id : null,
            'approved_at'   => $autoApprove ? now() : null,
        ]);

        return back()->with('success', $autoApprove ? 'Added to the timeline.' : 'Added — awaiting another admin\'s approval.');
    }

    public function approveTimelineEntry(string $slug, int $entryId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
        abort_unless($samaj->isAdminOrMod($user), 403);

        $entry = $samaj->timelineEntries()->where('id', $entryId)->where('status', 'pending')->firstOrFail();
        abort_if($entry->created_by_id === $user->id, 422, 'A different admin has to approve this entry.');

        $entry->update(['status' => 'approved', 'approved_by_id' => $user->id, 'approved_at' => now()]);

        return back()->with('success', 'Timeline entry approved.');
    }

    public function rejectTimelineEntry(string $slug, int $entryId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
        abort_unless($samaj->isAdminOrMod($user), 403);

        $entry = $samaj->timelineEntries()->where('id', $entryId)->where('status', 'pending')->firstOrFail();
        abort_if($entry->created_by_id === $user->id, 422, 'A different admin has to review this entry.');

        $entry->update(['status' => 'rejected', 'approved_by_id' => $user->id, 'approved_at' => now()]);

        return back()->with('success', 'Timeline entry rejected.');
    }

    public function storeProposal(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to propose something.');
        abort_unless($samaj->module_proposals, 404);

        $data = $request->validate([
            'title'           => 'required|string|max:160',
            'body'            => 'required|string|max:5000',
            'voting_deadline' => 'required|date|after:now',
            'recurs'          => 'nullable|in:weekly,monthly',
        ]);

        $samaj->proposals()->create([
            'created_by_id'   => $user->id,
            'title'           => $data['title'],
            'body'            => $data['body'],
            'voting_deadline' => $data['voting_deadline'],
            'status'          => 'open',
            // Only an admin/mod can flag a proposal as recurring (see the select in the Proposals
            // tab, hidden from plain members) — a regular member's posted value is ignored.
            'recurs'          => $samaj->isAdminOrMod($user) ? ($data['recurs'] ?? null) : null,
        ]);

        return back()->with('success', 'Proposal opened for voting.');
    }

    public function voteProposal(Request $request, string $slug, int $proposalId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
        abort_unless($samaj->canPost($user), 403, 'Only approved members can vote.');

        $proposal = $samaj->proposals()->where('id', $proposalId)->where('status', 'open')->firstOrFail();
        abort_if($proposal->isPastDeadline(), 422, 'Voting has closed on this proposal.');

        $data = $request->validate(['choice' => 'required|in:yes,no,abstain']);

        \App\Domains\Samaj\Models\SamajVote::updateOrCreate(
            ['samaj_proposal_id' => $proposal->id, 'user_id' => $user->id],
            ['choice' => $data['choice']]
        );

        \App\Domains\Samaj\Services\ProposalVoting::retally($proposal);

        return back()->with('success', 'Vote recorded.');
    }

    public function closeProposal(string $slug, int $proposalId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isAdminOrMod(auth()->user()), 403);

        $proposal = $samaj->proposals()->where('id', $proposalId)->where('status', 'open')->firstOrFail();
        \App\Domains\Samaj\Services\ProposalVoting::decide($proposal);

        return back()->with('success', 'Proposal closed: ' . $proposal->fresh()->status . '.');
    }

    public function storeAidPost(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to post on its aid board.');
        abort_unless($samaj->module_aid, 404);

        $data = $request->validate([
            'type'  => 'required|in:offer,need',
            'title' => 'required|string|max:160',
            'body'  => 'nullable|string|max:2000',
        ]);

        $samaj->aidPosts()->create([
            'user_id' => $user->id,
            'type'    => $data['type'],
            'title'   => $data['title'],
            'body'    => $data['body'] ?? null,
            'status'  => 'open',
        ]);

        return back()->with('success', 'Posted to the aid board.');
    }

    /**
     * Lightweight by design (see SamajAidPost's docblock): this just notifies the poster
     * who responded, rather than opening an in-app conversation — there's no messaging
     * system in NKHOJ yet. One response per member per post; responding again just
     * updates the message.
     */
    public function respondToAidPost(Request $request, string $slug, int $postId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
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

        return back()->with('success', 'Response sent — they\'ll be notified.');
    }

    /** Marks a post as resolved (matched/helped) so it stops cluttering the open board. */
    public function resolveAidPost(string $slug, int $postId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();

        $post = $samaj->aidPosts()->where('id', $postId)->firstOrFail();
        abort_unless($post->user_id === $user->id || $samaj->isAdminOrMod($user), 403);

        $post->update(['status' => 'resolved', 'resolved_at' => now()]);

        return back()->with('success', 'Marked as resolved.');
    }

    public function storeResource(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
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

        $samaj->resources()->create($data + ['submitted_by_id' => $user->id, 'status' => 'pending']);

        return back()->with('success', 'Submitted — an admin will review it before it shows in the directory.');
    }

    public function approveResource(string $slug, int $resourceId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
        abort_unless($samaj->isAdminOrMod($user), 403);

        $resource = $samaj->resources()->where('id', $resourceId)->where('status', 'pending')->firstOrFail();
        $resource->update(['status' => 'approved', 'approved_by_id' => $user->id]);

        CreateNotification::dispatch($resource->submitted_by_id, 'samaj_resource_approved', [
            'title'   => 'Your resource was approved',
            'message' => "\"{$resource->name}\" is now listed in {$samaj->name}'s resource directory.",
            'url'     => "/samaj/{$samaj->slug}",
        ]);

        return back()->with('success', 'Resource approved.');
    }

    public function rejectResource(string $slug, int $resourceId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isAdminOrMod(auth()->user()), 403);

        $samaj->resources()->where('id', $resourceId)->where('status', 'pending')->delete();

        return back()->with('success', 'Submission rejected.');
    }

    /** Toggle the current member's vouch ("I've used this and it's good") on an approved resource. */
    public function vouchResource(string $slug, int $resourceId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
        abort_unless($samaj->canPost($user), 403);

        $resource = $samaj->resources()->where('id', $resourceId)->where('status', 'approved')->firstOrFail();

        $vouch = SamajResourceVouch::where('resource_id', $resource->id)->where('user_id', $user->id)->first();
        if ($vouch) {
            $vouch->delete();
            return back()->with('success', 'Vouch removed.');
        }

        SamajResourceVouch::create(['resource_id' => $resource->id, 'user_id' => $user->id]);

        return back()->with('success', 'Vouched!');
    }

    /** Any approved member can start a chapter — lightweight, like Proposals, not admin-gated. */
    public function storeChapter(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to start a chapter.');
        abort_unless($samaj->module_chapters, 404);
        abort_if($samaj->memberHitChapterCreationLimit($user), 429, 'You can start one new chapter a week — try again later.');

        $data = $request->validate(['name' => 'required|string|max:80']);

        abort_if($samaj->chapters()->where('name', $data['name'])->exists(), 422, 'A chapter with that name already exists.');

        $similar = \App\Domains\Samaj\Services\ChapterNameSimilarity::closestMatch($samaj, $data['name']);
        if ($similar && !$request->boolean('confirm')) {
            return redirect("/samaj/{$samaj->slug}?tab=chapters")->withInput()->with('similar_chapter_name', $similar->name);
        }

        $chapter = $samaj->chapters()->create(['created_by_id' => $user->id, 'name' => $data['name']]);
        SamajChapterMember::create(['chapter_id' => $chapter->id, 'user_id' => $user->id]);
        $chapter->increment('members_count');

        return back()->with('success', 'Chapter created — you joined it.');
    }

    /** A member belongs to at most one chapter per Samaj — joining a new one leaves the old. */
    public function joinChapter(string $slug, int $chapterId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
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

        return back()->with('success', "Joined {$chapter->name}.");
    }

    public function leaveChapter(string $slug, int $chapterId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();

        $chapter = $samaj->chapters()->where('id', $chapterId)->firstOrFail();
        $membership = SamajChapterMember::where('chapter_id', $chapter->id)->where('user_id', $user->id)->first();

        if ($membership) {
            $membership->delete();
            $chapter->decrement('members_count');
        }

        return back()->with('success', 'Left the chapter.');
    }

    /** Admin/mod moderation backstop for a duplicate or abusive chapter name. */
    public function deleteChapter(string $slug, int $chapterId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isAdminOrMod(auth()->user()), 403);

        $samaj->chapters()->where('id', $chapterId)->delete();

        return back()->with('success', 'Chapter removed.');
    }

    /** Pin/unpin this Samaj on the current member's own list — a personal bookmark, not a moderation action. */
    public function togglePin(string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to pin it.');

        $member = $samaj->memberRowFor($user);
        $member->update(['pinned_at' => $member->pinned_at ? null : now()]);

        return back()->with('success', $member->pinned_at ? 'Pinned ' . $samaj->name . '.' : 'Unpinned ' . $samaj->name . '.');
    }

    /** Opt in/out of being a welcome buddy for new members of this Samaj. */
    public function toggleBuddy(string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to be a welcome buddy.');

        $member = $samaj->memberRowFor($user);
        $member->update(['is_buddy' => !$member->is_buddy]);

        return back()->with('success', $member->is_buddy ? "You're now a welcome buddy for new members." : 'No longer a welcome buddy.');
    }

    public function setNotificationLevel(Request $request, string $slug)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        $user = auth()->user();
        abort_unless($samaj->canPost($user), 403, 'Join this Samaj to manage its notifications.');

        $data = $request->validate(['level' => 'required|in:all,highlights,off']);

        $samaj->memberRowFor($user)->update(['notification_level' => $data['level']]);

        return back()->with('success', 'Notification setting updated.');
    }

    /**
     * On-demand AI check of a wall post for unverified visa/immigration claims — run when a
     * reader clicks "Check with AI", not automatically on every post. Keeps the AI gateway call
     * (network latency, external dependency) off the post-creation write path, the same way
     * AIController's endpoints are triggered interactively rather than fired on every save; see
     * App\Services\AI\FactCheckAgent and the samaj_fact_check prompt for what it actually checks.
     */
    public function factCheckPost(string $slug, int $postId)
    {
        $samaj = Samaj::where('slug', $slug)->firstOrFail();
        abort_unless($samaj->isVisibleTo(auth()->user()), 403);

        $post = SamajPost::where('samaj_id', $samaj->id)->where('id', $postId)->firstOrFail();

        try {
            $result = app(\App\Services\AI\OrchestratorAgent::class)->handle('fact_check', [
                'content' => $post->body,
                'context' => 'samaj_post',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'verdict' => 'caution',
                'summary' => 'Could not reach the AI checker right now — try again shortly.',
                'flags'   => [],
            ], 200);
        }

        return response()->json($result);
    }
}
