@php $hero ??= false; @endphp
<section class="{{ $hero ? 'rounded-2xl p-4 text-white' : $card }}" @if($hero) style="background:linear-gradient(135deg,#4f46e5,#7c3aed)" @endif>
    <div class="flex items-center justify-between gap-2">
        <h2 class="font-bold {{ $hero ? 'text-white' : 'text-gray-900 dark:text-white' }}">मेरो भिसा @if($profile?->visa_code)<span class="{{ $hero ? 'text-white' : 'text-brand-600' }}">{{ $profile->visa_code }}</span>@endif</h2>
        <button type="button" onclick="visaOpen('dates')" aria-haspopup="dialog" class="px-3 py-1.5 rounded-lg border text-sm {{ $hero ? 'border-white/50 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200' }}">⚙ मिति सेट</button>
    </div>
    <div class="grid grid-cols-2 gap-2 text-center mt-3">
        @foreach([['भिसा अवधि', '체류기간', $visa, $hero ? '#ffffff' : '#4f46e5'], ['श्रम करार', '근로계약', $contract, $hero ? '#fca5a5' : '#dc2626']] as [$name, $ko, $c, $colour])
        <div class="min-w-0">
            <div class="mx-auto w-32 h-32 rounded-full grid place-items-center" style="background:conic-gradient({{ $colour }} {{ $c['percent'] ?? 0 }}%, {{ $hero ? 'rgba(255,255,255,.22)' : 'rgba(148,163,184,.3)' }} 0)">
                <div class="w-24 h-24 rounded-full grid place-content-center {{ $hero ? '' : 'bg-white dark:bg-gray-800' }}" @if($hero) style="background:#5b45e8" @endif>
                    <span class="text-2xl font-bold {{ $hero ? 'text-white' : 'text-gray-900 dark:text-white' }}">{{ $c ? $c['left'] : '—' }}</span>
                    <span class="text-xs {{ $hero ? 'text-indigo-100' : 'text-gray-500' }}">दिन बाँकी</span>
                </div>
            </div>
            <p class="mt-2 text-sm font-semibold {{ $hero ? 'text-white' : 'text-gray-800 dark:text-gray-200' }}">{{ $name }} <span lang="ko" class="font-normal {{ $hero ? 'text-indigo-100' : 'text-gray-500' }}">{{ $ko }}</span></p>
            @if($c && $c['expired'])<p class="text-xs font-semibold {{ $hero ? 'text-red-200' : 'text-red-600' }}">म्याद सकियो ({{ $c['end'] }})</p>
            @elseif($c)<p class="text-xs {{ $hero ? 'text-indigo-50' : 'text-gray-600 dark:text-gray-300' }}">{{ $c['parts'][0] }} वर्ष {{ $c['parts'][1] }} महिना {{ $c['parts'][2] }} दिन</p><p class="text-xs {{ $hero ? 'text-indigo-100' : 'text-gray-500' }}">{{ $c['end'] }} सम्म</p>
            @else<p class="text-xs {{ $hero ? 'text-indigo-100' : 'text-gray-500' }}">मिति राख्नुहोस्</p>@endif
        </div>
        @endforeach
    </div>
    @if($mismatch)
    <div role="alert" class="mt-3 rounded-xl border-2 border-red-500 bg-red-50 dark:bg-red-900/20 p-3 text-sm text-red-800 dark:text-red-200">
        <strong>⚠ भिसा र श्रम करारको म्याद मिल्दैन</strong>@if($mismatch['days']) <span class="whitespace-nowrap">({{ number_format($mismatch['days']) }} दिनको फरक)</span>@endif
        <p class="mt-1">यसले भिसा आवेदन ढिलो हुन सक्छ। <strong>1345</strong> वा अध्यागमन कानुनी अधिकारीसँग सम्पर्क गर्नुहोस्, र <a href="https://www.hikorea.go.kr" target="_blank" rel="noopener" class="underline font-semibold">HiKorea को सूचना</a> हेर्नुहोस्।</p>
    </div>
    @endif
</section>
