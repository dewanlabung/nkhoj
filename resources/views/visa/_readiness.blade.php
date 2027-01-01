@php
    // Colours are the checked default categorical set, in fixed order.
    $series = ['income' => [$chart['incomeLabel'] ?: 'आम्दानी', '#257de0'], 'korean' => ['कोरियन भाषा', '#f47230'], 'assets' => ['सम्पत्ति', '#00b894'], 'degree' => ['शिक्षा', '#f2a600']];
    $rows = $chart['rows'];
    $top = min(200, max(100, (int) ceil(collect($rows)->flatMap(fn ($r) => $r['values'])->max() / 25) * 25));
    $hints = collect($readiness)->pluck('hint')->filter();
@endphp
<section class="{{ $card }}">
    <div class="flex items-center justify-between gap-2">
        <h2 class="font-bold text-gray-900 dark:text-white">{{ $timeline['goal']['code'] ?? 'लक्ष्य' }} को तयारी</h2>
        <button type="button" onclick="visaOpen('readiness')" aria-haspopup="dialog" class="px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-sm text-gray-700 dark:text-gray-200">⚙ विवरण सेट</button>
    </div>

    @if($prep['bars'])
    <h3 class="mt-3 text-sm font-semibold text-gray-700 dark:text-gray-200">तयारीको अवस्था @if($prep['age'])<span class="ml-1 px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-xs">उमेर {{ $prep['age'] }}</span>@endif</h3>
    @include('visa._bars', ['bars' => $prep['bars']])
    @endif

    @if($rows)
    <h3 class="mt-4 text-sm font-semibold text-gray-700 dark:text-gray-200">वर्ष अनुसार प्रगति</h3>
    <div x-data="{ on: { income: true, korean: true, assets: true, degree: true, average: true }, tip: '', rows: @js($rows),
            get line() { return this.rows.map((r, i) => r.average === null ? null : ((i + 0.5) / this.rows.length * 100) + ',' + (100 - r.average / {{ $top }} * 100)).filter(Boolean).join(' ') } }" class="mt-3">
        <div class="flex flex-wrap gap-2 mb-3">
            @foreach($series as $key => [$name, $colour])
            <button type="button" @click="on.{{ $key }} = !on.{{ $key }}" :aria-pressed="on.{{ $key }}" :class="on.{{ $key }} ? '' : 'opacity-40'" class="flex items-center gap-1.5 text-xs font-semibold text-gray-700 dark:text-gray-200 px-2 py-1 rounded-lg border border-gray-200 dark:border-gray-700"><span class="w-3 h-3 rounded-sm" style="background:{{ $colour }}"></span>{{ $name }}</button>
            @endforeach
            <button type="button" @click="on.average = !on.average" :aria-pressed="on.average" :class="on.average ? '' : 'opacity-40'" class="flex items-center gap-1.5 text-xs font-semibold text-gray-700 dark:text-gray-200 px-2 py-1 rounded-lg border border-gray-200 dark:border-gray-700"><span class="w-4 border-t-2 border-dashed border-gray-500"></span>औसत</button>
        </div>
        <div class="flex gap-2">
            <div class="flex flex-col justify-between h-44 text-[10px] text-gray-400 text-right w-8 shrink-0" aria-hidden="true"><span>{{ $top }}%</span><span>{{ $top / 2 }}%</span><span>0</span></div>
            <div class="flex-1 min-w-0 overflow-x-auto">
                <div style="min-width:{{ count($rows) * 72 }}px">
                    <div class="relative h-44 border-b border-gray-300 dark:border-gray-600">
                        <div class="absolute inset-x-0 top-1/2 border-t border-gray-100 dark:border-gray-700"></div>
                        <div class="absolute inset-0 flex">
                            @foreach($rows as $row)
                            <div class="flex-1 flex items-end justify-center gap-0.5">
                                @foreach($series as $key => [$name, $colour])
                                    @if($row['values'][$key] !== null)
                                    <button type="button" x-show="on.{{ $key }}" @click="tip = @js($row['year'] . ' · ' . $name . ': ' . $row['values'][$key] . '% (' . $row['raw'][$key] . ')')" @mouseenter="$el.click()"
                                        class="w-3 rounded-t" style="height:{{ max(1, min(100, $row['values'][$key] / $top * 100)) }}%;background:{{ $colour }}"
                                        aria-label="{{ $row['year'] }} {{ $name }} {{ $row['values'][$key] }}%"></button>
                                    @endif
                                @endforeach
                            </div>
                            @endforeach
                        </div>
                        <svg x-show="on.average" class="absolute inset-0 w-full h-full pointer-events-none text-gray-500" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><polyline :points="line" fill="none" stroke="currentColor" stroke-width="2" stroke-dasharray="5 4" vector-effect="non-scaling-stroke"/></svg>
                    </div>
                    <div class="flex">@foreach($rows as $row)<div class="flex-1 text-center text-xs text-gray-600 dark:text-gray-300">{{ $row['year'] }}<br><span class="text-gray-400">{{ $row['visa'] ?? '—' }}@if($row['average'] !== null) · {{ $row['average'] }}%@endif</span></div>@endforeach</div>
                </div>
            </div>
        </div>
        <p class="mt-2 min-h-[1.25rem] text-xs text-gray-700 dark:text-gray-200" role="status" x-text="tip || 'बार थिचेर विवरण हेर्नुहोस्।'"></p>
        <details class="text-xs text-gray-600 dark:text-gray-300">
            <summary class="cursor-pointer font-semibold">तालिकामा हेर्नुहोस्</summary>
            <div class="overflow-x-auto"><table class="w-full mt-1 text-left">
                <tr><th class="pr-2">वर्ष</th>@foreach($series as [$name, $colour])<th class="pr-2">{{ $name }}</th>@endforeach</tr>
                @foreach($rows as $row)<tr><td class="pr-2">{{ $row['year'] }}</td>@foreach($series as $key => $s)<td class="pr-2">{{ $row['raw'][$key] }}</td>@endforeach</tr>@endforeach
            </table></div>
        </details>
    </div>
    @else
    <p class="mt-3 text-sm text-gray-500">“विवरण सेट” थिचेर आम्दानी, भाषा, सम्पत्ति र शिक्षा भर्नुहोस्। हरेक वर्षको विवरण चार्टमा देखिन्छ।</p>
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
