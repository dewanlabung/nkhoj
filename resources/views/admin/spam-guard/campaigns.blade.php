@extends('layouts.admin')
@section('title', 'AI Spam Guard — Campaigns')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp

@section('content')
<h1 class="text-xl font-bold text-gray-900 dark:text-white mb-1">Campaigns</h1>
<p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Accounts posting the same text, image host or website, grouped so you can stop them all at once.</p>

@if(session('success'))<p class="bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-lg px-4 py-3 text-sm mb-4">{{ session('success') }}</p>@endif

<div class="{{ $card }} divide-y divide-gray-100 dark:divide-gray-700">
    @forelse($campaigns as $group)
    <div class="p-5 flex items-start justify-between gap-4 flex-wrap">
        <div class="min-w-0">
            <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-500 mb-1 inline-block">{{ $group->fingerprint_type === 'url' ? 'Website' : 'Repeated text' }}</span>
            <p class="font-semibold text-gray-900 dark:text-white">{{ $group->fingerprint_type === 'url' ? $group->fingerprint : 'Matching spam text' }}</p>
            <p class="text-sm text-gray-500 dark:text-gray-400 line-clamp-2 max-w-xl">{{ $group->sample }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $group->accounts }} account(s) · {{ $group->items }} item(s)</p>
        </div>
        <form method="POST" action="/admin/spam-guard/campaigns/mark-spammers" onsubmit="return confirm('Mark every account in this campaign as Spammer?')">
            @csrf
            <input type="hidden" name="fingerprint" value="{{ $group->fingerprint }}">
            <button class="px-4 py-2 border border-red-300 text-red-600 text-sm font-semibold rounded-lg">Mark All as Spammer</button>
        </form>
    </div>
    @empty
    <p class="text-sm text-gray-400 text-center py-16">No campaigns detected yet — they appear once the same text, image or website shows up across more than one spam item.</p>
    @endforelse
</div>
<div class="mt-4">{{ $campaigns->links() }}</div>
@endsection
