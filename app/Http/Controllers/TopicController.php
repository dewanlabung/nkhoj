<?php

namespace App\Http\Controllers;

use App\Domains\Blog\Models\Category as Topic;
use App\Domains\Blog\Models\Post;
use App\Domains\Events\Models\Event;
use App\Domains\Recipes\Models\Recipe;
use App\Models\MediaContent\Reel;
use App\Services\Topics as TopicsService;
use Illuminate\Http\Request;

class TopicController extends Controller
{
    public function __construct(private TopicsService $topics) {}

    /** The Topics page: every topic, search and a Follow button. */
    public function index(Request $request)
    {
        $user = auth()->user();
        $tab = in_array($request->query('tab'), ['following']) ? 'following' : 'all';
        $followedIds = $user ? $this->topics->followedIds($user->id) : [];

        $q = trim((string) $request->query('q'));

        $topics = Topic::enabled()->roots()
            ->withCount(['posts' => fn ($query) => $query->published(), 'followers'])
            ->with(['children' => fn ($query) => $query->enabled()])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('name_en', 'like', "%{$q}%")
                ->orWhere('name_ne', 'like', "%{$q}%")))
            ->when($tab === 'following', fn ($query) => $query->whereIn('id', $followedIds))
            ->orderBy('sort_order')
            ->get();

        // Same order as the topic widgets: what is being read comes first, empty topics last.
        $scores = \App\Models\Core\Widget::topicTrendingScores();
        $topics = $topics->sortByDesc(fn ($topic) => $scores[$topic->id] ?? 0)->values();

        return view('topics.index', [
            'topics' => $topics, 'tab' => $tab, 'q' => $q,
            'followedIds' => $followedIds, 'followingCount' => count($followedIds),
        ]);
    }

    public function show(Request $request, string $slug)
    {
        $topic = Topic::enabled()->where('slug', $slug)
            ->withCount('followers')
            ->with(['children' => fn ($q) => $q->enabled()->withCount(['posts', 'followers'])])
            ->firstOrFail();

        $ids = $topic->children->pluck('id')->push($topic->id);
        $sort = $request->query('sort') === 'top' ? 'top' : 'latest';
        $format = $request->query('type');
        // Not cached — safe to personalize per viewer; $members stays consistent with $posts.
        $base = fn () => Post::published()->visibleTo(auth()->user())->whereIn('category_id', $ids);

        $posts = $base()->with(['author', 'category'])
            ->when($format, fn ($q) => $q->where('post_format', $format))
            ->when($sort === 'top', fn ($q) => $q->orderByDesc('view_count'))
            ->latest('published_at')->paginate(\App\Services\SiteOption::limit('posts_per_page', 10))->withQueryString();

        $questions = $topic->questions()
            ->with('user')->where('status', '!=', 'pending')->withCount('answers')
            ->latest()->paginate(10, ['*'], 'qpage');

        $events = Event::whereIn('category_id', $ids)->where('is_published', true)->visibleTo(auth()->user())
            ->orderByDesc('starts_at')->paginate(10, ['*'], 'epage');

        $reels = Reel::whereIn('category_id', $ids)->where('is_published', true)
            ->latest()->paginate(10, ['*'], 'rpage');

        $recipes = Recipe::whereIn('category_id', $ids)->where('is_published', true)
            ->latest()->paginate(10, ['*'], 'cpage');

        $polls = \App\Domains\Blog\Models\Poll::with(['options', 'author'])->whereIn('category_id', $ids)->latest()->limit(20)->get()
            ->filter(fn ($p) => $p->canBeSeenBy(auth()->user()))->values();

        $members = $base()->selectRaw('author_id, count(*) as total')->groupBy('author_id')
            ->orderByDesc('total')->limit(5)->with('author')->get();

        $related = Topic::enabled()->roots()
            ->where('id', '!=', $topic->id)
            ->when($topic->parent_id, fn ($q) => $q->where('id', '!=', $topic->parent_id))
            ->withCount('followers')
            ->orderByDesc('followers_count')->limit(3)->get();

        $userId = auth()->id();

        if ($request->ajax() || $request->query('ajax')) {
            // Matches whatever card style the admin picked for the homepage's Posts
            // Feed, since this is what the Category Tabs AJAX swap replaces it with.
            $settings = app(\App\Services\SiteSettingsService::class)->get();
            $postsLayout = HomeController::sectionLayout($settings['homepage_sections'] ?? HomeController::getDefaultSections(), 'posts_feed');

            return view('partials.posts-feed', compact('posts', 'postsLayout'));
        }

        return view('topics.show', [
            'topic' => $topic, 'posts' => $posts, 'questions' => $questions, 'events' => $events, 'reels' => $reels, 'recipes' => $recipes, 'polls' => $polls,
            'visaNotices' => $topic->slug === 'visa-guide' ? \App\Domains\Visa\Services\VisaNoticeWatch::approved() : collect(),
            'sort' => $sort, 'format' => $format, 'members' => $members, 'related' => $related,
            'following' => $topic->isFollowedBy($userId), 'isMuted' => $topic->isMutedBy($userId),
            'canPost' => auth()->check() && $topic->canBePostedToBy(auth()->user()),
        ]);
    }

    /** One feed of every topic the member follows. */
    public function myTopics(Request $request)
    {
        $user = auth()->user();
        $followed = Topic::enabled()->whereIn('id', $this->topics->followedIds($user->id))->orderBy('sort_order')->get();

        $posts = $this->topics->feed($user->id)->with(['author', 'category'])->paginate(\App\Services\SiteOption::limit('posts_per_page', 10))->withQueryString();

        return view('topics.my-topics', compact('followed', 'posts'));
    }

    public function follow(Request $request, int $id)
    {
        $topic = Topic::enabled()->findOrFail($id);
        $following = in_array($id, $this->topics->followedIds(auth()->id()));

        if ($following) {
            $this->topics->unfollow(auth()->id(), $id);
        } else {
            $this->topics->follow(auth()->id(), $id);
        }

        if ($request->expectsJson()) {
            return response()->json(['following' => !$following]);
        }

        return back();
    }

    public function mute(int $id)
    {
        Topic::enabled()->findOrFail($id);
        $muted = $this->topics->toggleMute(auth()->id(), $id);

        return back()->with('success', $muted ? 'Muted. Its posts are left out of your feed.' : 'Unmuted.');
    }
}
