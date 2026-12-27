<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Admin\Models\CustomField;
use App\Domains\Admin\Services\CustomFieldValues;
use App\Models\Blog\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Recipes are Post rows with post_format='recipe'. The JSON contract (field
 * names in/out) is kept the same as the old dedicated Recipe module so
 * existing app builds keep working.
 */
class RecipeController extends ContentController
{
    public function index(Request $request)
    {
        $query = Post::published()->where('post_format', 'recipe')
            ->withCount(['reactions as likes_count'])
            ->with('author:id,name,username');

        if ($s = $request->query('q')) {
            $query->where('title', 'like', "%{$s}%");
        }
        if ($cuisine = $request->query('cuisine')) {
            $query->where('recipe_cuisine_type', $cuisine);
        }
        if ($meal = $request->query('meal')) {
            $query->where('recipe_meal_type', $meal);
        }

        $recipes = $query->orderByDesc('likes_count')->paginate(20)->withQueryString();

        return response()->json([
            'data' => array_map([$this, 'present'], $recipes->items()),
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
        $recipe = Post::published()->where('post_format', 'recipe')->where('slug', $slug)
            ->withCount(['reactions as likes_count'])
            ->with('author:id,name,username')
            ->firstOrFail();

        return response()->json(['data' => $this->present($recipe, true)]);
    }

    public function mine(Request $request)
    {
        $query = Post::where('author_id', $request->user()->id)->where('post_format', 'recipe')
            ->withCount(['reactions as likes_count'])
            ->latest('id');

        return $this->paged($query, fn ($recipe) => $this->present($recipe, true));
    }

    public function mineShow(int $id)
    {
        $item = Post::where('post_format', 'recipe')->findOrFail($id);
        $this->own($item, 'author_id');

        return $this->one($this->present($item, true) + ['custom_fields' => $this->customFieldsFor($item, true)]);
    }

    public function store(Request $request)
    {
        $data = $this->check($request, true);
        $data['servings'] ??= 2;

        $customFieldInput = $request->input('custom_fields', []);
        $errors = CustomFieldValues::validationErrors('recipe', $customFieldInput);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $item = DB::transaction(function () use ($request, $data, $customFieldInput) {
            $item = Post::create([
                'uuid'               => (string) Str::uuid(),
                'author_id'          => $request->user()->id,
                'category_id'        => null,
                'slug'               => $this->slug('posts', $data['title'], 'recipe'),
                'title'              => $data['title'],
                'excerpt'            => $data['description'] ?? null,
                'body'               => $this->stepsToBody($data['steps'] ?? []),
                'status'             => 'published',
                'published_at'       => now(),
                'post_format'        => 'recipe',
                'thumbnail_url'      => $this->image('thumbnail', 'recipes'),
                'recipe_cuisine_type' => $data['cuisine_type'] ?? null,
                'recipe_meal_type'    => $data['meal_type'] ?? null,
                'recipe_difficulty'   => $data['difficulty'],
                'recipe_prep_time'    => isset($data['prep_time']) ? "{$data['prep_time']} mins" : null,
                'recipe_cook_time'    => isset($data['cook_time']) ? "{$data['cook_time']} mins" : null,
                'recipe_servings'     => (string) $data['servings'],
                'recipe_ingredients'  => $this->ingredientsToObjects($data['ingredients'] ?? []),
            ]);
            CustomFieldValues::apply($item, 'recipe', $customFieldInput);

            return $item;
        });

        return $this->one($item->only('id', 'slug'), 201);
    }

    public function update(Request $request, int $id)
    {
        $item = Post::where('post_format', 'recipe')->findOrFail($id);
        $this->own($item, 'author_id');
        $data = $this->check($request, false);

        $update = [];
        if (array_key_exists('title', $data)) $update['title'] = $data['title'];
        if (array_key_exists('description', $data)) $update['excerpt'] = $data['description'];
        if (array_key_exists('steps', $data)) $update['body'] = $this->stepsToBody($data['steps']);
        if (array_key_exists('cuisine_type', $data)) $update['recipe_cuisine_type'] = $data['cuisine_type'];
        if (array_key_exists('meal_type', $data)) $update['recipe_meal_type'] = $data['meal_type'];
        if (array_key_exists('difficulty', $data)) $update['recipe_difficulty'] = $data['difficulty'];
        if (array_key_exists('prep_time', $data)) $update['recipe_prep_time'] = $data['prep_time'] !== null ? "{$data['prep_time']} mins" : null;
        if (array_key_exists('cook_time', $data)) $update['recipe_cook_time'] = $data['cook_time'] !== null ? "{$data['cook_time']} mins" : null;
        if (array_key_exists('servings', $data)) $update['recipe_servings'] = (string) $data['servings'];
        if (array_key_exists('ingredients', $data)) $update['recipe_ingredients'] = $this->ingredientsToObjects($data['ingredients']);

        if ($url = $this->image('thumbnail', 'recipes')) {
            $update['thumbnail_url'] = $url;
        }

        $item->update($update);

        if ($request->has('custom_fields')) {
            CustomFieldValues::save($item, 'recipe', $request->input('custom_fields', []));
        }

        return $this->one($item->only('id', 'slug'));
    }

    public function destroy(int $id)
    {
        $item = Post::where('post_format', 'recipe')->findOrFail($id);
        $this->own($item, 'author_id');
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

    private function stepsToBody(array $steps): array
    {
        return array_values(array_map(
            fn ($step, $i) => ['type' => 'paragraph', 'content' => ($i + 1) . '. ' . $step],
            $steps,
            array_keys($steps)
        ));
    }

    private function ingredientsToObjects(array $ingredients): array
    {
        return array_values(array_map(fn ($line) => ['amount' => '', 'item' => (string) $line], $ingredients));
    }

    /** Shapes a recipe Post back into the old Recipe module's JSON contract. */
    private function present(Post $post, bool $withSteps = false): array
    {
        $out = [
            'id'             => $post->id,
            'title'          => $post->title,
            'slug'           => $post->slug,
            'description'    => $post->excerpt,
            'thumbnail_url'  => $post->thumbnail_url,
            'cuisine_type'   => $post->recipe_cuisine_type,
            'meal_type'      => $post->recipe_meal_type,
            'difficulty'     => $post->recipe_difficulty,
            'prep_time'      => $post->recipe_prep_time,
            'cook_time'      => $post->recipe_cook_time,
            'servings'       => $post->recipe_servings,
            'rating_avg'     => $post->recipe_rating_avg,
            'ratings_count'  => $post->recipe_ratings_count,
            'likes_count'    => $post->likes_count ?? 0,
            'views_count'    => $post->view_count,
            'user_id'        => $post->author_id,
            'ingredients'    => collect($post->recipe_ingredients ?? [])
                ->map(fn ($ing) => trim(($ing['amount'] ?? '') . ' ' . ($ing['item'] ?? '')))
                ->values(),
        ];

        if ($withSteps) {
            $out['steps'] = collect(is_array($post->body) ? $post->body : [])
                ->map(fn ($block) => preg_replace('/^\d+\.\s*/', '', $block['content'] ?? ''))
                ->filter()
                ->values();
            $out['author'] = $post->author;
            $out['custom_fields'] = $this->customFieldsFor($post, false);
        }

        return $out;
    }

    /**
     * $editable true returns every active field with its definition, for an edit screen;
     * false returns only the ones marked "Show on Profile" that have a value, for display.
     */
    private function customFieldsFor(Post $post, bool $editable): array
    {
        if (!$editable) {
            return CustomFieldValues::forDisplay($post, 'recipe')
                ->map(fn (CustomField $f) => ['id' => $f->id, 'label' => $f->label, 'value' => $f->value])
                ->all();
        }

        $saved = $post->customFieldValueMap();

        return CustomField::activeFor('recipe')->map(fn (CustomField $f) => [
            'id' => $f->id, 'label' => $f->label, 'type' => $f->type, 'options' => $f->optionList(),
            'is_mandatory' => $f->is_mandatory, 'value' => $saved[$f->id] ?? null,
        ])->all();
    }
}
