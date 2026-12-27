{{--
  Editor for the trending_now widget type.
  Expects an Alpine `type` var already in scope from the parent form, plus:
  $tnPostTypes (array), $tnWindowHours (int), $tnLimit (int) for initial values.
--}}
<div x-show="type === 'trending_now'" x-cloak
     class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5 space-y-4">
    <h3 class="font-bold text-gray-900 dark:text-white text-sm">Trending Content</h3>

    <div>
        <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5">Include</label>
        <div class="flex flex-wrap gap-4">
            @foreach(['post' => 'Posts', 'recipe' => 'Recipes', 'question' => 'Questions'] as $key => $label)
            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                <input type="checkbox" name="config[post_types][]" value="{{ $key }}"
                    {{ in_array($key, $tnPostTypes ?? ['post']) ? 'checked' : '' }}
                    class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                {{ $label }}
            </label>
            @endforeach
        </div>
        <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Events aren't included — they don't track view counts.</p>
    </div>

    <div class="grid grid-cols-2 gap-3">
        <div>
            <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Time window</label>
            <select name="config[window_hours]"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2 bg-white">
                @foreach([24 => 'Last 24 hours', 72 => 'Last 3 days', 168 => 'Last 7 days', 720 => 'Last 30 days'] as $hrs => $label)
                <option value="{{ $hrs }}" {{ (int) ($tnWindowHours ?? 24) === $hrs ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">How many to show</label>
            <input type="number" name="config[limit]" min="1" max="24" value="{{ $tnLimit ?? 5 }}"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2">
        </div>
    </div>

    <p class="text-xs text-gray-400 dark:text-gray-500">
        Ranked by view count within the window; if nothing in the window has views yet, it falls back to all-time.
    </p>
</div>
