<?php

namespace App\Domains\Blog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Domains\Blog\Models\PostRecipeRating;
use App\Models\Blog\Post;
use Illuminate\Http\Request;

/** The recipe discovery hub: /recipe lists Post rows with post_format='recipe'. */
class RecipeController extends Controller
{
    public function index(Request $request)
    {
        $tab     = $request->get('tab', 'trending');
        $cuisine = $request->get('cuisine');
        $meal    = $request->get('meal');
        $search  = trim($request->get('q', ''));

        $base = fn () => Post::withoutBody()->with('author')->published()->where('post_format', 'recipe')
            ->when($cuisine, fn ($q) => $q->where('recipe_cuisine_type', $cuisine))
            ->when($meal, fn ($q) => $q->where('recipe_meal_type', $meal))
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', "%{$search}%")->orWhere('excerpt', 'like', "%{$search}%")));

        $query = $base()->withCount(['reactions as likes_count']);

        // Trending: view_count decayed by age (same gravity as site-wide hashtag trending), not a flat
        // 30-day view-count sort — a recipe racking up views fast outranks an older one with a bigger
        // raw total, and it fades out gradually instead of dropping off a hard cutoff.
        $decayScore = 'view_count / POW(TIMESTAMPDIFF(HOUR, published_at, NOW()) + 2, ' . TrendingController::GRAVITY . ')';

        $recipes = match ($tab) {
            'newest'    => $query->latest('published_at'),
            'popular'   => $query->orderByDesc('view_count'),
            'favourite' => $query->orderByDesc('recipe_rating_avg'),
            default     => $query->where('published_at', '>=', now()->subMonths(6))->orderByRaw("{$decayScore} DESC"),
        };
        $recipes = $recipes->paginate(18)->withQueryString();

        if ($tab === 'trending' && $recipes->isEmpty() && !$search && !$cuisine && !$meal) {
            $recipes = $base()->withCount(['reactions as likes_count'])->orderByDesc('view_count')->paginate(18)->withQueryString();
        }

        $cuisines = $base()->whereNotNull('recipe_cuisine_type')->distinct()->pluck('recipe_cuisine_type')->filter()->sort()->values();
        $meals    = $base()->whereNotNull('recipe_meal_type')->distinct()->pluck('recipe_meal_type')->filter()->sort()->values();

        $featured = (!$search && !$cuisine && !$meal && $tab === 'trending')
            ? Post::withoutBody()->with('author')->published()->where('post_format', 'recipe')->where('is_featured', true)->limit(4)->get()
            : collect();

        $trendingTags = TrendingController::getTrending(10, 'recipe');

        return view('recipes.index', compact('recipes', 'cuisines', 'meals', 'featured', 'tab', 'cuisine', 'meal', 'search', 'trendingTags'));
    }

    /** Old recipe URLs now live at the normal post page. */
    public function show(string $slug)
    {
        $post = Post::published()->where('post_format', 'recipe')->where('slug', $slug)->first();
        abort_unless($post, 404);

        return redirect('/posts/' . $post->slug, 301);
    }

    public function create()
    {
        return redirect('/posts/create?format=recipe');
    }

    public function rate(Request $request, int $id)
    {
        $post = Post::published()->where('post_format', 'recipe')->findOrFail($id);
        $data = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:1000',
        ]);

        PostRecipeRating::updateOrCreate(
            ['post_id' => $post->id, 'user_id' => auth()->id()],
            $data
        );

        $agg = $post->recipeRatings()->selectRaw('avg(rating) as avg_rating, count(*) as total')->first();
        $post->update([
            'recipe_rating_avg'    => round((float) $agg->avg_rating, 2),
            'recipe_ratings_count' => (int) $agg->total,
        ]);

        return back()->with('success', 'Thanks for rating this recipe!');
    }
}
