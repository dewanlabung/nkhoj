@php
    $icons = \App\Domains\Admin\Services\AdminMenu::icons();
@endphp
{{-- Command palette: press / or click the search icon in the top bar. --}}
<div x-show="search" x-cloak
    class="fixed inset-0 z-[70] flex items-start justify-center pt-20 px-4"
    x-data="{
        q: '',
        recents: [],
        items: @js(\App\Domains\Admin\Services\AdminMenu::searchIndex()),
        load() { try { this.recents = JSON.parse(localStorage.getItem('adminRecentSearches') || '[]'); } catch (e) { this.recents = []; } },
        get results() {
            const q = this.q.trim().toLowerCase();
            if (!q) return [];
            return this.items.filter(i => i.title.toLowerCase().includes(q) || i.section.toLowerCase().includes(q)).slice(0, 20);
        },
        visit(item) {
            this.recents = [item, ...this.recents.filter(r => r.url !== item.url)].slice(0, 6);
            localStorage.setItem('adminRecentSearches', JSON.stringify(this.recents));
        },
        removeRecent(url) {
            this.recents = this.recents.filter(r => r.url !== url);
            localStorage.setItem('adminRecentSearches', JSON.stringify(this.recents));
        },
        clearRecents() { this.recents = []; localStorage.removeItem('adminRecentSearches'); }
    }"
    x-init="load()"
    x-effect="if (search) { q = ''; $nextTick(() => $refs.searchInput && $refs.searchInput.focus()) }"
    @keydown.escape.window="search = false">

    <div @click="search = false" class="absolute inset-0 bg-black/50"></div>

    <div class="relative w-full max-w-lg bg-white dark:bg-gray-800 rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[70vh]">
        <div class="flex items-center gap-3 px-4 border-b border-gray-100 dark:border-gray-700 flex-shrink-0">
            <svg class="w-5 h-5 text-gray-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $icons['search'] }}"/>
            </svg>
            <input x-ref="searchInput" type="text" x-model="q" @keydown.escape="search = false"
                placeholder="Search or type a command"
                class="flex-1 py-3.5 bg-transparent border-0 text-sm text-gray-900 dark:text-white placeholder-gray-400 focus:ring-0 focus:outline-none">
            <button type="button" @click="search = false" class="flex-shrink-0 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="overflow-y-auto">
            {{-- Recent searches (shown while the box is empty) --}}
            <div x-show="!q.trim() && recents.length">
                <div class="flex items-center justify-between px-4 pt-3 pb-1">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">Recent Searches</p>
                    <button type="button" @click="clearRecents()" class="text-xs font-semibold text-brand-600 dark:text-brand-400">Clear All</button>
                </div>
                <template x-for="item in recents" :key="item.url">
                    <div class="group flex items-center gap-3 px-4 py-2.5 hover:bg-gray-50 dark:hover:bg-gray-700/40">
                        <a :href="item.url" @click="visit(item)" class="flex-1 flex items-center gap-3 min-w-0">
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $icons['gear'] }}"/>
                            </svg>
                            <span class="text-sm text-gray-700 dark:text-gray-200 truncate" x-text="item.title"></span>
                        </a>
                        <button type="button" @click="removeRecent(item.url)" class="flex-shrink-0 text-gray-300 hover:text-gray-500 dark:hover:text-gray-300">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </template>
            </div>

            {{-- Live filtered results --}}
            <div x-show="q.trim()">
                <p class="px-4 pt-3 pb-1 text-xs font-semibold text-gray-400 uppercase tracking-wide">System</p>
                <template x-for="item in results" :key="item.url">
                    <a :href="item.url" @click="visit(item)" class="flex items-center gap-3 px-4 py-2.5 hover:bg-gray-50 dark:hover:bg-gray-700/40">
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $icons['gear'] }}"/>
                        </svg>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm text-gray-700 dark:text-gray-200 truncate" x-text="item.title"></span>
                            <span class="block text-xs text-gray-400 truncate" x-text="item.section"></span>
                        </span>
                    </a>
                </template>
                <p x-show="q.trim() && !results.length" class="px-4 py-6 text-sm text-gray-400 text-center">No matches for "<span x-text="q"></span>"</p>
            </div>

            <p x-show="!q.trim() && !recents.length" class="px-4 py-6 text-sm text-gray-400 text-center">Start typing to search admin pages</p>
        </div>
    </div>
</div>
