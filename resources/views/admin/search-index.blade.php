@extends('layouts.admin')
@section('title', 'Search Index')

@section('content')
<div class="max-w-6xl mx-auto">
    @if(session('success'))
    <div class="mb-5 px-4 py-2.5 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-sm rounded-xl">
        {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="mb-5 px-4 py-2.5 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-400 text-sm rounded-xl">
        {{ session('error') }}
    </div>
    @endif

    <h1 class="text-2xl font-black text-gray-900 dark:text-white mb-1">Search Index</h1>
    <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">Build the index that search uses.</p>

    @php
        $status = $build->status ?? 'idle';
        $pct = $build && $build->total > 0 ? min(100, round($build->indexed / $build->total * 100)) : ($status === 'complete' ? 100 : 0);
        $statusLabel = match($status) {
            'building' => 'Building',
            'complete' => 'Complete',
            'failed'   => 'Failed',
            'queued'   => 'Queued',
            default    => 'Idle',
        };
        $statusColor = match($status) {
            'building' => 'text-amber-500',
            'complete' => 'text-green-600',
            'failed'   => 'text-red-500',
            default    => 'text-gray-400',
        };
    @endphp

    {{-- KPI row --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 p-5">
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Status</p>
            <p class="text-2xl font-black {{ $statusColor }}">{{ $statusLabel }}</p>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 p-5">
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Total Items</p>
            <p class="text-2xl font-black text-gray-900 dark:text-white">{{ number_format($totalPosts) }}</p>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 p-5">
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Indexed Items</p>
            <p class="text-2xl font-black text-gray-900 dark:text-white">{{ number_format($indexedPosts) }}</p>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 p-5">
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Index Size</p>
            <p class="text-2xl font-black text-gray-900 dark:text-white">{{ $indexSizeMb }} MB</p>
        </div>
    </div>

    <div class="grid md:grid-cols-3 gap-6">
        <div class="md:col-span-2 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 p-5">
            <h2 class="font-bold text-gray-700 dark:text-gray-300 mb-3 text-sm uppercase tracking-wide">Index Progress</h2>
            <div class="flex items-center justify-between text-sm text-gray-500 dark:text-gray-400 mb-1.5">
                <span>Indexed up to item {{ number_format($build->indexed ?? 0) }} of {{ number_format($build->total ?? 0) }}</span>
                <span>{{ $pct }}%</span>
            </div>
            <div class="w-full h-2 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden mb-4">
                <div class="h-full bg-brand-500 rounded-full transition-all" style="width:{{ $pct }}%"></div>
            </div>
            <p class="text-xs text-gray-400 mb-5">
                Search keeps working while the index is being built — editing or publishing content updates it
                right away, and Rebuild only resyncs everything in the background.
            </p>

            <h3 class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">What is indexed</h3>
            <ul class="space-y-1.5">
                @foreach($types as $type)
                <li class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                    <svg class="w-4 h-4 text-green-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    {{ \App\Services\SearchIndexer::label($type) }}
                </li>
                @endforeach
            </ul>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 p-5">
            <h2 class="font-bold text-gray-900 dark:text-white mb-1.5 flex items-center gap-2 text-sm">
                <svg class="w-4 h-4 text-brand-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Rebuild the search index
            </h2>
            <p class="text-xs text-gray-500 dark:text-gray-400 mb-4">
                Rebuilding reads every item again and might take a while; search stays available while it runs.
            </p>
            <form method="POST" action="/admin/search-index/rebuild">
                @csrf
                <button type="submit"
                    @if($status === 'building' || $status === 'queued') disabled @endif
                    class="w-full px-4 py-2.5 bg-gray-900 dark:bg-gray-700 hover:bg-gray-800 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-semibold rounded-lg transition-colors">
                    {{ $status === 'building' ? 'Rebuilding…' : 'Rebuild' }}
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
