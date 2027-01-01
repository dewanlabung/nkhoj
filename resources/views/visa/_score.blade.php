{{-- Readiness toward the member's own targets, weakest first. Time passing is not progress. --}}
@php
    // A figure with no target set has nothing to be short of.
    $work = collect($prep['bars'])->where('measure', '!=', 'time')->filter(fn ($b) => $b['need']);
    $all = $work->isEmpty() ? collect($readiness) : $work;
    $weak = $all->where('percent', '<', 100)->sortBy('percent')->take(3)->values();
    $score = $all->isEmpty() ? null : (int) round($all->avg('percent'));
@endphp
<section class="{{ $card }} min-w-0">
    <div class="flex items-end justify-between gap-2">
        <div><h2 class="text-sm text-gray-500">{{ $timeline['goal']['code'] ?? 'लक्ष्य' }} तर्फ तयारी</h2>
            <p class="text-4xl font-bold text-gray-900 dark:text-white" data-readiness="{{ $score }}">{{ $score === null ? '—' : $score . '%' }}</p></div>
        @if($all->isNotEmpty())<p class="text-sm text-gray-500 text-right">{{ $all->count() }} मध्ये {{ $all->where('percent', '>=', 100)->count() }} पूरा</p>@endif
    </div>
    @if($weak->isNotEmpty())
        <h3 class="mt-2 text-sm font-semibold text-gray-700 dark:text-gray-200">कमजोर पक्ष (पहिले यी)</h3>
        @include('visa._bars', ['bars' => $weak->map(fn ($b) => $b + ['source' => '', 'need' => '100%', 'have' => $b['percent'] . '%'])->all()])
    @elseif($all->isEmpty())
        <p class="mt-2 text-sm text-gray-500">सर्वे वा “विवरण सेट” भरेपछि तयारी यहाँ देखिन्छ।</p>
    @endif
    <button type="button" @click="go('readiness')" class="mt-2 min-h-[44px] text-sm font-semibold text-brand-600">सबै विश्लेषण हेर्ने →</button>
    <p class="text-xs text-gray-400">तपाईंका लक्ष्यतर्फको प्रगति मात्र हो, स्वीकृतिको ग्यारेन्टी होइन।</p>
</section>
