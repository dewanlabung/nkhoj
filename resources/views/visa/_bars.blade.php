<ul class="mt-1 space-y-2">
    @foreach($bars as $bar)
    <li>
        <div class="flex justify-between gap-2 text-xs text-gray-700 dark:text-gray-200">
            <span class="min-w-0">{{ $bar['label'] }} @if($bar['source'] === 'mine' && $bar['need'])<span class="text-gray-400">(मेरो लक्ष्य)</span>@elseif($bar['source'] === 'rule')<span class="text-gray-400">(नियम)</span>@endif</span>
            <span class="text-right"><strong>{{ $bar['have'] }}</strong>@if($bar['need']) / {{ $bar['need'] }}@endif</span>
        </div>
        <div class="h-2.5 rounded bg-gray-200 dark:bg-gray-700 overflow-hidden" role="progressbar" aria-label="{{ $bar['label'] }}" aria-valuenow="{{ $bar['percent'] }}" aria-valuemin="0" aria-valuemax="100"><div class="h-full rounded {{ $bar['percent'] >= 100 ? 'bg-green-600' : 'bg-brand-500' }}" style="width:{{ $bar['percent'] }}%"></div></div>
    </li>
    @endforeach
</ul>
