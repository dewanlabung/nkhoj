{{--
  Editor for the newsletter widget type.
  Expects an Alpine `type` var already in scope from the parent form, plus:
  $nlThemes (Widget::newsletterThemes()), $nlDescription, $nlPlaceholder,
  $nlButtonLabel, $nlPrivacyNote, $nlThemeKey for initial values.
--}}
<div x-show="type === 'newsletter'" x-cloak
     class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5 space-y-4">
    <h3 class="font-bold text-gray-900 dark:text-white text-sm">Newsletter</h3>

    <div>
        <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Description</label>
        <textarea name="config[description]" rows="2"
            class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2 font-nepali">{{ $nlDescription ?? 'नयाँ समाचार सिधै इमेलमा पाउनुहोस्।' }}</textarea>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
            <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Email placeholder</label>
            <input type="text" name="config[placeholder]" value="{{ $nlPlaceholder ?? 'Your email...' }}"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Button label</label>
            <input type="text" name="config[button_label]" value="{{ $nlButtonLabel ?? 'Subscribe' }}"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2">
        </div>
    </div>

    <div>
        <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Privacy note (optional)</label>
        <input type="text" name="config[privacy_note]" value="{{ $nlPrivacyNote ?? 'We respect your privacy. Unsubscribe at any time.' }}"
            class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2">
    </div>

    <div>
        <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-2">Box theme</label>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
            @foreach($nlThemes ?? [] as $key => $theme)
            <label class="relative flex flex-col gap-2 rounded-lg border p-2.5 cursor-pointer border-gray-200 dark:border-gray-600 has-[:checked]:border-brand-500 has-[:checked]:ring-2 has-[:checked]:ring-brand-200 dark:has-[:checked]:ring-brand-800">
                <input type="radio" name="config[theme]" value="{{ $key }}" class="absolute top-2 right-2"
                    {{ ($nlThemeKey ?? 'gradient') === $key ? 'checked' : '' }}>
                <div class="rounded-md p-2 text-[11px] {{ $theme['box'] }}">
                    <p class="font-bold mb-1">Newsletter</p>
                    <div class="h-5 rounded bg-black/10"></div>
                </div>
                <span class="text-xs font-semibold text-gray-700 dark:text-gray-200">{{ $theme['label'] }}</span>
            </label>
            @endforeach
        </div>
    </div>
</div>
