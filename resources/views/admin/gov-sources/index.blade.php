@extends('layouts.admin')
@section('title', 'Government sources')

@section('content')
@php
    use App\Domains\GovInfo\Models\InformationSource as Source;
    $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700';
    $field = 'rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent px-3 py-2 text-sm text-gray-900 dark:text-white dark:bg-gray-800';
    $button = 'px-3 py-2 rounded-lg border text-xs font-semibold';
@endphp
<div class="space-y-4">
    <div class="{{ $card }} px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-sm text-gray-600 dark:text-gray-300">
        <p>Notices are collected from switched-on RSS and Atom sources. Nothing is published.
            <span class="block text-xs {{ $lastRun && \Illuminate\Support\Carbon::parse($lastRun)->gt(now()->subMinutes(15)) ? 'text-gray-400' : 'text-amber-600' }}">{{ $lastRun ? 'Scheduler last ran ' . \Illuminate\Support\Carbon::parse($lastRun)->diffForHumans() . '.' : 'The scheduler has not run the collector yet.' }}</span></p>
        <a href="/admin/gov-sources/articles" class="px-4 py-2 rounded-lg border border-indigo-200 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300 font-semibold">Collected notices ({{ $collected }})</a>
    </div>

    <div class="grid grid-cols-3 gap-2 sm:gap-3">
        @foreach($stats as $label => $value)<div class="{{ $card }} p-3 sm:p-4"><p class="text-xs text-gray-500">{{ $label }}</p><p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $value }}</p></div>@endforeach
    </div>

    <form method="GET" class="flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ $q }}" placeholder="Search name" aria-label="Search name" class="{{ $field }} flex-1 min-w-0">
        <a href="/admin/gov-sources/create" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Add source</a>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 w-full">
            <select name="category" aria-label="Category" class="{{ $field }} w-full min-w-0 pr-8"><option value="">All categories</option>@foreach(Source::CATEGORIES as $key => $label)<option value="{{ $key }}" @selected(request('category') === $key)>{{ $label }}</option>@endforeach</select>
            <select name="adapter" aria-label="Type" class="{{ $field }} w-full min-w-0 pr-8"><option value="">All types</option>@foreach(Source::ADAPTERS as $key => $label)<option value="{{ $key }}" @selected(request('adapter') === $key)>{{ $label }}</option>@endforeach</select>
            <select name="status" aria-label="Status" class="{{ $field }} w-full min-w-0 pr-8"><option value="">Any status</option>@foreach(['on' => 'Switched on', 'off' => 'Switched off', 'failing' => 'Failing'] as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select>
            <button class="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">Filter</button>
        </div>
    </form>

    <ul class="{{ $card }} divide-y divide-gray-100 dark:divide-gray-700">
        @forelse($sources as $source)
        <li class="p-3 sm:p-4 flex flex-wrap items-center gap-3">
            <div class="flex-1 min-w-[12rem]">
                <p class="font-semibold text-gray-900 dark:text-white break-words">{{ $source->displayName() }}
                    <span class="ml-1 text-xs font-semibold px-2 py-0.5 rounded-full {{ $source->enabled ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">{{ $source->enabled ? 'On' : 'Off' }}</span>
                </p>
                <p class="text-xs text-gray-500 break-words">{{ $source->name_ko }}</p>
                <p class="text-xs text-gray-500 mt-1">{{ Source::CATEGORIES[$source->category] ?? $source->category }} · {{ Source::ADAPTERS[$source->adapter] ?? $source->adapter }} · {{ Source::MODES[$source->publishing_mode] ?? $source->publishing_mode }} · priority {{ $source->priority }}</p>
                <p class="text-xs break-all {{ $source->endpoint_url ? 'text-gray-400' : 'text-amber-600' }}">{{ $source->endpoint_url ?: ($source->adapter === 'manual' ? $source->source_url : 'No collection address yet') }}</p>
                <p class="text-xs text-gray-400 break-words">
                    @if($source->verification_status === 'verified')<span class="text-green-600">Verified</span> · @endif
                    @if($source->last_error)<span class="text-red-600">Error: {{ \Illuminate\Support\Str::limit($source->last_error, 120) }}</span>
                    @elseif($source->last_success_at)Last collected {{ $source->last_success_at->diffForHumans() }}
                    @else Never collected @endif
                </p>
            </div>
            <div class="flex flex-wrap gap-1">
                @if(\App\Domains\GovInfo\Services\Collector::supports($source))
                <form method="POST" action="/admin/gov-sources/{{ $source->id }}/test">@csrf
                    <button class="{{ $button }} border-indigo-200 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300">Test</button>
                </form>
                @if($source->enabled)
                <form method="POST" action="/admin/gov-sources/{{ $source->id }}/collect">@csrf
                    <button class="{{ $button }} border-indigo-200 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300">Collect now</button>
                </form>
                @endif
                @endif
                <form method="POST" action="/admin/gov-sources/{{ $source->id }}/toggle">@csrf
                    <button class="{{ $button }} border-gray-200 dark:border-gray-600 text-gray-700 dark:text-gray-200">{{ $source->enabled ? 'Switch off' : 'Switch on' }}</button>
                </form>
                <a href="/admin/gov-sources/{{ $source->id }}/edit" class="{{ $button }} border-gray-200 dark:border-gray-600 text-gray-700 dark:text-gray-200">Edit</a>
                <form method="POST" action="/admin/gov-sources/{{ $source->id }}" data-confirm="Delete {{ $source->displayName() }}?" onsubmit="return confirm(this.dataset.confirm)">@csrf @method('DELETE')
                    <button class="{{ $button }} border-red-200 dark:border-red-800 text-red-600">Delete</button>
                </form>
            </div>
        </li>
        @empty
        <li class="p-8 text-center text-gray-400 text-sm">No sources match.</li>
        @endforelse
    </ul>
    <div>{{ $sources->links() }}</div>

    <details class="{{ $card }} p-4 text-sm text-gray-600 dark:text-gray-300">
        <summary class="font-bold text-gray-900 dark:text-white cursor-pointer">Recent changes</summary>
        <ul class="mt-2 space-y-1">
            @forelse($activity as $log)
            <li class="break-words">{{ $log->user?->name ?? 'Someone' }} {{ $log->action }} <strong>{{ $log->source_name }}</strong>@if($log->changes) ({{ implode(', ', array_keys($log->changes)) }})@endif <span class="text-xs text-gray-400">{{ $log->created_at?->diffForHumans() }}</span></li>
            @empty
            <li class="text-gray-400">No changes yet.</li>
            @endforelse
        </ul>
    </details>
</div>
@endsection
