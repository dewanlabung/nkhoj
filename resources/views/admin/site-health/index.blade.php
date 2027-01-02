@extends('layouts.admin')
@section('title', 'Site Health')

@php
$riskColors = [
    'critical' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
    'high'     => 'bg-orange-100 text-orange-700 dark:bg-orange-900/30 dark:text-orange-400',
    'medium'   => 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-400',
    'clean'    => 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
];
$risk = $latest?->riskLevel() ?? 'clean';
$dependencies = $latest?->findings['dependencies'] ?? ['advisories' => [], 'outdated' => [], 'stale' => true];
$defensive = $latest?->findings['defensive'] ?? null;
$malware = $latest?->findings['malware'] ?? [];
$database = $latest?->findings['database'] ?? null;
$server = $latest?->findings['server'] ?? null;
@endphp

@section('content')
<div class="space-y-6">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">Site Health</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Dependencies, the defensive/attack surface, uploads and the database — online or offline</p>
        </div>
        <div class="flex items-center gap-2">
            <form method="POST" action="/admin/site-health/run">
                @csrf
                <input type="hidden" name="mode" value="offline">
                <button type="submit" class="text-sm px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">Scan offline</button>
            </form>
            <form method="POST" action="/admin/site-health/run">
                @csrf
                <input type="hidden" name="mode" value="online">
                <button type="submit" class="text-sm px-3 py-2 rounded-lg bg-brand-600 text-white hover:bg-brand-700">Scan online</button>
            </form>
        </div>
    </div>

    @if(session('success'))
    <div class="px-4 py-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 text-green-700 dark:text-green-300 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="px-4 py-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-300 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    @if(!$latest)
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-6 text-sm text-gray-500 dark:text-gray-400">
        No scan has run yet. "Scan offline" checks the server/database/uploads only; "Scan online" also fetches live advisories from packagist.org and the npm registry.
    </div>
    @else

    {{-- Overview --}}
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
            <p class="text-xs text-gray-400 mb-1">Overall risk</p>
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-sm font-semibold {{ $riskColors[$risk] }}">{{ strtoupper($risk) }}</span>
            <p class="text-xs text-gray-400 mt-2">Last scan: {{ $latest->created_at->diffForHumans() }} ({{ $latest->mode }}{{ $dependencies['stale'] ?? false ? ', cached' : '' }})</p>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
            <p class="text-xs text-gray-400 mb-1">Vulnerabilities</p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ count($dependencies['advisories']) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $latest->critical_count }} critical, {{ $latest->high_count }} high</p>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
            <p class="text-xs text-gray-400 mb-1">Outdated packages</p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $latest->outdated_count }}</p>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
            <p class="text-xs text-gray-400 mb-1">Upload/code scan</p>
            <p class="text-2xl font-bold {{ count($malware) ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">{{ count($malware) ? count($malware) . ' flagged' : 'Clean' }}</p>
        </div>
    </div>

    @if($latest->ai_summary)
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
        <h2 class="font-bold text-gray-900 dark:text-white mb-2 flex items-center gap-2">
            <svg class="w-5 h-5 text-brand-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3l2 6 6 2-6 2-2 8-2-8-6-2 6-2z"/></svg>
            AI summary
        </h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 whitespace-pre-line">{{ $latest->ai_summary }}</p>
    </div>
    @endif

    @include('admin.site-health.partials.fix-plan')

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        {{-- Vulnerabilities --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
            <h2 class="font-bold text-gray-900 dark:text-white mb-4">Vulnerabilities</h2>
            @if(empty($plan['advisories']))
                <p class="text-sm text-gray-400">None found in the last scan.</p>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs text-gray-400 border-b border-gray-100 dark:border-gray-700">
                        <th class="pb-2 font-semibold">Package</th><th class="pb-2 font-semibold">Severity</th><th class="pb-2 font-semibold">Issue</th><th class="pb-2 font-semibold text-right">Fix</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                        @foreach($plan['advisories'] as $a)
                        <tr>
                            <td class="py-2 font-mono text-xs text-gray-700 dark:text-gray-300">{{ $a['package'] }}</td>
                            <td class="py-2"><span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $riskColors[$a['severity']] ?? $riskColors['medium'] }}">{{ $a['severity'] }}</span></td>
                            <td class="py-2 text-xs text-gray-500 dark:text-gray-400">{{ Str::limit($a['title'], 70) }}</td>
                            <td class="py-2">@include('admin.site-health.partials.fix-cell', ['fix' => $a['fix']])</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>

        {{-- Outdated --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
            <h2 class="font-bold text-gray-900 dark:text-white mb-4">Outdated packages</h2>
            @if(empty($plan['outdated']))
                <p class="text-sm text-gray-400">Everything is up to date.</p>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs text-gray-400 border-b border-gray-100 dark:border-gray-700">
                        <th class="pb-2 font-semibold">Package</th><th class="pb-2 font-semibold">Current</th><th class="pb-2 font-semibold">Latest</th><th class="pb-2 font-semibold text-right">Fix</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                        @foreach($plan['outdated'] as $o)
                        <tr>
                            <td class="py-2 font-mono text-xs text-gray-700 dark:text-gray-300">{{ $o['package'] }} <span class="text-gray-400">({{ $o['ecosystem'] }})</span></td>
                            <td class="py-2 text-xs text-gray-500">{{ $o['current'] }}</td>
                            <td class="py-2 text-xs {{ $o['kind'] === 'semver-safe-update' ? 'text-green-600 dark:text-green-400' : 'text-orange-600 dark:text-orange-400' }}">{{ $o['latest'] }}</td>
                            <td class="py-2">@include('admin.site-health.partials.fix-cell', ['fix' => $o['fix']])</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>

        {{-- Defensive status (Wordfence-style) --}}
        @if($defensive)
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
            <h2 class="font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
                <svg class="w-5 h-5 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/></svg>
                Defensive status
            </h2>
            <dl class="grid grid-cols-2 gap-y-2 text-sm">
                <dt class="text-gray-400">Banned IPs</dt><dd class="text-gray-800 dark:text-gray-200">{{ $defensive['banned_ips'] }}</dd>
                <dt class="text-gray-400">Failed logins (24h)</dt><dd class="text-gray-800 dark:text-gray-200">{{ $defensive['failed_logins_24h'] }}</dd>
                <dt class="text-gray-400">Failed logins (7d)</dt><dd class="text-gray-800 dark:text-gray-200">{{ $defensive['failed_logins_7d'] }}</dd>
                <dt class="text-gray-400">Security headers</dt><dd>{{ $defensive['security_headers_on'] ? 'On' : 'Off' }}</dd>
                <dt class="text-gray-400">Suspected / spammer accounts</dt><dd class="text-gray-800 dark:text-gray-200">{{ $defensive['suspected_accounts'] }} / {{ $defensive['spammer_accounts'] }}</dd>
                <dt class="text-gray-400">AI Spam Guard checks today</dt><dd class="text-gray-800 dark:text-gray-200">{{ $defensive['spam_guard']['checked_today'] ?? 0 }}</dd>
            </dl>
            <a href="/admin/security/analysis" class="text-xs text-brand-600 dark:text-brand-400 hover:underline mt-3 inline-block">Full security analysis →</a>
        </div>
        @endif

        {{-- Database health --}}
        @if($database && ($database['supported'] ?? false))
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
            <h2 class="font-bold text-gray-900 dark:text-white mb-4">Database health</h2>
            <p class="text-xs text-gray-400 mb-3">{{ $database['table_count'] }} tables, {{ number_format($database['total_bytes'] / 1048576, 1) }} MB</p>

            @if(count($database['optimize_candidates']))
            <p class="text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Optimize candidates</p>
            <div class="space-y-1.5 mb-3">
                @foreach($database['optimize_candidates'] as $t)
                <form method="POST" action="/admin/site-health/optimize-table" class="flex items-center justify-between text-xs">
                    @csrf
                    <span class="font-mono text-gray-600 dark:text-gray-300">{{ $t['table'] }} <span class="text-gray-400">({{ number_format($t['free_bytes'] / 1048576, 1) }} MB free)</span></span>
                    <input type="hidden" name="table" value="{{ $t['table'] }}">
                    <button type="submit" class="text-brand-600 dark:text-brand-400 hover:underline">Optimize</button>
                </form>
                @endforeach
            </div>
            @endif

            @if(count($database['tables_without_index']))
            <p class="text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Tables with no index at all</p>
            <p class="text-xs text-gray-500 font-mono">{{ implode(', ', $database['tables_without_index']) }}</p>
            @endif

            @if(!count($database['optimize_candidates']) && !count($database['tables_without_index']))
            <p class="text-sm text-gray-400">No issues found.</p>
            @endif
        </div>
        @endif

        {{-- Server / runtime --}}
        @if($server)
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
            <h2 class="font-bold text-gray-900 dark:text-white mb-4">Server &amp; runtime</h2>
            <dl class="grid grid-cols-2 gap-y-2 text-sm">
                <dt class="text-gray-400">PHP version</dt>
                <dd class="{{ $server['php_satisfies'] === false ? 'text-red-600 dark:text-red-400 font-semibold' : 'text-gray-800 dark:text-gray-200' }}">
                    {{ $server['php_version'] }} (needs {{ $server['required_php'] }})
                </dd>
                <dt class="text-gray-400">Debug mode</dt>
                <dd class="{{ $server['debug_mode_on'] ? 'text-red-600 dark:text-red-400 font-semibold' : 'text-gray-800 dark:text-gray-200' }}">{{ $server['debug_mode_on'] ? 'ON — turn off in production' : 'Off' }}</dd>
                <dt class="text-gray-400">App environment</dt><dd class="text-gray-800 dark:text-gray-200">{{ $server['app_env'] }}</dd>
                <dt class="text-gray-400">Missing extensions</dt>
                <dd class="{{ count($server['missing_extensions']) ? 'text-red-600 dark:text-red-400' : 'text-gray-800 dark:text-gray-200' }}">{{ count($server['missing_extensions']) ? implode(', ', $server['missing_extensions']) : 'None' }}</dd>
            </dl>
        </div>
        @endif
    </div>

    @if(count($malware))
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-red-200 dark:border-red-700 shadow-sm p-6">
        <h2 class="font-bold text-red-700 dark:text-red-400 mb-4">Upload &amp; code scan — review these</h2>
        <div class="space-y-2">
            @foreach($malware as $m)
            <div class="text-sm">
                <span class="font-mono text-xs text-gray-700 dark:text-gray-300">{{ $m['path'] }}</span>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $m['note'] }}</p>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    @endif

    @include('admin.site-health.partials.upgrades')

    {{-- History --}}
    @if($history->isNotEmpty())
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
        <h2 class="font-bold text-gray-900 dark:text-white mb-4">Scan history</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs text-gray-400 border-b border-gray-100 dark:border-gray-700">
                    <th class="pb-2 font-semibold">When</th><th class="pb-2 font-semibold">Mode</th><th class="pb-2 font-semibold">Critical</th><th class="pb-2 font-semibold">High</th><th class="pb-2 font-semibold">Medium</th><th class="pb-2 font-semibold">Outdated</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                    @foreach($history as $h)
                    <tr>
                        <td class="py-2 text-xs text-gray-500">{{ $h->created_at->diffForHumans() }}</td>
                        <td class="py-2 text-xs text-gray-500">{{ $h->mode }}</td>
                        <td class="py-2 text-xs {{ $h->critical_count ? 'text-red-600 dark:text-red-400 font-semibold' : 'text-gray-400' }}">{{ $h->critical_count }}</td>
                        <td class="py-2 text-xs {{ $h->high_count ? 'text-orange-600 dark:text-orange-400' : 'text-gray-400' }}">{{ $h->high_count }}</td>
                        <td class="py-2 text-xs text-gray-400">{{ $h->medium_count }}</td>
                        <td class="py-2 text-xs text-gray-400">{{ $h->outdated_count }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection
