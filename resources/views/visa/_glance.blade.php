{{-- Wide screens only: the summary shows the journey, readiness and portfolio at a glance. --}}
<div class="hidden lg:block lg:col-span-3 min-w-0">@include('visa._journey')</div>
<section class="{{ $card }} hidden lg:block {{ $portfolio ? 'lg:col-span-2' : 'lg:col-span-3' }} min-w-0">
    <div class="flex items-center justify-between gap-2">
        <h2 class="font-bold text-gray-900 dark:text-white">{{ $timeline['goal']['code'] ?? 'लक्ष्य' }} को तयारी</h2>
        <button type="button" @click="go('readiness')" class="text-sm font-semibold text-brand-600">सबै हेर्ने →</button>
    </div>
    @if($prep['bars'])
        @include('visa._bars', ['bars' => $prep['bars']])
    @else
        <p class="mt-2 text-sm text-gray-500">आम्दानी र भाषा भरेपछि तयारी यहाँ देखिन्छ।</p>
    @endif
</section>
@if($portfolio)
<section class="{{ $card }} hidden lg:block min-w-0">
    <div class="flex items-center justify-between gap-2">
        <h2 class="font-bold text-gray-900 dark:text-white">मेरो पोर्टफोलियो</h2>
        <button type="button" @click="go('profile')" class="text-sm font-semibold text-brand-600">खोल्ने →</button>
    </div>
    @php
        $filled = collect($portfolio['groups'])->flatten(1)->count();
        $d = $profile?->details ?? [];
    @endphp
    <dl class="mt-2 text-sm divide-y divide-gray-100 dark:divide-gray-700">
        @foreach([['भरिएको', $filled . ' / ' . ($filled + $portfolio['missing'])], ['स्वयंसेवा', isset($d['volunteer']) ? number_format((int) $d['volunteer']) . ' घण्टा' : '—'], ['प्रमाणपत्र', count((array) ($d['certs'] ?? [])) + (empty($d['cert_national']) ? 0 : 1)]] as [$label, $value])
        <div class="flex justify-between gap-2 py-1.5"><dt class="text-gray-500">{{ $label }}</dt><dd class="font-semibold text-gray-900 dark:text-white">{{ $value }}</dd></div>
        @endforeach
    </dl>
</section>
@endif
