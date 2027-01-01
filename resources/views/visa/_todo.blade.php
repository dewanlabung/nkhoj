{{-- The one thing to do now. --}}
@php
    $d = $profile?->details ?? [];
    $soon = collect([['भिसा', $visa], ['श्रम करार', $contract]])->filter(fn ($x) => $x[1] && ($x[1]['expired'] || $x[1]['left'] <= 180))->sortBy(fn ($x) => $x[1]['expired'] ? -1 : $x[1]['left'])->first();
    // Time passing is not progress, so it counts neither as readiness nor as the thing to do.
    $work = collect($prep['bars'])->where('measure', '!=', 'time')->filter(fn ($b) => $b['need'])->values()->all();
    $short = collect($work)->first(fn ($b) => $b['percent'] < 100);
    $hint = collect($readiness)->pluck('hint')->filter()->first();
    [$text, $button, $action] = match (true) {
        !$visa && !$contract => ['भिसा र श्रम करार सकिने मिति राख्नुहोस्, अनि बाँकी दिन देखिन्छ।', 'मिति राख्ने', "visaOpen('dates')"],
        (bool) $soon => [$soon[0] . ($soon[1]['expired'] ? ' को म्याद सकियो।' : " {$soon[1]['left']} दिनमा सकिन्छ।") . ' म्याद थप वा परिवर्तनबारे 1345 वा HiKorea मा पक्का गर्नुहोस्।', 'HiKorea खोल्ने', 'hikorea'],
        !$surveyed && $form => ['आफ्नो सर्वे भर्नुहोस्, अनि तयारी र पोर्टफोलियो देखिन्छ।', 'सर्वे भर्ने', "visaOpen('survey')"],
        (bool) $hint => [$hint, 'तयारी हेर्ने →', "go('readiness')"],
        (bool) $short => [$short['label'] . ' अझै पुगेको छैन।', 'तयारी हेर्ने →', "go('readiness')"],
        default => ['अहिले राखिएका लक्ष्य पूरा देखिन्छन्। विवरण बदलिँदा अद्यावधिक गर्नुहोस्।', 'यात्रा हेर्ने →', "go('journey')"],
    };
@endphp
<div class="min-w-0">
    <section class="rounded-2xl border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/20 p-4">
        <h2 class="font-bold text-gray-900 dark:text-white">अब गर्ने एउटा काम</h2>
        <p class="mt-1 text-sm text-gray-700 dark:text-gray-200">{{ $text }}</p>
        @if($action === 'hikorea')
        <a href="https://www.hikorea.go.kr" target="_blank" rel="noopener" class="mt-3 inline-block px-4 py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold">{{ $button }}</a>
        @else
        <button type="button" @click="{{ $action }}" class="mt-3 px-4 py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold">{{ $button }}</button>
        @endif
    </section>
</div>
