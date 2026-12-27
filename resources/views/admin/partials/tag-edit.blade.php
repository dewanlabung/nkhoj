{{-- Rename dialog. The page sets Alpine `edit` = {id, name_en, name_ne}; needs $action. --}}
<template x-if="edit">
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @click.self="edit = null" @keydown.escape.window="edit = null">
        <div role="dialog" aria-modal="true" aria-label="Edit tag" class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl p-6 w-full max-w-sm">
            <h3 class="font-bold text-gray-900 dark:text-white mb-4 text-lg">Edit tag</h3>
            <form method="POST" :action="'{{ $action }}/' + edit.id" class="space-y-3">
                @csrf @method('PATCH')
                <label class="block text-xs font-medium text-gray-600 dark:text-gray-300">Name (English)
                    <input type="text" name="name_en" x-model="edit.name_en" required maxlength="50" class="mt-1 w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent px-3 py-2 text-sm text-gray-900 dark:text-white">
                </label>
                <label class="block text-xs font-medium text-gray-600 dark:text-gray-300">Name (Nepali)
                    <input type="text" name="name_ne" x-model="edit.name_ne" maxlength="50" class="mt-1 w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent px-3 py-2 text-sm text-gray-900 dark:text-white">
                </label>
                <p class="text-xs text-gray-400">The link stays the same, so old links keep working.</p>
                <div class="flex gap-2 justify-end pt-2">
                    <button type="button" @click="edit = null" class="px-4 py-2 text-sm rounded-lg border border-gray-200 dark:border-gray-600 text-gray-600 dark:text-gray-300">Cancel</button>
                    <button type="submit" class="px-5 py-2 text-sm font-semibold rounded-lg bg-indigo-600 text-white">Save</button>
                </div>
            </form>
        </div>
    </div>
</template>
