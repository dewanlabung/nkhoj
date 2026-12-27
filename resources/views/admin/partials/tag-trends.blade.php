{{-- Trending analytics shared by the Tags and Hashtags screens. Needs $report (TagAnalytics::report) and $base. --}}
@php
    $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700';
    $change = function (int $now, int $before) {
        if ($now === $before) return ['No change', 'text-gray-500'];
        if ($before === 0) return ['▲ New', 'text-green-700 dark:text-green-400'];
        $percent = (int) round(100 * ($now - $before) / $before);

        return [($percent > 0 ? '▲ ' : '▼ ') . abs($percent) . '%', $percent > 0 ? 'text-green-700 dark:text-green-400' : 'text-red-700 dark:text-red-400'];
    };
    $peak = max(1, max($report['daily']));
    $first = array_key_first($report['daily']);
    $last = array_key_last($report['daily']);
@endphp
<section aria-label="Trending" class="space-y-3 min-w-0">
    <div class="flex items-center gap-3">
        <h2 class="font-bold text-gray-900 dark:text-white">Trending</h2>
        <div class="ml-auto flex rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden text-xs font-semibold">
            @foreach([7 => '7 days', 30 => '30 days'] as $value => $label)
            <a href="{{ $base }}?days={{ $value }}" class="px-3 py-1.5 {{ $report['days'] === $value ? 'bg-indigo-600 text-white' : 'text-gray-600 dark:text-gray-300' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-3 gap-2 sm:gap-3">
        @foreach(['Times used' => ['uses', 'uses_before'], 'Tags in use' => ['active', 'active_before'], 'New follows' => ['follows', 'follows_before']] as $label => [$key, $previous])
        @php [$text, $colour] = $change($report[$key], $report[$previous]); @endphp
        <div class="{{ $card }} p-3 sm:p-4 min-w-0">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ number_format($report[$key]) }}</p>
            <p class="text-xs {{ $colour }}" title="Compared with the {{ $report['days'] }} days before">{{ $text }}</p>
        </div>
        @endforeach
    </div>

    <div class="grid lg:grid-cols-2 gap-3">
        <div class="{{ $card }} p-4 min-w-0">
            <p class="text-sm font-semibold text-gray-900 dark:text-white mb-3">Uses per day <span class="font-normal text-xs text-gray-400">· highest {{ max($report['daily']) }}</span></p>
            <div class="flex items-end h-28 border-b border-gray-200 dark:border-gray-700" style="gap:2px">
                @foreach($report['daily'] as $day => $total)
                <div class="group relative flex-1 h-full flex items-end" tabindex="0" aria-label="{{ $day }}: {{ $total }}">
                    <div class="w-full rounded-t bg-indigo-500 group-hover:bg-indigo-700" style="height:{{ $total ? max(3, round(100 * $total / $peak)) : 0 }}%"></div>
                    <span class="pointer-events-none absolute z-10 bottom-full mb-1 hidden group-hover:block group-focus:block whitespace-nowrap rounded bg-gray-900 text-white text-xs px-2 py-1 {{ $loop->index < $loop->count / 2 ? 'left-0' : 'right-0' }}">{{ $day }}: {{ $total }}</span>
                </div>
                @endforeach
            </div>
            <div class="flex justify-between text-xs text-gray-400 mt-1"><span>{{ $first }}</span><span>{{ $last }}</span></div>
        </div>

        <div class="{{ $card }} p-4 min-w-0">
            <p class="text-sm font-semibold text-gray-900 dark:text-white mb-2">Top tags</p>
            @forelse($report['top'] as $row)
            @php [$text, $colour] = $change($row['now'], $row['before']); @endphp
            <div class="mb-2 text-sm">
                <div class="flex items-center gap-2">
                    <a href="/hashtags/{{ $row['tag']->slug }}" target="_blank" class="truncate text-gray-800 dark:text-gray-100 hover:underline">#{{ $row['tag']->name }}</a>
                    <span class="ml-auto text-xs {{ $colour }} whitespace-nowrap">{{ $text }}</span>
                    <span class="w-8 text-right text-xs text-gray-500">{{ $row['now'] }}</span>
                </div>
                <div class="h-1.5 rounded-full bg-gray-100 dark:bg-gray-700"><div class="h-full rounded-full bg-indigo-500" style="width:{{ (int) (100 * $row['now'] / $report['top']->max('now')) }}%"></div></div>
            </div>
            @empty
            <p class="text-sm text-gray-400">No tag was used in these {{ $report['days'] }} days.</p>
            @endforelse
        </div>
    </div>
</section>
