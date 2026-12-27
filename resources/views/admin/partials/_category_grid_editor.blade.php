{{--
  Structured tile editor for the category_grid widget type.
  Expects in scope: $presets (Widget::colorPresets()), $topics (Category collection),
  and an Alpine `type` var already in scope from the parent form, plus:
  $cgShowSearch, $cgSearchPlaceholder, $cgTiles (PHP array) for initial values.
--}}
<div x-show="type === 'category_grid'" x-cloak
     x-data="{
        tiles: {{ \Illuminate\Support\Js::from($cgTiles ?? []) }},
        addTile(t) { this.tiles.push(t || { icon: '🔖', label: '', link: '', color_key: 'blue' }); },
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
            });
            this.$refs.topicSelect.value = '';
        }
     }"
     class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5 space-y-4">
    <h3 class="font-bold text-gray-900 dark:text-white text-sm">Topic Icon Tiles</h3>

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
