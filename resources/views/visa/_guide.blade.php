{{-- The Visa Guide topic's articles, questions and polls, shown here without another tap. --}}
<section class="{{ $card }}" x-data="{ kind: 'posts' }">
    <div class="flex flex-wrap gap-2 mb-3">
        @foreach(['posts' => 'लेख', 'questions' => 'प्रश्न', 'polls' => 'पोल', 'updates' => 'अपडेट', 'terms' => 'शब्दावली'] as $key => $name)
        <button type="button" @click="kind = '{{ $key }}'" :aria-pressed="kind === '{{ $key }}'" :class="kind === '{{ $key }}' ? 'bg-brand-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200'" class="px-4 py-1.5 rounded-full text-sm font-semibold">{{ $name }}</button>
        @endforeach
    </div>
    <div x-show="kind === 'posts'">
        @forelse($guide['posts'] as $post)
        @if($loop->index < 6)
        <a href="/posts/{{ $post->slug }}" class="flex items-center justify-between gap-3 py-3 border-b border-gray-100 dark:border-gray-700">
            <span class="min-w-0 font-semibold text-gray-900 dark:text-white break-words">{{ $post->title }}</span>
            @if($post->thumbnail_url)<img src="{{ $post->thumbnail_url }}" alt="" loading="lazy" class="w-28 h-20 shrink-0 rounded-xl object-cover">
            @else<span class="w-28 h-20 shrink-0 rounded-xl bg-brand-500/10 text-brand-600 grid place-items-center text-xs font-bold" aria-hidden="true">भिसा गाइड</span>@endif
        </a>
        @endif
        @empty<p class="text-sm text-gray-500">अहिले कुनै लेख छैन।</p>@endforelse
    </div>
    <div x-show="kind === 'questions'" x-cloak>
        @forelse($guide['questions'] as $question)
        <a href="/questions/{{ $question->slug }}" class="block py-3 border-b border-gray-100 dark:border-gray-700"><span class="font-semibold text-gray-900 dark:text-white">{{ $question->title }}</span><span class="block text-xs text-gray-400">{{ $question->answers_count }} उत्तर</span></a>
        @empty<p class="text-sm text-gray-500">अहिले कुनै प्रश्न छैन।</p>@endforelse
    </div>
    <div x-show="kind === 'polls'" x-cloak>
        @forelse($guide['polls'] as $poll)
        <a href="/polls/{{ $poll->id }}" class="block py-3 border-b border-gray-100 dark:border-gray-700 font-semibold text-gray-900 dark:text-white">{{ $poll->question }}</a>
        @empty<p class="text-sm text-gray-500">अहिले कुनै पोल छैन।</p>@endforelse
    </div>
    <div x-show="kind === 'updates'" x-cloak>
        @if($notices->isEmpty())<p class="text-sm text-gray-500">अहिले जाँचिएको कुनै अपडेट छैन।</p>@endif
        @include('visa._notices')
    </div>
    <div x-show="kind === 'terms'" x-cloak>
    <h3 class="font-bold text-gray-900 dark:text-white mb-1">आधिकारिक शब्दावली (नेपाली · 한국어)</h3>
    <dl class="grid sm:grid-cols-2 gap-x-4 text-sm">
        @foreach(\App\Domains\Visa\Services\VisaProgress::terms() as $term)
        <div class="flex justify-between gap-2 py-1.5 border-b border-gray-100 dark:border-gray-700"><dt class="text-gray-700 dark:text-gray-200">{{ $term['ne'] }}</dt><dd lang="ko" class="font-semibold text-gray-900 dark:text-white text-right">{{ $term['ko'] }}</dd></div>
        @endforeach
    </dl>
    </div>
    <div class="flex flex-wrap gap-2 mt-3">
        <a href="/topics/visa-guide" class="px-4 py-2 rounded-lg border border-brand-500 text-brand-600 text-sm font-semibold">थप हेर्ने</a>
        <a href="/ask-question" class="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">प्रश्न सोध्ने</a>
    </div>
</section>
