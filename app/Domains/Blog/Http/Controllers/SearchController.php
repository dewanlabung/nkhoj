<?php

namespace App\Domains\Blog\Http\Controllers;

use App\Http\Controllers\Controller;

use App\Models\MediaContent\Event;
use App\Models\Blog\Post;
use App\Domains\Recipes\Models\Recipe;
use App\Models\QnA\Question;
use App\Models\LoggingAnalytics\SearchLog;
use App\Models\SocialPages\SocialPage;
use App\Models\UserEngagement\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SearchController extends Controller
{
    public function index(Request $request)
    {
        $query = trim($request->get('q', ''));
        $type  = $request->get('type', 'all');

        // A search for "#word" goes straight to that hashtag.
        if (str_starts_with($query, '#') && app(\App\Services\Hashtags::class)->settings()['replace_tag_page']) {
            $tag = \App\Models\Blog\Tag::where('slug', \App\Services\Hashtags::slug($query))->first();
            if ($tag) return redirect('/hashtags/' . rawurlencode($tag->slug));
        }

        $results = null;
        $searchLogId = null;
        $counts  = [
            'all'      => 0,
            'posts'    => 0,
            'pages'    => 0,
            'events'   => 0,
            'users'    => 0,
            'questions'=> 0,
            'recipes'  => 0,
        ];

        $trending = DB::table('search_logs')
            ->select('query', DB::raw('COUNT(*) as total'))
            ->where('created_at', '>=', now()->subDays(7))
            ->groupBy('query')
            ->orderByDesc('total')
            ->limit(8)
            ->pluck('query');

        // Recent searches and suggested people for empty state
        $recent = collect();
        $suggested = collect();

        if ($query === '') {
            if (auth()->check()) {
                $recent = DB::table('search_logs')
                    ->where('user_id', auth()->id())
                    ->orderByDesc('created_at')
                    ->limit(40)
                    ->pluck('query')
                    ->unique()
                    ->take(8)
                    ->values();
            }

            $suggested = User::query()
                ->when(auth()->check(), fn($q) => $q->where('id', '!=', auth()->id()))
                ->latest()
                ->limit(6)
                ->get(['id', 'name', 'username', 'avatar_url', 'bio']);
        }

        if ($query !== '') {
            $like = "%{$query}%";
            $ft   = $query; // for MATCH…AGAINST

            $counts['posts'] = Post::published()->visibleTo(auth()->user())
                ->where(fn($q) => $q->whereRaw('MATCH(title,excerpt) AGAINST(? IN BOOLEAN MODE)', [$ft])
                    ->orWhere('title', 'like', $like))
                ->count();

            // social_pages.categories is a JSON array; search name, page_type, bio instead
            $counts['pages'] = SocialPage::where('status', 'active')
                ->where(fn($q) => $q->whereRaw('MATCH(name,bio) AGAINST(? IN BOOLEAN MODE)', [$ft])
                    ->orWhere('name', 'like', $like)
                    ->orWhere('page_type', 'like', $like))
                ->count();

            $counts['events'] = Event::where('is_published', true)->visibleTo(auth()->user())
                ->where(fn($q) => $q->whereRaw('MATCH(title,description) AGAINST(? IN BOOLEAN MODE)', [$ft])
                    ->orWhere('title', 'like', $like)
                    ->orWhere('venue', 'like', $like))
                ->count();

            $counts['users'] = User::where(fn($q) => $q->where('name', 'like', $like)
                ->orWhere('username', 'like', $like)
                ->orWhere('bio', 'like', $like))
                ->count();

            $counts['questions'] = Question::where('is_private', false)->visibleTo(auth()->user())
                ->where(fn($q) => $q->whereRaw('MATCH(title,content) AGAINST(? IN BOOLEAN MODE)', [$ft])
                ->orWhere('title', 'like', $like))
                ->count();

            $counts['recipes'] = Recipe::published()
                ->where(fn($q) => $q->whereRaw('MATCH(title,description) AGAINST(? IN BOOLEAN MODE)', [$ft])
                    ->orWhere('title', 'like', $like)
                    ->orWhere('cuisine_type', 'like', $like))
                ->count();

            $counts['all'] = array_sum(array_values($counts));

            $searchLogId = DB::table('search_logs')->insertGetId([
                'user_id'       => auth()->id(),
                'query'         => $query,
                'results_count' => $counts['all'],
                'ip'            => $request->ip(),
                'country'       => \App\Services\GeoIp::countryFor($request->ip()),
                'device_type'   => \App\Support\DeviceType::fromUserAgent($request->userAgent()),
                'search_type'   => $type,
                'created_at'    => now(),
            ]);

            $results = match ($type) {
                'posts' => Post::with(['author', 'category', 'tags'])
                    ->published()
                    ->visibleTo(auth()->user())
                    ->where(fn($q) => $q->whereRaw('MATCH(title,excerpt) AGAINST(? IN BOOLEAN MODE)', [$ft])
                        ->orWhere('title', 'like', $like))
                    ->orderByRaw("CASE WHEN title LIKE ? THEN 0 ELSE 1 END", [$like])
                    ->orderByDesc('published_at')
                    ->paginate(12)
                    ->withQueryString(),

                'pages' => SocialPage::where('status', 'active')
                    ->where(fn($q) => $q->whereRaw('MATCH(name,bio) AGAINST(? IN BOOLEAN MODE)', [$ft])
                        ->orWhere('name', 'like', $like)
                        ->orWhere('page_type', 'like', $like))
                    ->orderByRaw("CASE WHEN name LIKE ? THEN 0 ELSE 1 END", [$like])
                    ->orderByDesc('followers_count')
                    ->paginate(12)
                    ->withQueryString(),

                'events' => Event::where('is_published', true)->visibleTo(auth()->user())
                    ->where(fn($q) => $q->whereRaw('MATCH(title,description) AGAINST(? IN BOOLEAN MODE)', [$ft])
                        ->orWhere('title', 'like', $like)
                        ->orWhere('venue', 'like', $like))
                    ->orderByRaw("CASE WHEN title LIKE ? THEN 0 ELSE 1 END", [$like])
                    ->orderBy('starts_at')
                    ->paginate(12)
                    ->withQueryString(),

                'users' => User::where(fn($q) => $q->where('name', 'like', $like)
                    ->orWhere('username', 'like', $like)
                    ->orWhere('bio', 'like', $like))
                    ->orderByRaw("CASE WHEN name LIKE ? OR username LIKE ? THEN 0 ELSE 1 END", [$like, $like])
                    ->latest()
                    ->paginate(12)
                    ->withQueryString(),

                'questions' => Question::with(['user', 'category'])
                    ->where('is_private', false)
                    ->visibleTo(auth()->user())
                    ->where(fn($q) => $q->whereRaw('MATCH(title,content) AGAINST(? IN BOOLEAN MODE)', [$ft])
                        ->orWhere('title', 'like', $like))
                    ->orderByRaw("CASE WHEN title LIKE ? THEN 0 ELSE 1 END", [$like])
                    ->latest()
                    ->paginate(12)
                    ->withQueryString(),

                'recipes' => Recipe::with('user')->published()
                    ->where(fn($q) => $q->whereRaw('MATCH(title,description) AGAINST(? IN BOOLEAN MODE)', [$ft])
                        ->orWhere('title', 'like', $like)
                        ->orWhere('cuisine_type', 'like', $like))
                    ->orderByRaw("CASE WHEN title LIKE ? THEN 0 ELSE 1 END", [$like])
                    ->latest()
                    ->paginate(12)
                    ->withQueryString(),

                default => $this->allResults($query, $like, $ft),
            };
        }

        return view('search', compact('query', 'type', 'results', 'counts', 'trending', 'recent', 'suggested', 'searchLogId'));
    }

    /**
     * Beacon from the search results page: a result link was clicked.
     * Fire-and-forget — invalid input is just dropped, never surfaced to the visitor.
     */
    public function trackClick(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'search_log_id' => ['nullable', 'integer', 'exists:search_logs,id'],
            'result_type'   => ['required', 'string', 'in:post,event,page,question,recipe,user'],
            'result_id'     => ['required', 'integer', 'min:1'],
            'position'      => ['required', 'integer', 'min:1', 'max:200'],
        ]);

        DB::table('search_result_clicks')->insert([
            'search_log_id' => $data['search_log_id'] ?? null,
            'result_type'   => $data['result_type'],
            'result_id'     => $data['result_id'],
            'position'      => $data['position'],
            'created_at'    => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    public function suggest(Request $request): \Illuminate\Http\JsonResponse
    {
        $query = trim($request->get('q', ''));

        if (strlen($query) < 2) {
            return response()->json([]);
        }

        $like = "%{$query}%";
        $results = [];

        $posts = Post::published()
            ->visibleTo(auth()->user())
            ->where('title', 'like', $like)
            ->orderByDesc('view_count')
            ->limit(4)
            ->get(['id', 'title', 'slug', 'thumbnail_url']);

        foreach ($posts as $p) {
            $results[] = ['type' => 'post', 'label' => $p->title, 'url' => '/posts/' . $p->slug, 'icon' => '📰'];
        }

        $pages = SocialPage::where('status', 'active')
            ->where('name', 'like', $like)
            ->limit(2)
            ->get(['id', 'name', 'slug']);

        foreach ($pages as $p) {
            $results[] = ['type' => 'page', 'label' => $p->name, 'url' => '/pages/' . $p->slug, 'icon' => '📄'];
        }

        $users = User::where('name', 'like', $like)
            ->orWhere('username', 'like', $like)
            ->limit(2)
            ->get(['id', 'name', 'username']);

        foreach ($users as $u) {
            $results[] = ['type' => 'user', 'label' => $u->name . ' @' . $u->username, 'url' => '/profile/' . $u->username, 'icon' => '👤'];
        }

        $events = Event::where('is_published', true)->visibleTo(auth()->user())
            ->where('title', 'like', $like)
            ->limit(2)
            ->get(['id', 'title', 'slug', 'uuid']);

        foreach ($events as $e) {
            $results[] = ['type' => 'event', 'label' => $e->title, 'url' => '/events/' . ($e->slug ?? $e->uuid), 'icon' => '📅'];
        }

        return response()->json(array_slice($results, 0, 8));
    }

    private function allResults(string $query, string $like, string $ft = ''): array
    {
        $ft = $ft ?: $query;
        return [
            'posts' => Post::with(['author', 'category'])
                ->published()
                ->visibleTo(auth()->user())
                ->where(fn($q) => $q->whereRaw('MATCH(title,excerpt) AGAINST(? IN BOOLEAN MODE)', [$ft])
                    ->orWhere('title', 'like', $like))
                ->orderByRaw("CASE WHEN title LIKE ? THEN 0 ELSE 1 END", [$like])
                ->orderByDesc('published_at')
                ->limit(4)->get(),

            'pages' => SocialPage::where('status', 'active')
                ->where(fn($q) => $q->whereRaw('MATCH(name,bio) AGAINST(? IN BOOLEAN MODE)', [$ft])
                    ->orWhere('name', 'like', $like)
                    ->orWhere('page_type', 'like', $like))
                ->orderByRaw("CASE WHEN name LIKE ? THEN 0 ELSE 1 END", [$like])
                ->orderByDesc('followers_count')
                ->limit(4)->get(),

            'events' => Event::where('is_published', true)->visibleTo(auth()->user())
                ->where(fn($q) => $q->whereRaw('MATCH(title,description) AGAINST(? IN BOOLEAN MODE)', [$ft])
                    ->orWhere('title', 'like', $like)
                    ->orWhere('venue', 'like', $like))
                ->orderByRaw("CASE WHEN title LIKE ? THEN 0 ELSE 1 END", [$like])
                ->orderBy('starts_at')
                ->limit(4)->get(),

            'users' => User::where(fn($q) => $q->where('name', 'like', $like)
                ->orWhere('username', 'like', $like))
                ->orderByRaw("CASE WHEN name LIKE ? THEN 0 ELSE 1 END", [$like])
                ->limit(4)->get(),

            'questions' => Question::with('user')
                ->where('is_private', false)
                ->visibleTo(auth()->user())
                ->where(fn($q) => $q->whereRaw('MATCH(title,content) AGAINST(? IN BOOLEAN MODE)', [$ft])
                    ->orWhere('title', 'like', $like))
                ->orderByRaw("CASE WHEN title LIKE ? THEN 0 ELSE 1 END", [$like])
                ->latest()->limit(4)->get(),

            'recipes' => Recipe::with('user')->published()
                ->where(fn($q) => $q->whereRaw('MATCH(title,description) AGAINST(? IN BOOLEAN MODE)', [$ft])
                    ->orWhere('title', 'like', $like)
                    ->orWhere('cuisine_type', 'like', $like))
                ->orderByRaw("CASE WHEN title LIKE ? THEN 0 ELSE 1 END", [$like])
                ->limit(4)->get(),
        ];
    }
}
