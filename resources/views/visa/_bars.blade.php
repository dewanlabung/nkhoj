<ul class="mt-1 space-y-2">
    @foreach(collect($bars)->sortBy(fn ($b) => ($b['measure'] ?? '') === 'time' ? 101 : $b['percent']) as $bar)
    @php
        $time = ($bar['measure'] ?? '') === 'time';
        [$fill, $word, $ink] = match (true) {
            $time || !$bar['need'] => ['bg-brand-500', '', ''],
            $bar['have'] === '—' => ['bg-gray-400', 'भरिएको छैन', 'text-gray-500'],
            $bar['percent'] >= 100 => ['bg-green-600', 'पूरा', 'text-green-700 dark:text-green-400'],
            $bar['percent'] >= 60 => ['bg-amber-500', 'बाँकी', 'text-amber-700 dark:text-amber-400'],
            default => ['bg-red-500', 'कमजोर', 'text-red-600 dark:text-red-400'],
        };
    @endphp
    <li>
        <div class="flex justify-between gap-2 text-xs text-gray-700 dark:text-gray-200">
            <span class="min-w-0">@if($word)<span class="font-semibold {{ $ink }}">{{ $word }}</span> · @endif{{ $bar['label'] }} @if($bar['source'] === 'mine' && $bar['need'])<span class="text-gray-400">(मेरो लक्ष्य)</span>@elseif($bar['source'] === 'rule')<span class="text-gray-400">(नियम)</span>@endif</span>
            <span class="text-right"><strong>{{ $bar['have'] }}</strong>@if($bar['need']) / {{ $bar['need'] }}@endif</span>
        </div>
        <div class="h-2.5 rounded bg-gray-200 dark:bg-gray-700 overflow-hidden" role="progressbar" aria-label="{{ $bar['label'] }}" aria-valuenow="{{ $bar['percent'] }}" aria-valuemin="0" aria-valuemax="100"><div class="h-full rounded {{ $fill }}" style="width:{{ $bar['percent'] }}%"></div></div>
    </li>
    @endforeach
</ul>
