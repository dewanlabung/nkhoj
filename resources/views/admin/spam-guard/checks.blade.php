@extends('layouts.admin')
@section('title', 'AI Spam Guard — Checks')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp

@section('content')
<div class="flex items-start justify-between gap-3 mb-4 flex-wrap">
    <h1 class="text-xl font-bold text-gray-900 dark:text-white">Checks</h1>
    <form method="POST" action="/admin/spam-guard/check-now">
        @csrf
        <button class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg">▷ Check Queue Now</button>
    </form>
</div>

@if(session('success'))<p class="bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-lg px-4 py-3 text-sm mb-4">{{ session('success') }}</p>@endif

<div class="flex gap-1 flex-wrap mb-5 text-sm font-medium">
    <a href="?filter=all" class="px-3 py-1.5 rounded-full {{ $filter === 'all' ? 'bg-gray-900 dark:bg-white text-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">All</a>
    <a href="?filter=spam" class="px-3 py-1.5 rounded-full {{ $filter === 'spam' ? 'bg-gray-900 dark:bg-white text-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">Spam {{ $counts['spam'] }}</a>
    <a href="?filter=suspicious" class="px-3 py-1.5 rounded-full {{ $filter === 'suspicious' ? 'bg-gray-900 dark:bg-white text-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">Suspicious {{ $counts['suspicious'] }}</a>
    <a href="?filter=clean" class="px-3 py-1.5 rounded-full {{ $filter === 'clean' ? 'bg-gray-900 dark:bg-white text-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">Clean {{ $counts['clean'] }}</a>
    <a href="?filter=waiting" class="px-3 py-1.5 rounded-full {{ $filter === 'waiting' ? 'bg-gray-900 dark:bg-white text-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">Waiting {{ $counts['waiting'] }}</a>
    <a href="?filter=failed" class="px-3 py-1.5 rounded-full {{ $filter === 'failed' ? 'bg-gray-900 dark:bg-white text-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">Failed {{ $counts['failed'] }}</a>
    <a href="?filter=skipped" class="px-3 py-1.5 rounded-full {{ $filter === 'skipped' ? 'bg-gray-900 dark:bg-white text-white dark:text-gray-900' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">Skipped {{ $counts['skipped'] }}</a>
</div>

<div class="{{ $card }} divide-y divide-gray-100 dark:divide-gray-700">
    @forelse($checks as $check)
    <div class="p-5">
        <div class="flex items-start justify-between gap-3 flex-wrap mb-2">
            <div class="flex items-center gap-2">
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-500">{{ $check->contentTypeLabel() }}</span>
                @if($check->status === 'waiting')
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-500">Waiting</span>
                @elseif($check->status === 'failed')
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-500">Failed: {{ $check->error }}</span>
                @elseif($check->status === 'skipped')
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-500">Skipped: {{ $check->error }}</span>
                @elseif($check->verdict)
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-full
                        {{ $check->verdict === 'spam' ? 'bg-red-50 dark:bg-red-900/20 text-red-600' : ($check->verdict === 'suspicious' ? 'bg-amber-50 dark:bg-amber-900/20 text-amber-600' : 'bg-green-50 dark:bg-green-900/20 text-green-600') }}">
                        {{ $check->verdictLabel() }} · {{ $check->confidence }}% sure
                    </span>
                @endif
            </div>
            <span class="text-xs text-gray-400">{{ $check->created_at->format('j M Y H:i') }}</span>
        </div>

        <p class="text-sm text-gray-800 dark:text-gray-100 whitespace-pre-line mb-2">{{ $check->content_snippet }}</p>

        <div class="flex items-center gap-2 text-xs text-gray-500 mb-2">
            <img src="{{ $check->author->avatar_url ?? 'https://ui-avatars.com/api/?name='.urlencode($check->author->name ?? '?').'&size=24&background=random' }}" class="w-5 h-5 rounded-full object-cover" alt="">
            <span class="font-semibold text-gray-700 dark:text-gray-200">{{ $check->author->name ?? 'Unknown' }}</span>
            <span>{{ $check->author?->spamStatusLabel() }}</span>
            @if($check->contentUrl())<a href="{{ $check->contentUrl() }}" class="text-brand-600 hover:underline" target="_blank">View</a>@endif
        </div>

        @if($check->reasoning)
        <div class="rounded-lg p-3 mb-2 text-xs
            {{ $check->verdict === 'spam' ? 'bg-red-50 dark:bg-red-900/10 text-red-700 dark:text-red-300' : ($check->verdict === 'suspicious' ? 'bg-amber-50 dark:bg-amber-900/10 text-amber-700 dark:text-amber-300' : 'bg-green-50 dark:bg-green-900/10 text-green-700 dark:text-green-300') }}">
            <span class="font-semibold">✨ AI verdict</span>
            <p class="mt-1">{{ $check->reasoning }}</p>
        </div>
        @endif

        <div class="flex items-center justify-between flex-wrap gap-2">
            <p class="text-xs text-gray-400">
                @if($check->ai_provider) AI · {{ $check->ai_model }} @else Known spam fingerprint @endif
                @if($check->behaviour_score !== null) · Behaviour score: {{ $check->behaviour_score }}/100 @endif
            </p>
            <div class="flex items-center gap-2">
                <span class="text-xs font-semibold text-gray-400">
                    @if($check->decision) {{ $check->decision === 'spam' ? 'Marked as Spam' : 'Marked Not Spam' }} by {{ $check->decidedBy->name ?? '—' }}
                    @elseif($check->action_taken === 'marked_spammer') Marked Spammer
                    @elseif($check->action_taken === 'marked_suspected') Marked Suspected
                    @elseif($check->action_taken === 'hidden') Hidden
                    @elseif($check->action_taken === 'monitor') Monitor Only
                    @else No action
                    @endif
                </span>
                @if(!$check->decision && $check->status === 'done')
                    @if(in_array($check->verdict, ['spam', 'suspicious']))
                    <form method="POST" action="/admin/spam-guard/checks/{{ $check->id }}/not-spam" class="inline">@csrf<button class="text-xs font-semibold border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-1">Not Spam</button></form>
                    @endif
                    @if(in_array($check->verdict, ['clean', 'suspicious']))
                    <form method="POST" action="/admin/spam-guard/checks/{{ $check->id }}/mark-spam" class="inline">@csrf<button class="text-xs font-semibold border border-red-300 text-red-600 rounded-lg px-3 py-1">Mark as Spam</button></form>
                    @endif
                @endif
            </div>
        </div>
    </div>
    @empty
    <p class="text-sm text-gray-400 text-center py-16">No checks yet.</p>
    @endforelse
</div>
<div class="mt-4">{{ $checks->links() }}</div>
@endsection
