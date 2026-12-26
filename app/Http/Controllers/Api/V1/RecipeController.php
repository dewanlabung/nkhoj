<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\MediaContent\Recipe;
use Illuminate\Http\Request;

class RecipeController extends ContentController
{
    public function index(Request $request)
    {
        $query = Recipe::where('is_published', true)
            ->with('author:id,name,username')
            ->select('id', 'title', 'slug', 'description', 'thumbnail_url', 'cuisine_type', 'meal_type', 'difficulty', 'prep_time', 'cook_time', 'servings', 'rating_avg', 'ratings_count', 'likes_count', 'views_count', 'user_id');

        if ($s = $request->query('q')) {
            $query->where('title', 'like', "%{$s}%");
        }
        if ($cuisine = $request->query('cuisine')) {
            $query->where('cuisine_type', $cuisine);
        }
        if ($meal = $request->query('meal')) {
            $query->where('meal_type', $meal);
        }

        $recipes = $query->orderByDesc('likes_count')->paginate(20)->withQueryString();

        return response()->json([
            'data' => $recipes->items(),
            'meta' => [
                'current_page' => $recipes->currentPage(),
                'last_page'    => $recipes->lastPage(),
                'per_page'     => $recipes->perPage(),
                'total'        => $recipes->total(),
            ],
        ]);
    }

    public function show(string $slug)
    {
        $recipe = Recipe::where('slug', $slug)->where('is_published', true)
            ->with('author:id,name,username')
            ->firstOrFail();

        return response()->json(['data' => $recipe]);
    }

    public function mine(Request $request)
    {
        return $this->paged(Recipe::where('user_id', $request->user()->id)->latest('id'));
    }

    public function mineShow(int $id)
    {
        $item = Recipe::findOrFail($id);
        $this->own($item);

        return $this->one($item);
    }

    public function store(Request $request)
    {
        $data = $this->check($request, true);
        $data['servings'] ??= 2;
        $item = Recipe::create($data + [
            'uuid'          => \Illuminate\Support\Str::uuid(),
            'user_id'       => $request->user()->id,
            'slug'          => $this->slug('recipes', $data['title'], 'recipe'),
            'thumbnail_url' => $this->image('thumbnail', 'recipes'),
            'is_published'  => true,
        ]);

        return $this->one($item->only('id', 'slug'), 201);
    }

    public function update(Request $request, int $id)
    {
        $item = Recipe::findOrFail($id);
        $this->own($item);
        $data = $this->check($request, false);
        if ($url = $this->image('thumbnail', 'recipes')) {
            $data['thumbnail_url'] = $url;
        }
        $item->update($data);

        return $this->one($item->only('id', 'slug'));
    }

    public function destroy(int $id)
    {
        $item = Recipe::findOrFail($id);
        $this->own($item);
        $item->delete();

        return $this->done();
    }

    private function check(Request $request, bool $new): array
    {
        $required = $new ? 'required' : 'sometimes|required';

        $data = $request->validate([
            'title'         => "{$required}|string|max:200",
            'difficulty'    => "{$required}|in:easy,medium,hard",
            'description'   => 'nullable|string|max:1000',
            'cuisine_type'  => 'nullable|string|max:100',
            'meal_type'     => 'nullable|string|max:50',
            'prep_time'     => 'nullable|integer|min:0',
            'cook_time'     => 'nullable|integer|min:0',
            'servings'      => 'nullable|integer|min:1',
            'ingredients'   => 'nullable|array|max:100',
            'ingredients.*' => 'nullable|string|max:300',
            'steps'         => 'nullable|array|max:100',
            'steps.*'       => 'nullable|string|max:2000',
            'thumbnail' => 'nullable|image|max:4096',
        ]);
        unset($data['thumbnail']);

        foreach (['ingredients', 'steps'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = array_values(array_filter($data[$field] ?? []));
            }
        }

        return $data;
    }
}
