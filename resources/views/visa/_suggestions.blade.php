@if($suggested)
<section>
    <h2 class="font-bold text-gray-900 dark:text-white mb-2">तपाईंका लागि सम्भावित बाटो</h2>
    @if(collect($suggested)->flatMap(fn ($r) => $r['steps'])->contains(fn ($s) => !$s['rule']->checked_on))<p class="text-xs text-amber-600 mb-2">⚠ केही नियम अझै आधिकारिक स्रोतसँग जाँच भएको छैन। आवेदन अघि HiKorea वा 1345 मा पक्का गर्नुहोस्।</p>@endif
    <div class="grid {{ ($stacked ?? false) ? '' : 'md:grid-cols-3' }} gap-3">
        @foreach($suggested as $n => $route)
        <div class="{{ $card }}">
            <p class="text-xs text-gray-500">{{ $n ? 'अर्को बाटो' : 'छोटो बाटो' }} · कम्तीमा करिब {{ $route['months'] }} महिना (अनुमान)</p>
            <p class="font-bold text-gray-900 dark:text-white">{{ $route['steps'][0]['rule']->from_code }}@foreach($route['steps'] as $step) → {{ $step['rule']->to_code }}@endforeach</p>
            @php $open = collect($route['steps'])->flatMap(fn ($s) => $s['conditions'])->where('state', '!=', 'met')->pluck('label')->unique()->take(3); @endphp
            @if($open->isNotEmpty())<ul class="mt-1 text-xs text-gray-600 dark:text-gray-300 list-disc pl-4">@foreach($open as $label)<li>{{ $label }}</li>@endforeach</ul>@endif
        </div>
        @endforeach
    </div>
    <p class="text-xs text-gray-400 mt-2">अध्यागमन नियम बदलिन्छन्। <a href="/visa/path" class="underline">सबै शर्त हेर्नुहोस्</a> र 1345 मा पक्का गर्नुहोस्।</p>
</section>
@endif
