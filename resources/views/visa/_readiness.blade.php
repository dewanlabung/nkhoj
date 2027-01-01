@php
    $hints = collect($readiness)->pluck('hint')->filter();
    // A figure with no target is not drawn as an empty bar.
    $shown = collect($prep['bars'])->filter(fn ($b) => $b['need'] || $b['measure'] === 'time')->values()->all();
    $filled = collect($byVisa)->contains(fn ($r) => collect(\App\Domains\Visa\Services\VisaProgress::GROWTH)->contains(fn ($k) => $r[$k] !== null));
@endphp
<section class="{{ $card }}">
    <div class="flex items-center justify-between gap-2">
        <h2 class="font-bold text-gray-900 dark:text-white">{{ $timeline['goal']['code'] ?? 'लक्ष्य' }} को तयारी</h2>
        <button type="button" onclick="visaOpen('readiness')" aria-haspopup="dialog" class="px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-sm text-gray-700 dark:text-gray-200">⚙ विवरण सेट</button>
    </div>

    @if($prep['bars'])
    <h3 class="mt-3 text-sm font-semibold text-gray-700 dark:text-gray-200">तयारीको अवस्था @if($prep['age'])<span class="ml-1 px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-xs">उमेर {{ $prep['age'] }}</span>@endif</h3>
    @include('visa._bars', ['bars' => $shown])
    @endif

    <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">भिसा अनुसार प्रगति</h3>
        <button type="button" onclick="visaOpen('progress')" aria-haspopup="dialog" class="px-3 py-1.5 rounded-lg bg-brand-500 text-white text-sm font-semibold">सबै भिसा भर्ने</button>
    </div>
    @if(!$byVisa)
    <p class="mt-2 text-sm text-gray-500">पहिले “लक्ष्य सेट” मा आफ्ना भिसा चरण र लक्ष्य राख्नुहोस्।</p>
    @elseif($filled)
        @include('visa._growth')
    @else
    <p class="mt-2 text-sm text-gray-500">“सबै भिसा भर्ने” थिचेर हरेक भिसाको बेलाको आम्दानी, भाषा र सम्पत्ति भर्नुहोस्।</p>
    @endif

    {{-- Income and KIIP are already in the diagram above. --}}
    @foreach(collect($readiness)->reject(fn ($r) => $prep['bars'] && \Illuminate\Support\Str::contains($r['label'], ['KIIP', 'आम्दानी'])) as $r)
    <div class="mt-3">
        <div class="flex justify-between gap-2 text-sm text-gray-700 dark:text-gray-200"><span>{{ $r['label'] }}</span><strong>{{ $r['percent'] }}%</strong></div>
        <div class="h-2.5 rounded bg-gray-200 dark:bg-gray-700 overflow-hidden" role="progressbar" aria-label="{{ $r['label'] }}" aria-valuenow="{{ $r['percent'] }}" aria-valuemin="0" aria-valuemax="100"><div class="h-full bg-brand-500" style="width:{{ $r['percent'] }}%"></div></div>
    </div>
    @endforeach
    @if($hints->isNotEmpty())
    <div class="mt-3 rounded-xl border border-gray-100 dark:border-gray-700 p-3 text-sm text-gray-700 dark:text-gray-200"><strong>💡 अबका सुझाव</strong>
        <ul class="list-disc pl-5">@foreach($hints as $hint)<li>{{ $hint }}</li>@endforeach</ul></div>
    @endif
    <p class="text-xs text-gray-400 mt-2">यो तयारी सूची हो, योग्यताको निर्णय होइन।</p>
    @if($profile)<form method="POST" action="/visa/me" class="mt-3" onsubmit="return confirm('तपाईंको भिसा विवरण मेटाउने?')">@csrf @method('DELETE')<button class="text-xs font-semibold text-red-600">मेरो विवरण मेटाउनुहोस्</button></form>@endif
</section>
