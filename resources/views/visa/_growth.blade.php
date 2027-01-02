{{-- One bar for each visa on the road. Filled bars happened, dashed bars are ahead, the line is the goal's target. --}}
@php
    $visas = collect($byVisa);
    $goalVisa = $visas->firstWhere('state', 'goal');
    $current = $visas->firstWhere('state', 'now');
    $year = \App\Domains\Visa\Services\VisaProgress::today()->year;
    $needs = collect($prep['bars'])->keyBy('measure');
    $d = $profile->details ?? [];
    $measures = [
        'income' => ['आम्दानी', ' 만원', (int) ($needs['income']['raw'] ?? 0)],
        'kiip'   => ['KIIP', ' तह', (int) ($needs['kiip']['raw'] ?? $targets['kiip'])],
        'topik'  => ['TOPIK', ' तह', (int) ($needs['topik']['raw'] ?? 0)],
        'assets' => ['सम्पत्ति', ' 만원', (int) ($d['assets_target'] ?? 0) ?: (int) $targets['assets']],
    ];
    $word = ['done' => 'पूरा', 'now' => 'अहिले', 'next' => 'अर्को', 'plan' => 'योजना', 'goal' => 'लक्ष्य'];
@endphp
<div x-data="{ m: 'income' }" class="mt-3">
    <div class="flex flex-wrap gap-2 mb-3">
        @foreach($measures as $key => [$name])
        <button type="button" @click="m = '{{ $key }}'" :aria-pressed="m === '{{ $key }}'" :class="m === '{{ $key }}' ? 'bg-brand-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200'" class="px-4 py-1.5 rounded-full text-sm font-semibold">{{ $name }}</button>
        @endforeach
    </div>
    @foreach($measures as $key => [$name, $unit, $target])
    @php
        $values = $visas->pluck($key)->filter(fn ($v) => $v !== null);
        $top = max(1, $target, (int) $values->max()) * 1.18;
        $have = $current[$key] ?? null;
        $money = in_array($key, ['income', 'assets'], true);
        $next = $visas->first(fn ($v) => $v['future'] && $v['state'] !== 'goal' && $v[$key] !== null);
        $before = $visas->first(fn ($v) => $v['state'] === 'done' && $v[$key] !== null);
    @endphp
    <div x-show="m === '{{ $key }}'" @if($key !== 'income') x-cloak @endif>
        @if($target)<p class="text-xs font-semibold text-amber-700 dark:text-amber-400">- - लक्ष्य {{ number_format($target) }}{{ $unit }}</p>@endif
        <div class="overflow-x-auto" tabindex="0" role="group" aria-label="{{ $name }} भिसा अनुसार">
            <div class="flex gap-2 min-w-full">
                @foreach($visas as $visa)
                @php $v = $visa[$key]; $asked = in_array($key, $visa['needed'], true); @endphp
                <div class="flex-1 min-w-[3.25rem] text-center">
                    <div class="relative h-48 border-b border-gray-300 dark:border-gray-600">
                        @if($target)<span class="absolute -inset-x-1 border-t-2 border-dashed border-amber-500" style="bottom:{{ round($target / $top * 100, 2) }}%" aria-hidden="true"></span>@endif
                        @if($v !== null)
                        <span class="absolute bottom-0 inset-x-1.5 rounded-t {{ $visa['future'] ? 'border-2 border-dashed border-brand-500 bg-brand-500/10' : 'bg-brand-500' }} {{ $visa['state'] === 'now' ? 'ring-2 ring-gray-900 dark:ring-white' : '' }}" style="height:{{ max(1, round($v / $top * 100, 2)) }}%" aria-hidden="true"></span>
                        <span class="absolute inset-x-0 text-xs font-bold text-gray-900 dark:text-white" style="bottom:calc({{ round($v / $top * 100, 2) }}% + 3px)">{{ number_format($v) }}</span>
                        @else
                        <span class="absolute inset-x-0 bottom-2 text-xs text-gray-400">—</span>
                        @endif
                    </div>
                    <p class="mt-1 text-sm font-bold text-gray-900 dark:text-white">{{ $visa['code'] }}</p>
                    <p class="text-xs text-gray-600 dark:text-gray-300">{{ substr($visa['when'], 0, 4) }} · {{ $word[$visa['state']] }}</p>
                    <p class="text-[11px] text-gray-400">@if($asked)चाहिने@elseif($visa['spent']){{ $visa['spent'] }} वर्ष@endif</p>
                </div>
                @endforeach
            </div>
        </div>
        <div class="mt-2 rounded-xl bg-gray-50 dark:bg-gray-700/50 p-3 text-sm text-gray-700 dark:text-gray-200">
            @if($have === null)<p>अहिलेको भिसाको {{ $name }} भरेपछि अर्को भिसासम्मको दूरी देखिन्छ।</p>
            @else
                @if($next && $next[$key] > $have)<p>{{ $next['code'] }} को लागि अझै <strong>{{ number_format($next[$key] - $have) }}{{ $unit }}</strong> बाँकी।</p>@endif
                @if(!$target)<p>लक्ष्य तोकिएको छैन।</p>
                @elseif($have >= $target)<p class="font-semibold text-green-700 dark:text-green-400">लक्ष्य पुगिसकेको छ।</p>
                @elseif($money && $goalVisa && (int) substr($goalVisa['when'], 0, 4) > $year)<p>{{ $goalVisa['code'] }} ({{ substr($goalVisa['when'], 0, 4) }}) सम्म पुग्न हरेक वर्ष करिब <strong>+{{ number_format((int) ceil(($target - $have) / ((int) substr($goalVisa['when'], 0, 4) - $year))) }}{{ $unit }}</strong> चाहिन्छ।</p>
                @else<p>लक्ष्यसम्म अझै <strong>{{ number_format($target - $have) }}{{ $unit }}</strong> बाँकी।</p>@endif
                @if($before)<p>{{ $before['code'] }} देखि अहिलेसम्म {{ $have >= $before[$key] ? '+' : '' }}{{ number_format($have - $before[$key]) }}{{ $unit }}।</p>@endif
            @endif
        </div>
    </div>
    @endforeach
    <p class="mt-2 text-xs text-gray-500"><span class="inline-block w-3 h-3 rounded-sm bg-brand-500 align-middle"></span> भएको &nbsp; <span class="inline-block w-3 h-3 rounded-sm border-2 border-dashed border-brand-500 align-middle"></span> योजना वा चाहिने</p>
    <details class="text-xs text-gray-600 dark:text-gray-300">
        <summary class="cursor-pointer font-semibold">तालिकामा हेर्नुहोस्</summary>
        <div class="overflow-x-auto"><table class="w-full mt-1 text-left">
            <tr><th class="pr-2">भिसा</th>@foreach($measures as [$name])<th class="pr-2">{{ $name }}</th>@endforeach</tr>
            @foreach($visas as $visa)<tr><td class="pr-2">{{ $visa['code'] }} ({{ substr($visa['when'], 0, 4) }})</td>@foreach($measures as $key => [$name, $unit])<td class="pr-2">{{ $visa[$key] === null ? '—' : number_format($visa[$key]) . $unit }}</td>@endforeach</tr>@endforeach
        </table></div>
    </details>
</div>
