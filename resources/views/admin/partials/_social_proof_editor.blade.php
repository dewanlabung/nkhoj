{{--
  Editor for the social_proof ("Get Connected") widget type.
  Expects an Alpine `type` var already in scope from the parent form, plus:
  $spPresets (Widget::socialPlatformPresets()), $spReaderCount, $spReaderLabel,
  $spLinks (PHP array) for initial values.
--}}
<div x-show="type === 'social_proof'" x-cloak
     x-data="{
        links: {{ \Illuminate\Support\Js::from($spLinks ?? []) }},
        addLink() { this.links.push({ platform: 'facebook', url: '', followers: '' }); },
        removeLink(i) { this.links.splice(i, 1); },
     }"
     class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5 space-y-4">
    <h3 class="font-bold text-gray-900 dark:text-white text-sm">Get Connected</h3>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
            <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Reader count</label>
            <input type="text" name="config[reader_count]" value="{{ $spReaderCount ?? '12,400+' }}"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Label</label>
            <input type="text" name="config[reader_label]" value="{{ $spReaderLabel ?? 'Get fresh content from नखोज' }}"
                class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-2">
        </div>
    </div>

    <div class="space-y-2">
        <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400">Social links</label>
        <template x-for="(link, i) in links" :key="i">
            <div class="flex items-center gap-2 bg-gray-50 dark:bg-gray-700/40 rounded-lg p-2.5">
                <select :name="`config[social_links][${i}][platform]`" x-model="link.platform"
                    class="text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2 py-1.5 bg-white">
                    @foreach($spPresets ?? [] as $key => $p)
                    <option value="{{ $key }}">{{ $p['label'] }}</option>
                    @endforeach
                    <option value="other">Other</option>
                </select>
                <input type="url" :name="`config[social_links][${i}][url]`" x-model="link.url" placeholder="https://…" required
                    class="flex-1 min-w-0 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <input type="text" :name="`config[social_links][${i}][followers]`" x-model="link.followers" placeholder="12.3K"
                    class="w-24 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <button type="button" @click="removeLink(i)" class="p-1.5 text-red-400 hover:text-red-600 flex-shrink-0">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </template>
        <p x-show="links.length === 0" class="text-xs text-gray-400 text-center py-2">No social links yet — add one below.</p>
    </div>

    <button type="button" @click="addLink()"
        class="w-full py-2 border border-dashed border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-500 dark:text-gray-400 hover:border-brand-400 hover:text-brand-600 transition-colors">
        + Add Social Link
    </button>

    <p class="text-xs text-gray-400 dark:text-gray-500">
        Follower count is free text (e.g. "12.3K") shown under each icon — leave it blank to hide it for that link.
    </p>
</div>
