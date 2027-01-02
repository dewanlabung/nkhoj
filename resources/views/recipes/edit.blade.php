@extends('layouts.app')
@section('shell', 'off')
@section('title', 'Edit Recipe – Nkhoj')

@section('content')
<div x-data="recipeForm()" x-init="init()">

    <div class="flex items-center justify-between mb-5">
        <div class="flex items-center gap-3">
            <a href="/recipe/{{ $recipe->slug }}" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div>
                <h1 class="text-xl font-black text-gray-900 dark:text-white">Edit Recipe</h1>
                <p class="text-xs text-gray-400 mt-0.5">{{ $recipe->title }}</p>
            </div>
        </div>
        <span class="text-xs text-gray-400 px-2.5 py-1 bg-gray-100 dark:bg-gray-700 rounded-full hidden sm:inline">🍽️ Recipe</span>
    </div>

    <form method="POST" action="/recipe/{{ $recipe->id }}" enctype="multipart/form-data" id="recipe-form" class="composer-form">
        @csrf
        @method('PUT')
        <input type="hidden" name="tags" x-model="tagsCsv">

        <div class="grid grid-cols-1 xl:grid-cols-[1fr_320px] gap-6 items-start">

            {{-- ══ LEFT / MAIN COLUMN ══════════════════════════════════════ --}}
            <div class="space-y-4 min-w-0">

                {{-- Title --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm px-6 py-5">
                    <input type="text" name="title" required maxlength="200"
                        value="{{ old('title', $recipe->title) }}"
                        placeholder="Recipe title…"
                        class="w-full text-3xl font-bold text-gray-900 dark:text-white placeholder-gray-300 dark:placeholder-gray-600 border-0 outline-none focus:outline-none focus:ring-0 bg-transparent leading-tight">
                    @error('title')<p class="text-red-500 text-xs mt-2">{{ $message }}</p>@enderror
                </div>

                {{-- Short description --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm px-6 py-5">
                    <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">Short Description</label>
                    <textarea name="description" rows="2" maxlength="500"
                        placeholder="A brief enticing description shown in previews and search results…"
                        class="w-full text-sm text-gray-700 dark:text-gray-300 placeholder-gray-300 dark:placeholder-gray-600 border-0 outline-none focus:outline-none focus:ring-0 bg-transparent resize-none leading-relaxed">{{ old('description', $recipe->description) }}</textarea>
                </div>

                {{-- Recipe meta row --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm px-6 py-5">
                    <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-4">Recipe Details</label>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                        <div>
                            <label class="text-xs text-gray-400 block mb-1">⏱ Prep Time</label>
                            <input type="text" name="prep_time" value="{{ old('prep_time', $recipe->prep_time) }}"
                                placeholder="15 mins"
                                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                        </div>
                        <div>
                            <label class="text-xs text-gray-400 block mb-1">🔥 Cook Time</label>
                            <input type="text" name="cook_time" value="{{ old('cook_time', $recipe->cook_time) }}"
                                placeholder="30 mins"
                                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                        </div>
                        <div>
                            <label class="text-xs text-gray-400 block mb-1">🍽️ Servings</label>
                            <input type="text" name="servings" value="{{ old('servings', $recipe->servings) }}"
                                placeholder="4 people"
                                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                        </div>
                        <div>
                            <label class="text-xs text-gray-400 block mb-1">📊 Difficulty</label>
                            <select name="difficulty"
                                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                                @foreach(['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'] as $val => $label)
                                <option value="{{ $val }}" {{ old('difficulty', $recipe->difficulty) === $val ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="text-xs text-gray-400 block mb-1">🌍 Cuisine</label>
                            <select name="cuisine_type"
                                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                                <option value="">—</option>
                                @foreach($recipeCategories as $rc)
                                <option value="{{ $rc->name }}" {{ old('cuisine_type', $recipe->cuisine_type) === $rc->name ? 'selected' : '' }}>{{ $rc->icon }} {{ $rc->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="text-xs text-gray-400 block mb-1">🕐 Meal Type</label>
                            <select name="meal_type"
                                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                                <option value="">—</option>
                                @foreach(['breakfast' => 'Breakfast', 'lunch' => 'Lunch', 'dinner' => 'Dinner', 'snack' => 'Snack', 'dessert' => 'Dessert', 'beverage' => 'Beverage'] as $val => $label)
                                <option value="{{ $val }}" {{ old('meal_type', $recipe->meal_type) === $val ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                {{-- Ingredients --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm px-6 py-5">
                    <div class="flex items-center justify-between mb-4">
                        <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Ingredients</label>
                        <button type="button" @click="ingredients.push({ amount: '', item: '' })"
                            class="flex items-center gap-1 text-xs text-brand-500 hover:text-brand-600 font-semibold">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            Add
                        </button>
                    </div>
                    <div class="space-y-2">
                        <template x-for="(ing, i) in ingredients" :key="i">
                            <div class="flex items-center gap-2">
                                <input type="text" :name="'ingredients[' + i + '][amount]'" :value="ing.amount"
                                    @input="ing.amount = $event.target.value"
                                    placeholder="Amount"
                                    class="w-28 flex-shrink-0 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                                <input type="text" :name="'ingredients[' + i + '][item]'" :value="ing.item"
                                    @input="ing.item = $event.target.value"
                                    placeholder="Ingredient name"
                                    class="flex-1 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500 min-w-0">
                                <button type="button" @click="ingredients.splice(i, 1)" class="text-gray-400 hover:text-red-400 flex-shrink-0">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                        </template>
                        <p x-show="ingredients.length === 0" class="text-sm text-gray-400">No ingredients added yet.</p>
                    </div>
                </div>

                {{-- Instructions / body editor --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
                    <div class="px-6 pt-5 pb-2">
                        <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">
                            Instructions <span class="text-red-400">*</span>
                        </label>
                        <p class="text-xs text-gray-400 mb-3">Step-by-step cooking instructions. You can use the editor toolbar to add images, numbered lists, and formatting.</p>
                    </div>
                    <textarea id="body-editor" name="body" rows="20" required
                        placeholder="Step 1: Preheat the oven…"
                        class="w-full text-sm border-0 outline-none focus:outline-none focus:ring-0 bg-transparent px-6 pb-6 dark:text-white leading-relaxed">{{ old('body', $recipe->body) }}</textarea>
                    @error('body')<p class="text-red-500 text-xs px-6 pb-4">{{ $message }}</p>@enderror
                </div>

                {{-- Tips & Notes --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm px-6 py-5">
                    <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">
                        Tips & Notes <span class="text-gray-400 font-normal normal-case">(optional)</span>
                    </label>
                    <textarea name="notes" rows="3" maxlength="2000"
                        placeholder="Storage tips, substitutions, chef's notes…"
                        class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none">{{ old('notes', $recipe->notes) }}</textarea>
                </div>

                {{-- Tags --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm px-6 py-4">
                    <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">Tags</label>
                    <div class="flex flex-wrap gap-1.5 min-h-[34px] cursor-text" @click="$refs.tagInput.focus()">
                        <template x-for="tag in tags" :key="tag">
                            <span class="flex items-center gap-1 bg-brand-50 dark:bg-brand-900/30 text-brand-600 dark:text-brand-400 border border-brand-200 dark:border-brand-700 rounded-full px-2.5 py-0.5 text-xs font-medium">
                                <span x-text="tag"></span>
                                <button type="button" @click="removeTag(tag)" class="hover:text-red-400 leading-none">×</button>
                            </span>
                        </template>
                        <input x-ref="tagInput" type="text" placeholder="Add tag…"
                            class="flex-1 min-w-[80px] text-sm outline-none bg-transparent dark:text-white placeholder-gray-300 dark:placeholder-gray-600"
                            @keydown.enter.prevent="addTag($event.target.value); $event.target.value = ''"
                            @keydown.comma.prevent="addTag($event.target.value); $event.target.value = ''"
                            @keydown.backspace="if (!$event.target.value) removeTag(tags[tags.length-1])">
                    </div>
                    <p class="text-xs text-gray-400 mt-1.5">Press Enter or comma to add.</p>
                </div>

            </div>{{-- /left column --}}

            {{-- ══ RIGHT SIDEBAR ════════════════════════════════════════════ --}}
            <div class="space-y-4 xl:sticky xl:top-6">

                {{-- Publish card --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-50 dark:border-gray-700">
                        <h3 class="text-sm font-bold text-gray-900 dark:text-white">Save</h3>
                    </div>
                    <div class="p-4 space-y-3">
                        <button type="submit"
                            class="w-full py-2.5 text-sm font-bold text-white bg-brand-500 hover:bg-brand-600 rounded-lg shadow-sm transition-colors flex items-center justify-center gap-2">
                            Save Changes
                        </button>
                        <a href="/recipe/{{ $recipe->slug }}" class="block text-center text-xs text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition-colors">Cancel</a>
                    </div>
                </div>

                {{-- Featured Image --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden" x-data="{ preview: '{{ old('thumbnail_url', $recipe->thumbnail_url) }}' }">
                    <div class="px-4 py-3 border-b border-gray-50 dark:border-gray-700">
                        <h3 class="text-sm font-bold text-gray-900 dark:text-white">Featured Image</h3>
                    </div>
                    <div class="p-4 space-y-3">
                        <div class="relative">
                            <div x-show="!preview" class="aspect-video bg-gray-50 dark:bg-gray-700/50 rounded-lg border-2 border-dashed border-gray-200 dark:border-gray-600 flex flex-col items-center justify-center text-gray-400 cursor-pointer hover:border-brand-300 transition-colors" @click="$refs.fileInput.click()">
                                <svg class="w-8 h-8 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                <span class="text-xs">Click to upload</span>
                            </div>
                            <div x-show="preview" class="relative group aspect-video rounded-lg overflow-hidden border border-gray-100 dark:border-gray-600">
                                <img :src="preview" class="w-full h-full object-cover">
                                <button type="button" @click="preview = ''; $refs.fileInput.value = ''"
                                    class="absolute top-2 right-2 w-6 h-6 bg-black/60 hover:bg-black/80 text-white rounded-full flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity text-xs">×</button>
                            </div>
                        </div>
                        <input type="file" name="thumbnail" x-ref="fileInput" class="hidden" accept="image/*"
                            @change="preview = URL.createObjectURL($event.target.files[0])">
                        <input type="url" name="thumbnail_url"
                            value="{{ old('thumbnail_url', $recipe->thumbnail_url) }}"
                            x-model="preview"
                            placeholder="Or paste image URL…"
                            class="w-full text-xs border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>

                {{-- Topic --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-50 dark:border-gray-700">
                        <h3 class="text-sm font-bold text-gray-900 dark:text-white">Topic</h3>
                        <p class="text-xs text-gray-400 mt-0.5">Optional — file this under a site-wide topic people follow</p>
                    </div>
                    <div class="p-4">
                        <select name="category_id" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                            <option value="">— No Topic —</option>
                            @foreach($topics as $t)
                            <option value="{{ $t->id }}" {{ old('category_id', $recipe->category_id) == $t->id ? 'selected' : '' }}>{{ $t->icon }} {{ $t->name_en }}</option>
                            @foreach($t->children as $sub)
                            <option value="{{ $sub->id }}" {{ old('category_id', $recipe->category_id) == $sub->id ? 'selected' : '' }}>&nbsp;&nbsp;↳ {{ $sub->icon }} {{ $sub->name_en }}</option>
                            @endforeach
                            @endforeach
                        </select>
                        @error('category_id')<p class="text-red-500 text-xs mt-1.5">{{ $message }}</p>@enderror
                    </div>
                </div>

                @if($customFields->isNotEmpty())
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-50 dark:border-gray-700">
                        <h3 class="text-sm font-bold text-gray-900 dark:text-white">Extra details</h3>
                    </div>
                    <div class="p-4 space-y-4">
                        @foreach($customFields as $field)
                        @include('partials.custom-field-input', [
                            'field' => $field,
                            'inputClass' => 'w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500',
                        ])
                        @endforeach
                    </div>
                </div>
                @endif

                {{-- Danger zone --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-red-100 dark:border-red-900/40 shadow-sm overflow-hidden">
                    <div class="p-4">
                        {{-- Its form sits after the edit form: a nested form turned "Save" into a delete. --}}
                        <button type="submit" form="delete-recipe-form" class="w-full py-2 text-sm font-semibold text-red-500 hover:text-red-600 transition-colors">Delete Recipe</button>
                    </div>
                </div>

            </div>{{-- /sidebar --}}

        </div>{{-- /two-column --}}
    </form>

    <form id="delete-recipe-form" method="POST" action="/recipe/{{ $recipe->id }}" class="hidden"
        onsubmit="return confirm('Delete this recipe permanently?')">
        @csrf @method('DELETE')
    </form>
</div>

<script>
function recipeForm() {
    return {
        tags: [],
        tagsCsv: '',
        ingredients: @json(!empty($recipe->ingredients) ? $recipe->ingredients : [['amount' => '', 'item' => '']]),

        init() {
            const oldTags = @json(old('tags', $currentTags ?? ''));
            this.tags = oldTags ? oldTags.split(',').map(t => t.trim()).filter(Boolean) : [];
            this.$watch('tags', v => { this.tagsCsv = v.join(', '); });
        },

        addTag(v) {
            v = v.trim().replace(/,/g, '');
            if (v && !this.tags.includes(v)) this.tags.push(v);
        },

        removeTag(v) { this.tags = this.tags.filter(t => t !== v); },
    }
}
</script>
@include('partials.tinymce', ['editorId' => 'body-editor', 'height' => 520, 'mediaType' => 'recipes'])
@endsection
