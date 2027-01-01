<section id="types" x-data="{ group: '', q: '' }">
    <h2 class="font-bold text-gray-900 dark:text-white mb-2">कोरियाका भिसा</h2>
    <label class="block mb-3"><span class="sr-only">भिसा कोड वा नाम खोज्ने</span>
        <input type="search" x-model="q" placeholder="भिसा कोड वा नाम खोज्ने" class="w-full rounded-xl border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white text-base"></label>
    <div class="flex flex-wrap gap-2 mb-3">
        @foreach(['' => 'सबै'] + \App\Domains\Visa\Models\VisaType::GROUPS as $key => $name)
        @continue($key !== '' && !$types->contains('group', $key))
        <button type="button" @click="group = @js($key)" :class="group === @js($key) ? 'bg-brand-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200'" class="px-4 py-1.5 rounded-full text-sm font-semibold">{{ $name }}</button>
        @endforeach
    </div>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
        @foreach($types as $type)
        @php $words = mb_strtolower($type->code . ' ' . str_replace('-', '', $type->code) . ' ' . $type->name_ne . ' ' . $type->name_ko); @endphp
        <a href="/visa/{{ $type->code }}" x-show="(!group || group === @js($type->group)) && @js($words).includes(q.trim().toLowerCase())" class="{{ $card }} block hover:border-brand-500">
            <p class="text-lg font-bold text-gray-900 dark:text-white">{{ $type->code }}</p>
            <p class="text-sm text-gray-700 dark:text-gray-200">{{ $type->name_ne }}</p>
            <p class="text-xs text-gray-400" lang="ko">{{ $type->name_ko }}</p>
        </a>
        @endforeach
    </div>
</section>
