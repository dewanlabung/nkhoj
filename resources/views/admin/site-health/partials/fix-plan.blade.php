{{-- Fix plan: what one click can fix now, what needs a reviewed upgrade, what needs a person. --}}
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
    <div class="flex items-start justify-between flex-wrap gap-3 mb-4">
        <div>
            <h2 class="font-bold text-gray-900 dark:text-white">Fix plan</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Every change saves a snapshot first (composer.lock, settings, a database backup) and is undone if the health check fails afterwards.</p>
        </div>
        <form method="POST" action="/admin/site-health/fix-all-safe" onsubmit="return confirm('Apply every safe fix now? Settings and caches change right away. Safe package updates go to GitHub as a tested pull request.')">
            @csrf
            <button type="submit" class="text-sm px-3 py-2 rounded-lg bg-green-600 text-white hover:bg-green-700">Fix all safe</button>
        </form>
    </div>

    <div class="grid grid-cols-3 gap-3 mb-5">
        <div class="rounded-lg bg-green-50 dark:bg-green-900/20 p-3">
            <p class="text-xs text-green-700 dark:text-green-400 font-semibold">Safe</p>
            <p class="text-xl font-bold text-gray-900 dark:text-white">{{ $plan['counts']['safe'] }}</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">One click. Patch and minor updates, settings, caches.</p>
        </div>
        <div class="rounded-lg bg-blue-50 dark:bg-blue-900/20 p-3">
            <p class="text-xs text-blue-700 dark:text-blue-400 font-semibold">Review</p>
            <p class="text-xl font-bold text-gray-900 dark:text-white">{{ $plan['counts']['review'] }}</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">New major versions. Tested on a branch, you approve the pull request.</p>
        </div>
        <div class="rounded-lg bg-gray-50 dark:bg-gray-700/40 p-3">
            <p class="text-xs text-gray-700 dark:text-gray-300 font-semibold">Manual</p>
            <p class="text-xl font-bold text-gray-900 dark:text-white">{{ $plan['counts']['manual'] }}</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">Needs a code, server or .env change. Follow the guide.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div>
            <p class="text-xs font-semibold text-gray-600 dark:text-gray-300 mb-2">Safe fixes on this server</p>
            <div class="space-y-2">
                @foreach($plan['live'] as $live)
                <form method="POST" action="/admin/site-health/fix" class="flex items-center justify-between gap-3 text-sm">
                    @csrf
                    <input type="hidden" name="fix" value="{{ $live['key'] }}">
                    <span><span class="text-gray-800 dark:text-gray-200">{{ $live['title'] }}</span> <span class="block text-xs text-gray-400">{{ $live['why'] }}</span></span>
                    <button type="submit" class="shrink-0 text-xs px-2 py-1 rounded-md border border-gray-200 dark:border-gray-600 text-brand-600 dark:text-brand-400 hover:bg-gray-50 dark:hover:bg-gray-700">Fix</button>
                </form>
                @endforeach
                <form method="POST" action="/admin/site-health/fix" class="flex items-center justify-between gap-3 text-sm">
                    @csrf
                    <input type="hidden" name="fix" value="clear_caches">
                    <span><span class="text-gray-800 dark:text-gray-200">{{ \App\Services\SiteHealth\FixPlanner::LIVE_FIXES['clear_caches'] }}</span> <span class="block text-xs text-gray-400">Application, view, config and route caches, rebuilt the way Deploy does.</span></span>
                    <button type="submit" class="shrink-0 text-xs px-2 py-1 rounded-md border border-gray-200 dark:border-gray-600 text-brand-600 dark:text-brand-400 hover:bg-gray-50 dark:hover:bg-gray-700">Run</button>
                </form>
                @foreach($plan['safe_packages'] as $ecosystem => $packages)
                <p class="text-xs text-gray-500 dark:text-gray-400">Safe {{ $ecosystem }} updates in "Fix all safe": <span class="font-mono">{{ implode(', ', $packages) }}</span>{{ $githubReady ? '' : ' (connect GitHub below to include them)' }}</p>
                @endforeach
            </div>
        </div>

        <div>
            <p class="text-xs font-semibold text-gray-600 dark:text-gray-300 mb-2">Manual items</p>
            @if(empty($plan['manual']))
                <p class="text-sm text-gray-400">Nothing needs a manual change.</p>
            @else
            <div class="space-y-2">
                @foreach($plan['manual'] as $item)
                <details class="text-sm">
                    <summary class="cursor-pointer text-gray-800 dark:text-gray-200">{{ $item['title'] }}</summary>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ $item['steps'] }}</p>
                </details>
                @endforeach
            </div>
            @endif
        </div>
    </div>
</div>
