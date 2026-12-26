@extends('layouts.admin')
@section('title', 'AI Spam Guard')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp

@section('content')
<div class="flex items-start justify-between gap-3 mb-1 flex-wrap">
    <div>
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">AI Spam Guard <span class="text-xs font-semibold text-gray-400 align-middle">v1.0</span></h1>
        <p class="text-sm text-gray-500 dark:text-gray-400">AI checks new content for spam and learns from your team's decisions. It acts through Spam Control.</p>
    </div>
    <form method="POST" action="/admin/spam-guard/check-now">
        @csrf
        <button class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg">▷ Check Queue Now</button>
    </form>
</div>

@if(session('success'))<p class="bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-lg px-4 py-3 text-sm my-4">{{ session('success') }}</p>@endif
@if(session('error'))<p class="bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-400 rounded-lg px-4 py-3 text-sm my-4">{{ session('error') }}</p>@endif

@if(!$provider || !($providerConfig['has_key'] ?? false))
<div class="bg-amber-50 dark:bg-amber-900/20 text-amber-700 dark:text-amber-400 rounded-xl px-4 py-3 text-sm my-4">
    No AI provider is configured yet. Add an API key in <a href="/admin/spam-guard/settings" class="underline font-semibold">Settings</a> to start checking content.
</div>
@endif

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 my-5">
    <div class="{{ $card }} p-4">
        <p class="text-xs text-gray-400 mb-1">Checked Today</p>
        <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $stats['checked_today'] }}</p>
    </div>
    <div class="{{ $card }} p-4">
        <p class="text-xs text-gray-400 mb-1">Caught in 30 Days</p>
        <p class="text-2xl font-bold text-red-500">{{ $stats['caught_30_days'] }}</p>
    </div>
    <div class="{{ $card }} p-4">
        <p class="text-xs text-gray-400 mb-1">Undone by Your Team</p>
        <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $stats['undone_by_team'] }}</p>
    </div>
    <div class="{{ $card }} p-4">
        <p class="text-xs text-gray-400 mb-1">AI Checks Today</p>
        <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $stats['ai_checks_today'] }} <span class="text-sm font-normal text-gray-400">/ {{ $settings['checks_per_day'] ?: '∞' }}</span></p>
    </div>
</div>

<div class="{{ $card }} p-5 mb-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-1">Queue & Usage</h2>
    <p class="text-xs text-gray-500 dark:text-gray-400 mb-4">New content is checked every time cron runs. Your provider bills you for the tokens used.</p>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
        <div>
            <p class="text-xs text-gray-400">Provider</p>
            <p class="font-semibold text-gray-800 dark:text-white">{{ $provider ? \App\Services\SpamGuard\AiProviderClient::PROVIDERS[$provider] : 'Not set' }}</p>
            <p class="text-xs text-gray-400">{{ $providerConfig['model'] ?? '' }}</p>
        </div>
        <div>
            <p class="text-xs text-gray-400">Waiting to be Checked</p>
            <p class="font-semibold text-gray-800 dark:text-white">{{ $stats['waiting'] }}</p>
        </div>
        <div>
            <p class="text-xs text-gray-400">Tokens Today</p>
            <p class="font-semibold text-gray-800 dark:text-white">{{ number_format($stats['tokens_today']) }}</p>
        </div>
        <div>
            <p class="text-xs text-gray-400">This Month</p>
            <p class="font-semibold text-gray-800 dark:text-white">{{ $stats['checks_this_month'] }} checks</p>
            <p class="text-xs text-gray-400">{{ number_format($stats['tokens_this_month']) }} tokens</p>
        </div>
    </div>
</div>

<div class="{{ $card }} p-5 mb-5">
    <div class="flex items-center justify-between gap-3 flex-wrap">
        <div>
            <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-1">Scan Existing Content</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">Check posts and comments published before AI Spam Guard was installed.</p>
        </div>
        <form method="POST" action="/admin/spam-guard/scan-existing" class="flex items-center gap-2">
            @csrf
            <select name="window" class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
                <option value="30">Last 30 days</option>
                <option value="90">Last 90 days</option>
                <option value="all">Everything</option>
            </select>
            <button class="px-4 py-2 border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200 rounded-lg">Scan Existing Content</button>
        </form>
    </div>
</div>

<div class="{{ $card }} p-5">
    <div class="flex items-center justify-between mb-3">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">Recently Caught</h2>
        <a href="/admin/spam-guard/checks" class="text-xs font-semibold text-brand-600 hover:underline">All Checks</a>
    </div>
    @forelse($recent as $check)
    <div class="py-3 border-b border-gray-50 dark:border-gray-700 last:border-0">
        <div class="flex items-center justify-between gap-2 mb-1">
            <span class="text-xs font-semibold px-2 py-0.5 rounded-full
                {{ $check->verdict === 'spam' ? 'bg-red-50 dark:bg-red-900/20 text-red-600' : ($check->verdict === 'suspicious' ? 'bg-amber-50 dark:bg-amber-900/20 text-amber-600' : 'bg-green-50 dark:bg-green-900/20 text-green-600') }}">
                {{ $check->verdictLabel() }} · {{ $check->confidence }}% sure
            </span>
            <span class="text-xs text-gray-400">{{ $check->checked_at?->diffForHumans() }}</span>
        </div>
        <p class="text-sm text-gray-700 dark:text-gray-200 line-clamp-2">{{ $check->content_snippet }}</p>
        <p class="text-xs text-gray-400 mt-1">{{ $check->author->name ?? 'Unknown' }} · {{ $check->contentTypeLabel() }}</p>
    </div>
    @empty
    <p class="text-sm text-gray-400 py-6 text-center">Nothing checked yet.</p>
    @endforelse
</div>
@endsection
