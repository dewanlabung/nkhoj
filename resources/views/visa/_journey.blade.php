@php
    $goal = $timeline['goal'];
    $entry = $profile?->details['entry_date'] ?? null;
    $nextCode = $profile?->details['next_code'] ?? null;
    $nextDate = $profile?->details['next_date'] ?? null;
    // A next step that is already planned for later is one step, not two.
    $planned = $nextCode ? collect($timeline['stages'])->search(fn ($s) => $s['code'] === $nextCode && $s['done'] <= 0) : false;
    $clash = $planned !== false && $nextDate && substr($nextDate, 0, 7) !== $timeline['stages'][$planned]['start'] ? $timeline['stages'][$planned]['start'] : null;
    $nodes = collect($entry ? [['code' => '✈', 'when' => substr($entry, 0, 7), 'state' => 'done', 'note' => 'कोरिया प्रवेश']] : [])
        ->concat(collect($timeline['stages'])->map(fn ($s, $i) => ['code' => $s['code'], 'when' => $s['start'], 'state' => $i === $planned ? 'next' : ($s['done'] >= 1 ? 'done' : ($s['done'] > 0 ? 'now' : 'plan')), 'note' => $i === $planned ? 'अर्को कदम' : $s['end'] . ' सम्म']))
        ->when($nextCode && $planned === false, fn ($n) => $n->push(['code' => $nextCode, 'when' => $nextDate ?? '—', 'state' => 'next', 'note' => 'अर्को कदम']))
        ->when($goal, fn ($n) => $n->push(['code' => $goal['code'], 'when' => $goal['date'], 'state' => 'goal', 'note' => $goal['months'] . ' महिना बाँकी']));
    $look = ['done' => 'bg-brand-500 border-brand-500 text-white', 'now' => 'border-brand-500 text-brand-600 ring-4 ring-brand-500/20', 'plan' => 'border-gray-300 dark:border-gray-600 text-gray-500', 'goal' => 'border-amber-500 text-amber-600', 'next' => 'border-dashed border-brand-500 bg-brand-500/10 text-brand-600 ring-4 ring-brand-500/30'];
    $word = ['done' => 'पूरा', 'now' => 'अहिले', 'plan' => 'योजना', 'goal' => 'लक्ष्य', 'next' => 'सम्भावित'];
    // With a next step planned, the stretch up to the target is no longer a blank.
    $last = collect($timeline['stages'])->last();
    $gaps = collect($timeline['stages'])->pluck('gap');
    if (!$nextCode || $planned !== false) {
        $gaps->push($goal['gap'] ?? null);
    } elseif ($last && $nextDate && $nextDate > \Illuminate\Support\Carbon::parse($last['end'] . '-01')->addMonthNoOverflow()->format('Y-m')) {
        $gaps->push([$last['end'], $nextDate]);
    }
@endphp
<section class="{{ $card }}">
    <div class="flex items-center justify-between gap-2">
        <h2 class="font-bold text-gray-900 dark:text-white">भिसा यात्रा @if($goal)→ {{ $goal['code'] }}@endif</h2>
        <button type="button" onclick="visaOpen('goal')" aria-haspopup="dialog" class="px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-sm text-gray-700 dark:text-gray-200">⚙ लक्ष्य सेट</button>
    </div>
    @if($nodes->isEmpty())
    <p class="mt-3 text-sm text-gray-500">“लक्ष्य सेट” थिचेर कोरिया आएदेखिको भिसा र लक्ष्य राख्नुहोस्।</p>
    @else
    <div class="overflow-x-auto mt-3" tabindex="0" role="group" aria-label="भिसा यात्रा">
        <ol class="flex w-full">
            @foreach($nodes as $node)
            <li class="flex-1 min-w-[3.75rem] text-center {{ $node['state'] === 'next' ? 'rounded-xl bg-brand-500/5' : '' }}">
                <div class="flex items-center">
                    <span class="h-0.5 flex-1 {{ $loop->first ? '' : 'bg-gray-300 dark:bg-gray-600' }}"></span>
                    <span class="w-10 h-10 rounded-full border-2 grid place-items-center text-xs font-bold {{ $look[$node['state']] }}">{{ ['done' => '✓', 'goal' => '🎯', 'next' => '→'][$node['state']] ?? '●' }}</span>
                    <span class="h-0.5 flex-1 {{ $loop->last ? '' : 'bg-gray-300 dark:bg-gray-600' }}"></span>
                </div>
                <p class="mt-1 font-bold text-sm text-gray-900 dark:text-white">{{ $node['code'] }}</p>
                <p class="text-xs text-gray-600 dark:text-gray-300">{{ $node['when'] }}</p>
                <p class="text-xs text-gray-500 px-0.5">{{ $word[$node['state']] }}<br>{{ $node['note'] }}</p>
            </li>
            @endforeach
        </ol>
    </div>
    @endif
    @if(!$nextCode && $possible)
    <p class="mt-2 text-sm text-gray-700 dark:text-gray-200">सम्भावित अर्को भिसा: @foreach($possible as $code)<a href="/visa/{{ $code }}" class="inline-block mr-1 px-2 py-0.5 rounded-full bg-brand-500/10 text-brand-600 font-semibold">{{ $code }}</a>@endforeach</p>
    @endif
    @if($clash)
    <p class="mt-2 text-xs font-semibold text-red-600">⚠ {{ $nextCode }} को मिति मिलेन: अर्को कदममा {{ substr($nextDate, 0, 7) }}, योजनामा {{ $clash }}। “लक्ष्य सेट” थिचेर मिलाउनुहोस्।</p>
    @endif
    @foreach($gaps->filter() as $gap)
    <p class="mt-2 text-xs font-semibold text-red-600">⚠ {{ $gap[0] }} देखि {{ $gap[1] }} सम्म कुनै भिसा राखिएको छैन। म्याद थप चाहिन्छ कि जाँच्नुहोस्।</p>
    @endforeach
    @if($goal)<p class="mt-2 text-xs text-gray-400">लक्ष्य मिति तपाईंको योजना हो। कानुनी ग्यारेन्टी होइन; नीति र योग्यतामा भर पर्छ।</p>@endif
</section>
