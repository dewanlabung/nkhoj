{{-- Create Menu editor for one menu: the "+" button's slide-up list of content-type shortcuts
     (Article, Poll, Recipe, ...), Sngine-style — shared by every page through layouts.app. --}}
<div x-data="{
    items: {{ \Illuminate\Support\Js::from(array_values($menu['items'])) }},
    iconPaths: {{ \Illuminate\Support\Js::from($createMenuIcons) }},
    gradients: {{ \Illuminate\Support\Js::from($appMenuGradients) }}
}">
    <form method="POST" action="/admin/navigation/create-menu">
        @csrf
        <input type="hidden" name="menu_id" value="{{ $menu['id'] }}">

        <div class="flex flex-wrap items-center gap-4 mb-4 p-3 bg-gray-50 dark:bg-gray-900/40 rounded-xl border border-gray-100 dark:border-gray-700">
            <div>
                <label class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 block mb-1">Items per row</label>
                <select name="columns" class="text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <option value="2" @selected(($menu['columns'] ?? 3) == 2)>2 per row</option>
                    <option value="3" @selected(($menu['columns'] ?? 3) == 3)>3 per row</option>
                </select>
            </div>
            <div>
                <label class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 block mb-1">Card size</label>
                <select name="card_size" class="text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <option value="small" @selected(($menu['card_size'] ?? 'small') === 'small')>Small</option>
                    <option value="medium" @selected(($menu['card_size'] ?? 'small') === 'medium')>Medium</option>
                </select>
            </div>
            <p class="text-xs text-gray-400 flex-1 min-w-[180px]">Controls how the "+" slide-up's grid is laid out (the first "Popular" item always gets its own full-width row).</p>
        </div>

        <div class="space-y-3">
            <template x-for="(item, i) in items" :key="i">
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
                    <div class="flex items-start gap-3">
                        <div class="flex flex-col gap-0.5 flex-shrink-0 pt-0.5">
                            <button type="button" @click="if (i > 0) { const t = items[i - 1]; items[i - 1] = items[i]; items[i] = t; }" :disabled="i === 0" title="Move up"
                                class="w-6 h-6 flex items-center justify-center rounded-md text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 hover:text-gray-700 dark:hover:text-gray-200 disabled:opacity-25 disabled:pointer-events-none transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 15l7-7 7 7"/></svg>
                            </button>
                            <button type="button" @click="if (i < items.length - 1) { const t = items[i + 1]; items[i + 1] = items[i]; items[i] = t; }" :disabled="i === items.length - 1" title="Move down"
                                class="w-6 h-6 flex items-center justify-center rounded-md text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 hover:text-gray-700 dark:hover:text-gray-200 disabled:opacity-25 disabled:pointer-events-none transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                        </div>
                        <span class="w-11 h-11 rounded-xl flex items-center justify-center flex-shrink-0"
                            :style="'background:linear-gradient(135deg,' + (gradients[item.gradient] ? gradients[item.gradient][0] : '#6366f1') + ',' + (gradients[item.gradient] ? gradients[item.gradient][1] : '#8b5cf6') + ')'">
                            <svg class="w-5 h-5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" x-html="'<path d=\'' + (iconPaths[item.icon] || '') + '\'></path>'"></svg>
                        </span>

                        <div class="flex-1 min-w-0 grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 block mb-1">Icon</label>
                                <select x-model="item.icon" :name="'items[' + i + '][icon]'"
                                    class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
                                    <template x-for="iconKey in Object.keys(iconPaths)" :key="iconKey">
                                        <option :value="iconKey" x-text="iconKey" :selected="item.icon === iconKey"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 block mb-1">Color</label>
                                <select x-model="item.gradient" :name="'items[' + i + '][gradient]'"
                                    class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
                                    <template x-for="gradKey in Object.keys(gradients)" :key="gradKey">
                                        <option :value="gradKey" x-text="gradKey" :selected="item.gradient === gradKey"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 block mb-1">Label</label>
                                <input type="text" x-model="item.label" :name="'items[' + i + '][label]'" maxlength="40"
                                    class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
                            </div>
                            <div>
                                <label class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 block mb-1">URL</label>
                                <input type="text" x-model="item.url" :name="'items[' + i + '][url]'" maxlength="255" placeholder="/path"
                                    class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 block mb-1">Description</label>
                                <input type="text" x-model="item.description" :name="'items[' + i + '][description]'" maxlength="120" placeholder="Shown under the label"
                                    class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
                            </div>
                        </div>

                        <div class="flex flex-col items-end gap-2 flex-shrink-0 pt-0.5">
                            <button type="button" @click="items.splice(i, 1)" title="Remove item"
                                class="w-7 h-7 flex items-center justify-center rounded-lg bg-red-50 dark:bg-red-900/30 text-red-500 dark:text-red-400 hover:bg-red-100 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                            <label class="flex items-center gap-1.5 cursor-pointer" title="Show a 'Popular' badge">
                                <input type="checkbox" x-model="item.popular" class="rounded border-gray-300 text-brand-500 focus:ring-brand-500 w-3.5 h-3.5">
                                <span class="text-[11px] text-gray-500 dark:text-gray-400">Popular</span>
                            </label>
                            <input type="hidden" :name="'items[' + i + '][popular]'" :value="item.popular ? 1 : 0">
                            <label class="flex items-center gap-1.5 cursor-pointer" title="Visible to everyone">
                                <input type="checkbox" x-model="item.is_active" class="rounded border-gray-300 text-brand-500 focus:ring-brand-500 w-3.5 h-3.5">
                                <span class="text-[11px] text-gray-500 dark:text-gray-400">Active</span>
                            </label>
                            <input type="hidden" :name="'items[' + i + '][is_active]'" :value="item.is_active ? 1 : 0">
                            <label class="flex items-center gap-1.5 cursor-pointer" title="Only show to admins/editors">
                                <input type="checkbox" x-model="item.admin_only" class="rounded border-gray-300 text-brand-500 focus:ring-brand-500 w-3.5 h-3.5">
                                <span class="text-[11px] text-gray-500 dark:text-gray-400">Admin only</span>
                            </label>
                            <input type="hidden" :name="'items[' + i + '][admin_only]'" :value="item.admin_only ? 1 : 0">
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <div class="flex items-center gap-3 mt-4">
            <button type="button"
                @click="items.push({ icon: 'article', label: 'New Format', description: '', url: '/', gradient: 'indigo', popular: false, is_active: true, admin_only: false })"
                class="px-4 py-2.5 border border-dashed border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 text-sm font-semibold rounded-xl hover:border-brand-400 hover:text-brand-600 transition-colors">
                + Add Item
            </button>
            <button type="submit" class="flex-1 py-2.5 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-xl transition-colors">
                Save Create Menu
            </button>
        </div>
    </form>

    <div class="flex items-start gap-3 px-4 py-3 mt-4 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-100 dark:border-yellow-800/40 rounded-xl text-sm text-yellow-700 dark:text-yellow-400">
        <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span>This drives the "+" button's slide-up everywhere it appears — the main site, Samaj, and any other page built on the shared layout.
            @if($isActive) Changes take effect immediately on save. @else This menu isn't active yet — <strong>Make active</strong> above to put it live. @endif
        </span>
    </div>
</div>
