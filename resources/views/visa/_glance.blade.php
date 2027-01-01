{{-- Wide screens only: the portfolio at a glance. --}}
@if($portfolio)
<section class="{{ $card }} min-w-0">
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
