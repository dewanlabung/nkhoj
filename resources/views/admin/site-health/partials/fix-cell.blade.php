{{-- One row's label and action. $fix comes from FixPlanner: tier, why, ecosystem, packages, links. --}}
@php
$tierStyles = [
    'safe'   => 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
    'review' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
    'manual' => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
];
$tierNames = ['safe' => 'Safe', 'review' => 'Review', 'manual' => 'Manual'];
@endphp
<div class="flex items-center gap-2 justify-end">
    <span title="{{ $fix['why'] }}" class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $tierStyles[$fix['tier']] }}">{{ $tierNames[$fix['tier']] }}</span>
    @if($fix['tier'] !== 'manual')
        <form method="POST" action="/admin/site-health/upgrade" onsubmit="return confirm({{ \Illuminate\Support\Js::from(($fix['tier'] === 'safe' ? 'Update ' : 'Start a reviewed upgrade of ').implode(', ', $fix['packages']).' on GitHub? It is tested and opened as a pull request. Nothing changes on the site until you merge it.') }})">
            @csrf
            <input type="hidden" name="tier" value="{{ $fix['tier'] }}">
            <input type="hidden" name="ecosystem" value="{{ $fix['ecosystem'] }}">
            @foreach($fix['packages'] as $p)<input type="hidden" name="packages[]" value="{{ $p }}">@endforeach
            <button type="submit" @disabled(!$githubReady) title="{{ $githubReady ? '' : 'Connect GitHub under Upgrade runs first' }}" class="text-xs px-2 py-1 rounded-md border border-gray-200 dark:border-gray-600 text-brand-600 dark:text-brand-400 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-40 disabled:cursor-not-allowed">Fix</button>
        </form>
    @endif
    <details class="relative">
        <summary class="text-xs text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 cursor-pointer list-none">Guide</summary>
        <div class="absolute right-0 z-10 mt-1 w-72 p-3 rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 shadow-lg text-xs text-left text-gray-600 dark:text-gray-300 space-y-1.5">
            <p>{{ $fix['why'] }}</p>
            @if($fix['packages'])<p class="font-mono text-gray-500">{{ implode(' ', $fix['packages']) }}</p>@endif
            @foreach($fix['links'] as $link)
                <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer" class="block text-brand-600 dark:text-brand-400 hover:underline">{{ $link['label'] }} ↗</a>
            @endforeach
            @if(is_string($fix['advisory_link'] ?? null) && str_starts_with($fix['advisory_link'], 'https://'))
                <a href="{{ $fix['advisory_link'] }}" target="_blank" rel="noopener noreferrer" class="block text-brand-600 dark:text-brand-400 hover:underline">Advisory ↗</a>
            @endif
        </div>
    </details>
</div>
