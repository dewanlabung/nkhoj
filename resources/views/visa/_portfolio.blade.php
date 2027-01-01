{{-- Everything the member has told us, plus their test points. Only they see it. --}}
@php $folded ??= false; @endphp
@if($portfolio)
<section class="{{ $card }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="min-w-0"><h2 class="font-bold text-gray-900 dark:text-white">मेरो पोर्टफोलियो</h2><p class="text-xs text-gray-500">यो तपाईंले मात्र देख्नुहुन्छ।</p></div>
        <a href="/visa/test/profile" onclick="if (document.getElementById('dlg-survey')) { visaOpen('survey'); return false; }" class="px-3 py-1.5 rounded-lg border border-brand-500 text-brand-600 text-sm font-semibold">✎ सर्वे सच्याउने</a>
    </div>
    @if(!$folded && $portfolio['points'])
    <div class="grid sm:grid-cols-2 gap-2 mt-3">
        @foreach($portfolio['points'] as $p)
        <a href="/visa/test/{{ $p['slug'] }}/result" class="block rounded-xl border border-gray-200 dark:border-gray-700 p-3">
            <p class="text-xs text-gray-500">{{ $p['title'] }}</p>
            <p class="text-xl font-bold text-gray-900 dark:text-white">{{ $p['total'] }}<span class="text-sm text-gray-400"> / {{ $p['pass'] ?: $p['max'] }}</span>@if($p['passed'])<span class="ml-2 text-xs font-semibold text-green-600">पुग्यो</span>@endif</p>
        </a>
        @endforeach
    </div>
    @endif
    @if($folded)
    @php
        $d = $profile?->details ?? [];
        $certs = count((array) ($d['certs'] ?? [])) + (empty($d['cert_national']) ? 0 : 1);
        $total = $portfolio['missing'] + collect($portfolio['groups'])->flatten(1)->count();
    @endphp
    <p class="mt-2 text-xs text-gray-500">{{ $total - $portfolio['missing'] }} / {{ $total }} भरिएको</p>
    <div class="h-2.5 rounded bg-gray-200 dark:bg-gray-700 overflow-hidden"><div class="h-full bg-brand-500" style="width:{{ $total ? (int) round(($total - $portfolio['missing']) / $total * 100) : 0 }}%"></div></div>
    <div class="grid grid-cols-3 gap-2 mt-3 text-center">
        @foreach([['स्वयंसेवा', isset($d['volunteer']) ? number_format((int) $d['volunteer']) : '—', 'घण्टा'], ['प्रमाणपत्र', $certs, 'वटा'], ['सम्पत्ति', isset($d['assets']) ? number_format((int) $d['assets']) : '—', '만원']] as [$label, $value, $unit])
        <div class="min-w-0 rounded-xl border border-gray-200 dark:border-gray-700 py-2"><span class="block text-xs text-gray-500">{{ $label }}</span><span class="block text-xl font-bold text-gray-900 dark:text-white break-words">{{ $value }}</span><span class="block text-xs text-gray-400">{{ $unit }}</span></div>
        @endforeach
    </div>
    @endif
    @foreach($portfolio['groups'] as $name => $rows)
    <details class="mt-3" @if(!$folded) open @endif>
    <summary class="cursor-pointer text-sm font-bold text-gray-900 dark:text-white">{{ $name }}</summary>
    <dl class="grid md:grid-cols-2 gap-x-4 text-sm">
        @foreach($rows as $row)
        <div class="flex justify-between gap-3 py-1.5 border-b border-gray-100 dark:border-gray-700"><dt class="min-w-0 text-gray-500">{{ $row['label'] }}</dt><dd class="min-w-0 break-words text-right font-semibold text-gray-900 dark:text-white">{{ $row['value'] }}</dd></div>
        @endforeach
    </dl>
    </details>
    @endforeach
    @if($portfolio['missing'])<p class="mt-2 text-xs text-gray-500">{{ $portfolio['missing'] }} कुरा भर्न बाँकी छ।</p>@endif
</section>
@endif
