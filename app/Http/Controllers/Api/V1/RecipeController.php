<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Admin\Models\CustomField;
use App\Domains\Admin\Services\CustomFieldValues;
use App\Domains\Recipes\Models\Recipe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Recipes have their own module (App\Domains\Recipes\Models\Recipe). The JSON
 * contract (field names in/out) is kept the same as before, so existing app
 * builds keep working.
 */
class RecipeController extends ContentController
{
    public function index(Request $request)
    {
        $query = Recipe::published()->with('user:id,name,username');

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
        $recipe = Recipe::published()->where('slug', $slug)
            ->with('user:id,name,username')
            ->firstOrFail();

        return response()->json(['data' => $this->present($recipe, true) + [
            'custom_fields' => $this->customFieldsFor($recipe, false),
        ]]);
    }

    public function mine(Request $request)
    {
        $query = Recipe::where('user_id', $request->user()->id)->latest('id');

        return $this->paged($query, fn ($recipe) => $this->present($recipe, true));
    }

    public function mineShow(int $id)
    {
        $item = Recipe::findOrFail($id);
        $this->own($item, 'user_id');

        return $this->one($this->present($item, true) + ['custom_fields' => $this->customFieldsFor($item, true)]);
    }

    public function store(Request $request)
    {
        \App\Support\PostFormats::require('recipe');
        $data = $this->check($request, true);
        $data['servings'] ??= 2;

        // Custom fields are checked before the recipe is created, so a bad value never
        // leaves a half-created recipe behind.
        $customFieldInput = $request->input('custom_fields', []);
        $errors = CustomFieldValues::validationErrors('recipe', $customFieldInput);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $item = DB::transaction(function () use ($request, $data, $customFieldInput) {
            $item = Recipe::create([
                'uuid'          => (string) Str::uuid(),
                'user_id'       => $request->user()->id,
                'category_id'   => null,
                'slug'          => $this->slug('recipes', $data['title'], 'recipe'),
                'title'         => $data['title'],
                'description'   => $data['description'] ?? null,
                'body'          => $this->stepsToBody($data['steps'] ?? []),
                'is_published'  => !\App\Services\PostApproval::holdsNew($request->user()),
                'thumbnail_url' => $this->image('thumbnail', 'recipes'),
                'cuisine_type'  => $data['cuisine_type'] ?? null,
                'meal_type'     => $data['meal_type'] ?? null,
                'difficulty'    => $data['difficulty'],
                'prep_time'     => isset($data['prep_time']) ? "{$data['prep_time']} mins" : null,
                'cook_time'     => isset($data['cook_time']) ? "{$data['cook_time']} mins" : null,
                'servings'      => (string) $data['servings'],
                'ingredients'   => $this->ingredientsToObjects($data['ingredients'] ?? []),
            ]);

            CustomFieldValues::apply($item, 'recipe', $customFieldInput);

            return $item;
        });

        return $this->one($item->only('id', 'slug'), 201);
    }

    public function update(Request $request, int $id)
    {
        $item = Recipe::findOrFail($id);
        $this->own($item, 'user_id');
        $data = $this->check($request, false);

        $update = [];
        if (array_key_exists('title', $data)) $update['title'] = $data['title'];
        if (array_key_exists('description', $data)) $update['description'] = $data['description'];
        if (array_key_exists('steps', $data)) $update['body'] = $this->stepsToBody($data['steps']);
        if (array_key_exists('cuisine_type', $data)) $update['cuisine_type'] = $data['cuisine_type'];
        if (array_key_exists('meal_type', $data)) $update['meal_type'] = $data['meal_type'];
        if (array_key_exists('difficulty', $data)) $update['difficulty'] = $data['difficulty'];
        if (array_key_exists('prep_time', $data)) $update['prep_time'] = $data['prep_time'] !== null ? "{$data['prep_time']} mins" : null;
        if (array_key_exists('cook_time', $data)) $update['cook_time'] = $data['cook_time'] !== null ? "{$data['cook_time']} mins" : null;
        if (array_key_exists('servings', $data)) $update['servings'] = (string) $data['servings'];
        if (array_key_exists('ingredients', $data)) $update['ingredients'] = $this->ingredientsToObjects($data['ingredients']);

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
        $item = Recipe::findOrFail($id);
        $this->own($item, 'user_id');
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

    private function stepsToBody(array $steps): string
    {
        return implode("\n\n", array_map(
            fn ($step, $i) => ($i + 1) . '. ' . $step,
            $steps,
            array_keys($steps)
        ));
    }

    private function bodyToSteps(?string $body): array
    {
        return collect(explode("\n\n", $body ?? ''))
            ->map(fn ($line) => preg_replace('/^\d+\.\s*/', '', trim($line)))
            ->filter()
            ->values()
            ->all();
    }

    private function ingredientsToObjects(array $ingredients): array
    {
        return array_values(array_map(fn ($line) => ['amount' => '', 'item' => (string) $line], $ingredients));
    }

    /** Shapes a Recipe back into the app's established JSON contract. */
    private function present(Recipe $recipe, bool $withSteps = false): array
    {
        $out = [
            'id'             => $recipe->id,
            'title'          => $recipe->title,
            'slug'           => $recipe->slug,
            'description'    => $recipe->description,
            'thumbnail_url'  => $recipe->thumbnail_url,
            'cuisine_type'   => $recipe->cuisine_type,
            'meal_type'      => $recipe->meal_type,
            'difficulty'     => $recipe->difficulty,
            'prep_time'      => $recipe->prep_time,
            'cook_time'      => $recipe->cook_time,
            'servings'       => $recipe->servings,
            'rating_avg'     => $recipe->rating_avg,
            'ratings_count'  => $recipe->ratings_count,
            'likes_count'    => $recipe->likes_count,
            'views_count'    => $recipe->views_count,
            'user_id'        => $recipe->user_id,
            'ingredients'    => collect($recipe->ingredients ?? [])
                ->map(fn ($ing) => trim(($ing['amount'] ?? '') . ' ' . ($ing['item'] ?? '')))
                ->values(),
        ];

        if ($withSteps) {
            $out['steps'] = $this->bodyToSteps($recipe->body);
            $out['author'] = $recipe->user;
        }

        return $out;
    }

    /**
     * $editable true returns every active field with its definition, for an edit screen;
     * false returns only the ones marked "Show on Profile" that have a value, for display.
     */
    private function customFieldsFor(Recipe $recipe, bool $editable): array
    {
        if (!$editable) {
            return CustomFieldValues::forDisplay($recipe, 'recipe')
                ->map(fn (CustomField $f) => ['id' => $f->id, 'label' => $f->label, 'value' => $f->value])
                ->all();
        }

        $saved = $recipe->customFieldValueMap();

        return CustomField::activeFor('recipe')->map(fn (CustomField $f) => [
            'id' => $f->id, 'label' => $f->label, 'type' => $f->type, 'options' => $f->optionList(),
            'is_mandatory' => $f->is_mandatory, 'value' => $saved[$f->id] ?? null,
        ])->all();
    }
}
