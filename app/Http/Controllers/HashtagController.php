<?php

namespace App\Http\Controllers;

use App\Domains\Blog\Http\Controllers\TrendingController;
use App\Domains\Events\Models\Event;
use App\Domains\QnA\Models\Question;
use App\Domains\Recipes\Models\Recipe;
use App\Models\Blog\Post;
use App\Models\Blog\Tag;
use App\Models\MediaContent\Reel;
use App\Models\Notifications\NotificationPreference;
use App\Services\Hashtags;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HashtagController extends Controller
{
    public function __construct(private Hashtags $hashtags) {}

    public function index(Request $request)
    {
        $user = auth()->user();
        $followed = $user ? $this->hashtags->followedIds($user->id) : [];
        $tab = in_array($request->query('tab'), ['feed', 'following', 'discover']) ? $request->query('tab') : ($followed ? 'feed' : 'discover');
        if (!$user) $tab = 'discover';

        $data = ['tab' => $tab, 'followed' => $followed, 'settings' => $this->hashtags->settings(),
            'q' => trim((string) $request->query('q'))];

        if ($data['q'] !== '') {
            $like = '%' . addcslashes(ltrim($data['q'], '#'), '%_\\') . '%';
            $data['tab'] = 'search';
            $data['results'] = $this->hashtags->withNumbers()->where('is_blocked', false)
                ->where(fn ($q) => $q->where('name_en', 'like', $like)->orWhere('name_ne', 'like', $like))->limit(30)->get();
        } elseif ($tab === 'feed') {
            $data['posts'] = $this->hashtags->feed($user->id)->paginate(\App\Services\SiteOption::limit('posts_per_page', 12))->withQueryString();
        } elseif ($tab === 'following') {
            $data['mine'] = $this->hashtags->withNumbers()->whereIn('tags.id', $followed)->orderBy('name_en')->get();
            $data['bells'] = DB::table('tag_follows')->where('user_id', $user->id)->where('notify', true)->pluck('tag_id')->all();
            $data['muted'] = Tag::whereIn('id', $this->hashtags->mutedIds($user->id))->get();
            $data['frequency'] = DB::table('tag_digests')->where('user_id', $user->id)->value('frequency') ?: $data['settings']['default'];
            $data['byEmail'] = (bool) NotificationPreference::where('user_id', $user->id)->where('type', 'hashtags')->value('email');
        } else {
            $data['lists'] = $this->hashtags->discover($user);
        }

        return view('hashtags.index', $data);
    }

    public function show(Request $request, string $slug)
    {
        $tag = $this->hashtags->withNumbers()->where('slug', $slug)->firstOrFail();
        $sort = $request->query('sort') === 'top' ? 'top' : 'latest';
        // Not cached — safe to personalize per viewer, and $members/$related are derived from
        // the same set so they stay consistent with what $posts actually shows.
        $base = fn () => Post::published()->visibleTo(auth()->user())
            ->whereHas('tags', fn ($q) => $q->where('tags.id', $tag->id));

        $format = $request->query('type');
        $posts = $base()->with(['author', 'category'])
            ->when($format, fn ($q) => $q->where('post_format', $format))
            ->when($sort === 'top', fn ($q) => $q->orderByDesc('view_count'))
            ->latest('published_at')->paginate(\App\Services\SiteOption::limit('posts_per_page', 12))->withQueryString();

        $members = $base()->selectRaw('author_id, count(*) as total')->groupBy('author_id')
            ->orderByDesc('total')->limit(5)->with('author')->get();

        $related = DB::table('post_tag')->whereIn('post_id', $base()->select('posts.id'))->where('tag_id', '!=', $tag->id)
            ->selectRaw('tag_id, count(*) as total')->groupBy('tag_id')->orderByDesc('total')->limit(8)->pluck('tag_id');

        $userId = auth()->id();

        // Events, reels and recipes carrying this tag (separate sections from the post feed above, since each has its own card layout).
        $events = Event::where('is_published', true)->visibleTo(auth()->user())->whereHas('tags', fn ($q) => $q->where('tags.id', $tag->id))
            ->orderByDesc('starts_at')->limit(6)->get();
        $reels = Reel::where('is_published', true)->whereHas('tags', fn ($q) => $q->where('tags.id', $tag->id))
            ->latest()->limit(6)->get();
        $recipes = Recipe::where('is_published', true)->whereHas('tags', fn ($q) => $q->where('tags.id', $tag->id))
            ->latest()->limit(6)->get();
        // Questions count toward the tag's posts_total/week_total (Hashtags::crossModuleCountSql())
        // same as events/reels/recipes, so they need a section here too -- otherwise a tag whose
        // only tagged content is questions shows a nonzero count with nothing to show for it.
        $questions = Question::where('status', '!=', 'pending')->visibleTo(auth()->user())
            ->whereHas('tags', fn ($q) => $q->where('tags.id', $tag->id))
            ->withCount('answers')->latest()->limit(6)->get();

        // Where this tag sits on /trending right now, if it's in the top list at all --
        // same cached ranking, so showing it here costs nothing extra.
        $trendingPosition = TrendingController::getTrending()->search(fn ($t) => $t->id === $tag->id);
        $trendingRank = $trendingPosition === false ? null : $trendingPosition + 1;

        return view('hashtags.show', [
            'tag' => $tag, 'posts' => $posts, 'sort' => $sort, 'format' => $format, 'members' => $members,
            'trendingRank' => $trendingRank,
            'formats' => $base()->distinct()->pluck('post_format')->filter()->values(),
            'related' => $this->hashtags->withNumbers()->whereIn('tags.id', $related)->where('is_blocked', false)->get(),
            'following' => $userId && in_array($tag->id, $this->hashtags->followedIds($userId)),
            'isMuted' => $userId && in_array($tag->id, $this->hashtags->mutedIds($userId)),
            'events' => $events,
            'reels' => $reels,
            'recipes' => $recipes,
            'questions' => $questions,
        ]);
    }

    /** Small card shown when a mouse rests on a hashtag link. */
    public function card(string $slug)
    {
        $tag = $this->hashtags->withNumbers()->where('slug', $slug)->firstOrFail();

        return response()->json([
            'id' => $tag->id, 'name' => $tag->name, 'followers' => (int) $tag->followers_total,
            'posts' => (int) $tag->posts_total, 'week' => (int) $tag->week_total, 'blocked' => (bool) $tag->is_blocked,
            'following' => auth()->check() && in_array($tag->id, $this->hashtags->followedIds(auth()->id())),
            'signedIn' => auth()->check(),
        ]);
    }

    public function follow(Request $request, int $id)
    {
        $tag = Tag::findOrFail($id);
        $following = in_array($id, $this->hashtags->followedIds(auth()->id()));
        $error = $following ? null : $this->hashtags->follow(auth()->id(), $tag);
        if ($following) $this->hashtags->unfollow(auth()->id(), $id);

        if ($request->expectsJson()) {
            return response()->json(['following' => !$following && !$error, 'error' => $error], $error ? 422 : 200);
        }

        return $error ? back()->with('error', $error) : back();
    }

    public function mute(int $id)
    {
        Tag::findOrFail($id);
        $row = ['user_id' => auth()->id(), 'tag_id' => $id];
        if (DB::table('tag_mutes')->where($row)->delete()) return back()->with('success', 'Unmuted.');

        DB::table('tag_mutes')->insert($row);
        $this->hashtags->unfollow(auth()->id(), $id);

        return back()->with('success', 'Muted. Its posts are left out of your feed.');
    }

    public function bell(int $id)
    {
        DB::table('tag_follows')->where('user_id', auth()->id())->where('tag_id', $id)
            ->update(['notify' => DB::raw('1 - notify')]);

        return back();
    }

    public function summary(Request $request)
    {
        $data = $request->validate(['frequency' => 'required|in:off,daily,weekly']);
        DB::table('tag_digests')->updateOrInsert(['user_id' => auth()->id()], ['frequency' => $data['frequency']]);

        if ($this->hashtags->settings()['email']) {
            NotificationPreference::updateOrCreate(
                ['user_id' => auth()->id(), 'type' => 'hashtags'],
                ['email' => $request->boolean('email'), 'in_app' => true]
            );
        }

        return back()->with('success', 'Summary settings saved.');
    }

    /** The one-time picker on the homepage; skipping it sends no hashtags. */
    public function welcome(Request $request)
    {
        $ids = array_map('intval', (array) $request->input('tags', []));
        foreach (Tag::whereIn('id', $ids)->where('is_featured', true)->get() as $tag) {
            $this->hashtags->follow(auth()->id(), $tag);
        }
        DB::table('tag_digests')->updateOrInsert(['user_id' => auth()->id()], ['welcomed_at' => now()]);

        return back();
    }
}
