{{--
  Structured tile editor for the category_grid widget type.
  Expects in scope: $presets (Widget::colorPresets()), $topics (Category collection),
  and an Alpine `type` var already in scope from the parent form, plus:
  $cgShowSearch, $cgSearchPlaceholder, $cgTiles (PHP array), $cgTileSource, $cgSortMode, $cgLimit
  for initial values.
--}}
<div x-show="type === 'category_grid'" x-cloak
     x-data="{
        source: {{ \Illuminate\Support\Js::from($cgTileSource ?? 'manual') }},
        sort: {{ \Illuminate\Support\Js::from($cgSortMode ?? 'manual') }},
        tiles: {{ \Illuminate\Support\Js::from($cgTiles ?? []) }},
        addTile(t) { this.tiles.push(t || { icon: '🔖', label: '', link: '', color_key: 'blue', pinned: false }); },
        removeTile(i) { this.tiles.splice(i, 1); },
        addFromTopic(id) {
            if (!id) return;
            const topic = this.$refs.topicSelect.selectedOptions[0];
            if (!topic || !topic.dataset.slug) return;
            this.tiles.push({
                icon: topic.dataset.icon || '🔖',
                label: topic.dataset.label,
                link: '/topics/' + topic.dataset.slug,
                color_key: 'blue',
                pinned: false,
            });
            this.$refs.topicSelect.value = '';
        }
     }"
     class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5 space-y-4">
    <h3 class="font-bold text-gray-900 dark:text-white text-sm">Topic Icon Tiles</h3>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Tiles</label>
            <select name="config[tile_source]" x-model="source"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2 bg-white">
                <option value="manual">Manual list (pick below)</option>
                <option value="topics">Auto — every active Topic</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Order</label>
            <select name="config[sort_mode]" x-model="sort"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2 bg-white">
                <option value="manual">Manual order</option>
                <option value="trending">Popular now (views and freshness)</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">How many tiles to show</label>
            <input type="number" name="config[limit]" min="1" max="24" value="{{ $cgLimit ?? 9 }}"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2">
        </div>
    </div>

    <p x-show="sort === 'trending'" x-cloak class="text-xs text-gray-400 dark:text-gray-500">
        Topics are ranked every 10 minutes from activity: publishing earns 5 points plus views; comments, reactions,
        answers, likes, sign-ups and follows earn points too. Points halve every two weeks, and quiet topics are left out.
        Readers see ▲, ▼ or "New" comparing this week with last.
        Check <strong>Pin</strong> on a tile to keep it fixed.
    </p>
    <label x-show="sort === 'trending'" x-cloak class="block text-xs font-semibold text-gray-500 dark:text-gray-400">
        Rotating places (change every hour, to give smaller topics a turn; 0 = none)
        <input type="number" name="config[discover]" min="0" max="6" value="{{ $cgDiscover ?? 0 }}"
            class="mt-1 w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2">
    </label>

    <div class="flex items-center gap-3">
        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
            <input type="checkbox" name="config[show_search]" value="1" {{ ($cgShowSearch ?? true) ? 'checked' : '' }}
                class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
            Show search box
        </label>
        <input type="text" name="config[search_placeholder]" value="{{ $cgSearchPlaceholder ?? 'Search topics…' }}"
            placeholder="Search placeholder"
            class="flex-1 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
    </div>

    <template x-if="source === 'manual'">
    <div class="space-y-4">
        @if(($topics ?? collect())->isNotEmpty())
        <div class="flex items-center gap-2 bg-gray-50 dark:bg-gray-700/40 rounded-lg p-2.5">
            <select x-ref="topicSelect" @change="addFromTopic($event.target.value)"
                class="flex-1 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2 bg-white">
                <option value="">+ Insert tile from an existing Topic…</option>
                @foreach($topics as $t)
                <option value="{{ $t->id }}" data-slug="{{ $t->slug }}" data-icon="{{ $t->icon }}" data-label="{{ $t->name_en }}">{{ $t->name_en }}</option>
                @endforeach
            </select>
        </div>
        @endif

        <div class="space-y-2">
            <template x-for="(tile, i) in tiles" :key="i">
                <div class="flex items-center gap-2 bg-gray-50 dark:bg-gray-700/40 rounded-lg p-2.5">
                    <input type="text" :name="`config[categories][${i}][icon]`" x-model="tile.icon" maxlength="10" placeholder="🔬"
                        class="w-14 text-center text-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-1 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <input type="text" :name="`config[categories][${i}][label]`" x-model="tile.label" placeholder="Label" required
                        class="flex-1 min-w-0 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <input type="text" :name="`config[categories][${i}][link]`" x-model="tile.link" placeholder="/topics/slug"
                        class="flex-1 min-w-0 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <select :name="`config[categories][${i}][color_key]`" x-model="tile.color_key"
                        class="text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2 py-1.5 bg-white">
                        @foreach($presets ?? [] as $key => $p)
                        <option value="{{ $key }}">{{ ucfirst($key) }}</option>
                        @endforeach
                    </select>
                    <label x-show="sort === 'trending'" x-cloak class="flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400 flex-shrink-0" title="Pin position (ignore trending)">
                        <input type="checkbox" :name="`config[categories][${i}][pinned]`" value="1" x-model="tile.pinned"
                            class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                        📌
                    </label>
                    <button type="button" @click="removeTile(i)" class="p-1.5 text-red-400 hover:text-red-600 flex-shrink-0">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </template>
            <p x-show="tiles.length === 0" class="text-xs text-gray-400 text-center py-2">No tiles yet — add one below.</p>
        </div>

        <button type="button" @click="addTile()"
            class="w-full py-2 border border-dashed border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-500 dark:text-gray-400 hover:border-brand-400 hover:text-brand-600 transition-colors">
            + Add Tile
        </button>
    </div>
    </template>

    <p x-show="source === 'topics'" x-cloak class="text-xs text-gray-400 dark:text-gray-500 bg-gray-50 dark:bg-gray-700/40 rounded-lg p-3">
        Shows every active Topic automatically — icon, label and link come straight from each Topic's own settings
        (manage those under <strong>Topics</strong>). Nothing to add here; use Order and the limit above to control
        how they're ranked and how many show.
    </p>
</div>
