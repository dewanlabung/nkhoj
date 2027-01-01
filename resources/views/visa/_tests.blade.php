@php $mine = collect($portfolio['points'] ?? [])->keyBy('slug'); $tests = $quizzes->where('slug', '!=', 'profile'); @endphp
<section>
    <h2 class="font-bold text-gray-900 dark:text-white">भिसा अंक परीक्षण</h2>
    <p class="text-sm text-gray-500 mb-3">प्रश्नको उत्तर दिनुहोस्, आफ्नो अंक हेर्नुहोस्।</p>
    <div class="grid grid-cols-2 {{ ($narrow ?? false) ? '' : 'lg:grid-cols-3' }} gap-3">
        @forelse($tests as $quiz)
        @php $score = $mine[$quiz->slug] ?? null; @endphp
        <a href="/visa/test/{{ $quiz->slug }}{{ $score ? '/result' : '' }}" class="{{ $card }} flex flex-col min-h-[10rem] min-w-0 border-2 hover:border-brand-500">
            <span class="text-2xl font-bold text-gray-900 dark:text-white break-words">{{ $quiz->visa_code ?? '—' }}</span>
            <span class="text-sm text-gray-600 dark:text-gray-300 break-words">{{ $quiz->title }}</span>
            <span class="text-xs text-gray-400">{{ count($quiz->questions) }} प्रश्न</span>
            @if($score)<span class="mt-1 text-sm font-semibold {{ $score['passed'] ? 'text-green-600' : 'text-gray-900 dark:text-white' }}">तपाईंको अंक: {{ $score['total'] }} / {{ $score['pass'] ?: $score['max'] }}</span>@endif
            <span class="mt-auto self-end w-8 h-8 rounded-full bg-gray-900 dark:bg-white text-white dark:text-gray-900 grid place-items-center" aria-hidden="true">→</span>
        </a>
        @empty
        <p class="col-span-full text-sm text-gray-500">अहिले कुनै परीक्षण छैन।</p>
        @endforelse
    </div>
</section>
