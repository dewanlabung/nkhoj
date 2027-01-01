<div class="space-y-4">
    <div class="{{ $card }} flex flex-wrap items-center justify-between gap-2">
        <div class="min-w-0"><h2 class="font-bold text-gray-900 dark:text-white">भिसा गाइड</h2><p class="text-sm text-gray-500">लेख, प्रश्न, पोल र जाँचिएका अपडेट एकै ठाउँमा।</p></div>
        <a href="/topics/visa-guide" class="px-4 py-2 rounded-lg border border-brand-500 text-brand-600 text-sm font-semibold">गाइड खोल्ने</a>
    </div>

    @if($quizzes->isNotEmpty())
    <section>
        <h2 class="font-bold text-gray-900 dark:text-white mb-2">भिसा अंक परीक्षण</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($quizzes as $quiz)
            <a href="/visa/test/{{ $quiz->slug }}" class="{{ $card }} block hover:border-brand-500">
                <p class="font-bold text-gray-900 dark:text-white">{{ $quiz->title }}</p>
                <p class="text-xs text-gray-500">{{ count($quiz->questions) }} प्रश्न · आफ्नो अंक हेर्नुहोस् →</p>
            </a>
            @endforeach
        </div>
    </section>
    @endif

    <details class="{{ $card }}">
        <summary class="font-bold text-gray-900 dark:text-white cursor-pointer">आधिकारिक शब्दावली (नेपाली · 한국어)</summary>
        <dl class="grid sm:grid-cols-2 lg:grid-cols-3 gap-x-4 mt-2 text-sm">
            @foreach(\App\Domains\Visa\Services\VisaProgress::terms() as $term)
            <div class="flex justify-between gap-2 py-1.5 border-b border-gray-100 dark:border-gray-700"><dt class="text-gray-700 dark:text-gray-200">{{ $term['ne'] }}</dt><dd lang="ko" class="font-semibold text-gray-900 dark:text-white text-right">{{ $term['ko'] }}</dd></div>
            @endforeach
        </dl>
    </details>

    <section id="types" x-data="{ group: '' }">
        <h2 class="font-bold text-gray-900 dark:text-white mb-2">कोरियाका भिसा</h2>
        <div class="flex flex-wrap gap-2 mb-3">
            @foreach(['' => 'सबै'] + \App\Domains\Visa\Models\VisaType::GROUPS as $key => $name)
            @continue($key !== '' && !$types->contains('group', $key))
            <button type="button" @click="group = @js($key)" :class="group === @js($key) ? 'bg-brand-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200'" class="px-4 py-1.5 rounded-full text-sm font-semibold">{{ $name }}</button>
            @endforeach
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach($types as $type)
            <a href="/visa/{{ $type->code }}" x-show="!group || group === @js($type->group)" class="{{ $card }} block hover:border-brand-500">
                <p class="text-lg font-bold text-gray-900 dark:text-white">{{ $type->code }}</p>
                <p class="text-sm text-gray-700 dark:text-gray-200">{{ $type->name_ne }}</p>
                <p class="text-xs text-gray-400">{{ $type->name_ko }}</p>
            </a>
            @endforeach
        </div>
    </section>
</div>
