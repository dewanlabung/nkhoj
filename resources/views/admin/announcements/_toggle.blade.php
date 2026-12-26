<label class="flex items-center justify-between gap-4 cursor-pointer">
    <span>
        <span class="block text-sm font-medium text-gray-900 dark:text-white">{{ $label }}</span>
        <span class="block text-sm text-gray-500">{{ $help }}</span>
    </span>
    <span class="relative inline-flex shrink-0">
        <input type="checkbox" name="{{ $name }}" value="1" class="peer sr-only" @checked($checked)>
        <span class="h-6 w-11 rounded-full bg-gray-200 dark:bg-gray-600 transition-colors peer-checked:bg-gray-900 dark:peer-checked:bg-indigo-500 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-400"></span>
        <span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5"></span>
    </span>
</label>
