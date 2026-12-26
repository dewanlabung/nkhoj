<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Blog\Http\Controllers\DashboardController;
use App\Http\Controllers\Controller;
use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\MediaContent\Event;
use App\Models\MediaContent\Recipe;
use App\Traits\SavesOptimizedThumbnail;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Creating posts, events and recipes from the app. Mirrors the website's own rules. */
class ContentController extends Controller
{
    use SavesOptimizedThumbnail;

    public function categories()
    {
        return response()->json(['data' => Category::orderBy('sort_order')->get()]);
    }

    public function storePost(Request $request)
    {
        $data = $request->validate([
            'title'       => 'required|string|max:300',
            'body'        => 'required|string|max:50000',
            'category_id' => 'required|exists:categories,id',
            'thumbnail'   => 'nullable|image|max:4096',
        ]);

        // The app sends plain text, and the website renders post bodies as HTML.
        $lines = array_values(array_filter(array_map('trim', explode("\n", $data['body']))));

        $post = Post::create([
            'uuid'          => Str::uuid(),
            'author_id'     => $request->user()->id,
            'category_id'   => $data['category_id'],
            'slug'          => $this->uniqueSlug(Post::class, $data['title'], 'post'),
            'title'         => $data['title'],
            'excerpt'       => Str::limit($lines[0] ?? '', 200),
            'body'          => array_map(fn ($line) => ['type' => 'paragraph', 'content' => e($line)], $lines),
            'status'        => 'published',
            'post_format'   => 'article',
            'thumbnail_url' => $this->thumbnail($request, 'posts'),
            'published_at'  => now(),
        ]);

        app(DashboardController::class)->notifyFollowersOfNewPost($post);

        return $this->created($post);
    }

    public function storeEvent(Request $request)
    {
        $data = $request->validate([
            'title'       => 'required|string|max:200',
            'description' => 'nullable|string|max:5000',
            'event_type'  => 'required|in:in-person,online,hybrid',
            'starts_at'   => 'required|date',
            'ends_at'     => 'nullable|date|after:starts_at',
            'venue'       => 'nullable|string|max:200',
            'location'    => 'nullable|string|max:300',
            'thumbnail'   => 'nullable|image|max:4096',
        ]);

        // Dates are stored without a zone, so convert to the site's zone first.
        $local = fn (?string $value) => $value ? Carbon::parse($value)->setTimezone(config('app.timezone')) : null;

        $event = Event::create([
            'uuid'          => Str::uuid(),
            'user_id'       => $request->user()->id,
            'title'         => $data['title'],
            'slug'          => $this->uniqueSlug(Event::class, $data['title'], 'event'),
            'description'   => $data['description'] ?? null,
            'event_type'    => $data['event_type'],
            'starts_at'     => $local($data['starts_at']),
            'ends_at'       => $local($data['ends_at'] ?? null),
            'venue'         => $data['venue'] ?? null,
            'location'      => $data['location'] ?? null,
            'organizer'     => $request->user()->name,
            'thumbnail_url' => $this->thumbnail($request, 'events'),
            'is_published'  => true,
        ]);

        return $this->created($event);
    }

    public function storeRecipe(Request $request)
    {
        $data = $request->validate([
            'title'         => 'required|string|max:200',
            'description'   => 'nullable|string|max:1000',
            'difficulty'    => 'required|in:easy,medium,hard',
            'cook_time'     => 'nullable|integer|min:0',
            'servings'      => 'nullable|integer|min:1',
            'ingredients'   => 'required|array|max:100',
            'ingredients.*' => 'string|max:300',
            'steps'         => 'required|array|max:100',
            'steps.*'       => 'string|max:2000',
            'thumbnail'     => 'nullable|image|max:4096',
        ]);

        $recipe = Recipe::create([
            'uuid'          => Str::uuid(),
            'user_id'       => $request->user()->id,
            'title'         => $data['title'],
            'slug'          => $this->uniqueSlug(Recipe::class, $data['title'], 'recipe'),
            'description'   => $data['description'] ?? null,
            'difficulty'    => $data['difficulty'],
            'cook_time'     => $data['cook_time'] ?? null,
            'servings'      => $data['servings'] ?? 2,
            'ingredients'   => array_values(array_filter($data['ingredients'])),
            'steps'         => array_values(array_filter($data['steps'])),
            'thumbnail_url' => $this->thumbnail($request, 'recipes'),
            'is_published'  => true,
        ]);

        return $this->created($recipe);
    }

    private function created($model)
    {
        return response()->json(['data' => ['id' => $model->id, 'slug' => $model->slug]], 201);
    }

    private function thumbnail(Request $request, string $folder): ?string
    {
        return $request->hasFile('thumbnail')
            ? $this->saveOptimizedThumbnail($request->file('thumbnail'), $folder)
            : null;
    }

    /** Titles written only in Nepali can slug to nothing, hence the fallback. */
    private function uniqueSlug(string $model, string $title, string $fallback): string
    {
        $base = Str::slug($title) ?: $fallback;
        $query = fn (string $slug) => method_exists($model, 'withTrashed')
            ? $model::withTrashed()->where('slug', $slug)
            : $model::where('slug', $slug);

        for ($slug = $base, $i = 1; $query($slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
