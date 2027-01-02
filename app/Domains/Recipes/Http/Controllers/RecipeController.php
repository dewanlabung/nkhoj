<?php

namespace App\Domains\Recipes\Http\Controllers;

use App\Domains\Admin\Models\CustomField;
use App\Domains\Admin\Services\CustomFieldValues;
use App\Domains\Blog\Concerns\SyncsTags;
use App\Domains\Blog\Http\Controllers\TrendingController;
use App\Domains\Blog\Models\Category as Topic;
use App\Domains\Recipes\Models\Recipe;
use App\Domains\Recipes\Models\RecipeCategory;
use App\Domains\Recipes\Models\RecipeRating;
use App\Http\Controllers\Controller;
use App\Models\Core\Widget;
use App\Traits\SavesOptimizedThumbnail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecipeController extends Controller
{
    use SavesOptimizedThumbnail;
    use SyncsTags;

    public function index(Request $request)
    {
        $tab     = $request->get('tab', 'trending');
        $cuisine = $request->get('cuisine');
        $meal    = $request->get('meal');
        $search  = trim($request->get('q', ''));

        $base = fn () => Recipe::with('user')->published()
            ->when($cuisine, fn ($q) => $q->where('cuisine_type', $cuisine))
            ->when($meal, fn ($q) => $q->where('meal_type', $meal))
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%")));

        $query = $base();

        // Trending: view_count decayed by age (same gravity as site-wide hashtag trending), not a flat
        // 6-month view-count sort — a recipe racking up views fast outranks an older one with a bigger
        // raw total, and it fades out gradually instead of dropping off a hard cutoff.
        // GREATEST(...,0) floors age at zero: a clock skew between the app's writes and the DB's own
        // NOW() can otherwise make a brand new row look negative hours old, and POW() of a negative
        // base to this fractional exponent is undefined -- MySQL errors instead of returning NaN.
        $decayScore = 'views_count / POW(GREATEST(TIMESTAMPDIFF(HOUR, created_at, NOW()), 0) + 2, ' . TrendingController::GRAVITY . ')';

        $recipes = match ($tab) {
            'newest'    => $query->latest('created_at'),
            'popular'   => $query->orderByDesc('views_count'),
            'favourite' => $query->orderByDesc('rating_avg'),
            default     => $query->where('created_at', '>=', now()->subMonths(6))->orderByRaw("{$decayScore} DESC"),
        };
        $recipes = $recipes->paginate(18)->withQueryString();

        if ($tab === 'trending' && $recipes->isEmpty() && !$search && !$cuisine && !$meal) {
            $recipes = $base()->orderByDesc('views_count')->paginate(18)->withQueryString();
        }

        $cuisines = $base()->whereNotNull('cuisine_type')->distinct()->pluck('cuisine_type')->filter()->sort()->values();
        $meals    = $base()->whereNotNull('meal_type')->distinct()->pluck('meal_type')->filter()->sort()->values();

        $featured = (!$search && !$cuisine && !$meal && $tab === 'trending')
            ? Recipe::with('user')->published()->where('is_featured', true)->limit(4)->get()
            : collect();

        $trendingTags = TrendingController::getTrending(10, 'recipe');

        return view('recipes.index', compact('recipes', 'cuisines', 'meals', 'featured', 'tab', 'cuisine', 'meal', 'search', 'trendingTags'));
    }

    public function show(string $slug)
    {
        $recipe = Recipe::where('slug', $slug)->where('is_published', true)->with(['user', 'tags', 'topic'])->firstOrFail();
        $recipe->increment('views_count');

        $isLiked = $recipe->isLikedBy(auth()->user());
        $myRating = auth()->check() ? $recipe->ratings()->where('user_id', auth()->id())->first() : null;
        $ratings  = $recipe->ratings()->with('user')->latest()->limit(20)->get();

        $related = Recipe::where('is_published', true)->where('id', '!=', $recipe->id)
            ->where(fn ($q) => $q->where('cuisine_type', $recipe->cuisine_type)->orWhere('meal_type', $recipe->meal_type))
            ->latest()->limit(4)->get();

        $customFields = CustomFieldValues::forDisplay($recipe, 'recipe');

        $sidebarWidgets = Widget::forPosition('sidebar')->merge(Widget::forPosition('recipe_sidebar'));
        $widgetData = Widget::dataFor($sidebarWidgets);

        return view('recipes.show', compact('recipe', 'isLiked', 'myRating', 'ratings', 'related', 'customFields', 'sidebarWidgets', 'widgetData'));
    }

    public function create()
    {
        \App\Support\PostFormats::require('recipe');
        $recipeCategories = RecipeCategory::active()->get();
        $topics = Topic::roots()->enabled()->orderBy('sort_order')->with(['children' => fn ($q) => $q->enabled()->orderBy('sort_order')])->get()
            ->filter(fn (Topic $t) => $t->canBePostedToBy(auth()->user()));
        $customFields = CustomField::activeFor('recipe')->where('show_in_registration', true)->values();
        return view('recipes.create', compact('recipeCategories', 'topics', 'customFields'));
    }

    /** @throws ValidationException */
    private function guardTopicChoice(int $topicId): void
    {
        $topic = Topic::find($topicId);
        if (!$topic || !$topic->is_active) {
            throw ValidationException::withMessages(['category_id' => 'Pick a topic that is open to new posts.']);
        }
        if (!$topic->canBePostedToBy(auth()->user())) {
            throw ValidationException::withMessages(['category_id' => 'Only ' . lcfirst($topic->whoCanPostLabel()) . ' can post in ' . $topic->name_en . '.']);
        }
        if (!$topic->allowsPostType('recipe')) {
            throw ValidationException::withMessages(['category_id' => $topic->name_en . ' doesn\'t accept recipes.']);
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title'               => 'required|string|max:200',
            'description'         => 'nullable|string|max:500',
            'body'                => 'required|string',
            'notes'               => 'nullable|string|max:2000',
            'category_id'         => 'nullable|exists:categories,id',
            'cuisine_type'        => 'nullable|string|max:100',
            'meal_type'           => 'nullable|string|max:50',
            'difficulty'          => 'nullable|in:easy,medium,hard',
            'prep_time'           => 'nullable|string|max:50',
            'cook_time'           => 'nullable|string|max:50',
            'servings'            => 'nullable|string|max:50',
            'ingredients'         => 'nullable|array',
            'ingredients.*.amount' => 'nullable|string|max:50',
            'ingredients.*.item'   => 'nullable|string|max:200',
            'thumbnail'           => 'nullable|image|max:4096',
            'thumbnail_url'       => 'nullable|url|max:2000',
            'tags'                => 'nullable|string',
        ]);
    }

    public function store(Request $request)
    {
        \App\Support\PostFormats::require('recipe');
        $data = $this->validated($request);

        if (!empty($data['category_id'])) {
            $this->guardTopicChoice((int) $data['category_id']);
        }

        $slug = Str::slug($data['title']);
        $base = $slug ?: 'recipe'; $i = 1;
        while (Recipe::where('slug', $slug)->exists()) { $slug = "{$base}-{$i}"; $i++; }

        $thumbnailUrl = $data['thumbnail_url'] ?? null;
        if ($request->hasFile('thumbnail')) {
            $thumbnailUrl = $this->saveOptimizedThumbnail($request->file('thumbnail'), 'recipes');
        }

        $ingredients = array_values(array_filter($data['ingredients'] ?? [], fn ($i) => trim($i['item'] ?? '') !== ''));

        // Custom fields are checked before the recipe is created, so a bad value never
        // leaves a half-created recipe behind.
        $customFieldInput = $request->input('custom_fields', []);
        $customFieldErrors = CustomFieldValues::validationErrors('recipe', $customFieldInput);
        if ($customFieldErrors) {
            throw ValidationException::withMessages($customFieldErrors);
        }

        $recipe = DB::transaction(function () use ($data, $slug, $thumbnailUrl, $ingredients, $customFieldInput) {
            $recipe = Recipe::create([
                'uuid'          => (string) Str::uuid(),
                'user_id'       => auth()->id(),
                'title'         => $data['title'],
                'slug'          => $slug,
                'description'   => $data['description'] ?? null,
                'body'          => $data['body'],
                'notes'         => $data['notes'] ?? null,
                'category_id'   => $data['category_id'] ?? null,
                'cuisine_type'  => $data['cuisine_type'] ?? null,
                'meal_type'     => $data['meal_type'] ?? null,
                'difficulty'    => $data['difficulty'] ?? 'easy',
                'prep_time'     => $data['prep_time'] ?? null,
                'cook_time'     => $data['cook_time'] ?? null,
                'servings'      => $data['servings'] ?? null,
                'ingredients'   => $ingredients,
                'thumbnail_url' => $thumbnailUrl,
                'is_published'  => !\App\Services\PostApproval::holdsNew(auth()->user()),
            ]);

            CustomFieldValues::apply($recipe, 'recipe', $customFieldInput);

            return $recipe;
        });

        $this->syncTagsOnto($recipe, $data['tags'] ?? '', $data['title'] . "\n" . ($data['description'] ?? ''));

        if (!$recipe->is_published) {
            return redirect('/recipe')->with('success', 'Your recipe is awaiting approval.');
        }

        return redirect("/recipe/{$recipe->slug}")->with('success', 'Recipe published!');
    }

    public function edit(Recipe $recipe)
    {
        // Admins can also edit, so an AI-generated draft recipe can be reviewed and
        // tweaked by whichever admin is checking Admin > AI Content, not only the
        // system admin account ai:generate-recipes happened to save it under.
        abort_unless(auth()->id() === $recipe->user_id || auth()->user()->isAdmin(), 403);

        $recipeCategories = RecipeCategory::active()->get();
        $topics = Topic::roots()->enabled()->orderBy('sort_order')->with(['children' => fn ($q) => $q->enabled()->orderBy('sort_order')])->get()
            ->filter(fn (Topic $t) => $t->canBePostedToBy(auth()->user()));
        $currentTags = $recipe->tags->pluck('name_en')->implode(', ');

        $saved = $recipe->customFieldValueMap();
        $customFields = CustomField::activeFor('recipe')->map(function (CustomField $f) use ($saved) {
            $f->value = $saved[$f->id] ?? null;
            return $f;
        });

        return view('recipes.edit', compact('recipe', 'recipeCategories', 'topics', 'currentTags', 'customFields'));
    }

    public function update(Request $request, Recipe $recipe)
    {
        abort_unless(auth()->id() === $recipe->user_id || auth()->user()->isAdmin(), 403);

        $data = $this->validated($request);

        if (!empty($data['category_id']) && (int) $data['category_id'] !== $recipe->category_id) {
            $this->guardTopicChoice((int) $data['category_id']);
        }

        $thumbnailUrl = $data['thumbnail_url'] ?? $recipe->thumbnail_url;
        if ($request->hasFile('thumbnail')) {
            $thumbnailUrl = $this->saveOptimizedThumbnail($request->file('thumbnail'), 'recipes');
        }

        $ingredients = array_values(array_filter($data['ingredients'] ?? [], fn ($i) => trim($i['item'] ?? '') !== ''));

        $recipe->update([
            'title'         => $data['title'],
            'description'   => $data['description'] ?? null,
            'body'          => $data['body'],
            'notes'         => $data['notes'] ?? null,
            'category_id'   => $data['category_id'] ?? null,
            'cuisine_type'  => $data['cuisine_type'] ?? null,
            'meal_type'     => $data['meal_type'] ?? null,
            'difficulty'    => $data['difficulty'] ?? 'easy',
            'prep_time'     => $data['prep_time'] ?? null,
            'cook_time'     => $data['cook_time'] ?? null,
            'servings'      => $data['servings'] ?? null,
            'ingredients'   => $ingredients,
            'thumbnail_url' => $thumbnailUrl,
        ]);

        CustomFieldValues::save($recipe, 'recipe', $request->input('custom_fields', []));

        $this->syncTagsOnto($recipe, $data['tags'] ?? '', $data['title'] . "\n" . ($data['description'] ?? ''));

        return redirect("/recipe/{$recipe->slug}")->with('success', 'Recipe updated!');
    }

    public function destroy(Recipe $recipe)
    {
        abort_unless(auth()->id() === $recipe->user_id, 403);
        $recipe->delete();
        return redirect('/recipe')->with('success', 'Recipe deleted.');
    }

    public function like(Recipe $recipe)
    {
        $userId = auth()->id();
        $existing = $recipe->likes()->where('user_id', $userId)->first();
        if ($existing) {
            $existing->delete();
            $recipe->decrement('likes_count');
            $liked = false;
        } else {
            $recipe->likes()->create(['user_id' => $userId]);
            $recipe->increment('likes_count');
            $liked = true;
        }
        return response()->json(['liked' => $liked, 'count' => $recipe->fresh()->likes_count]);
    }

    public function rate(Request $request, Recipe $recipe)
    {
        $data = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:1000',
        ]);

        RecipeRating::updateOrCreate(
            ['recipe_id' => $recipe->id, 'user_id' => auth()->id()],
            $data
        );

        $agg = $recipe->ratings()->selectRaw('avg(rating) as avg_rating, count(*) as total')->first();
        $recipe->update([
            'rating_avg'    => round((float) $agg->avg_rating, 2),
            'ratings_count' => (int) $agg->total,
        ]);

        return response()->json([
            'rating_avg'    => $recipe->rating_avg,
            'ratings_count' => $recipe->ratings_count,
        ]);
    }
}
