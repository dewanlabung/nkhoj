@extends('layouts.admin')
@section('title', 'Spam Control')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp

@section('content')
<h1 class="text-xl font-bold text-gray-900 dark:text-white mb-1">Spam Control</h1>
<p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Accounts flagged by your team or by AI Spam Guard. Marking a Spammer applies the mode chosen in AI Spam Guard's Settings.</p>

@if(session('success'))<p class="bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-lg px-4 py-3 text-sm mb-4">{{ session('success') }}</p>@endif

<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-5">
    <div class="{{ $card }} p-4">
        <p class="text-xs text-gray-400 mb-1">Suspected</p>
        <p class="text-2xl font-bold text-amber-500">{{ $counts['suspected'] }}</p>
    </div>
    <div class="{{ $card }} p-4">
        <p class="text-xs text-gray-400 mb-1">Spammers</p>
        <p class="text-2xl font-bold text-red-500">{{ $counts['spammer'] }}</p>
    </div>
    <div class="{{ $card }} p-4">
        <p class="text-xs text-gray-400 mb-1">Read-only Accounts</p>
        <p class="text-2xl font-bold text-gray-700 dark:text-gray-200">{{ $counts['read_only'] }}</p>
    </div>
</div>

<div class="flex items-center justify-between gap-3 mb-4 flex-wrap">
    <div class="flex gap-1 bg-gray-100 dark:bg-gray-900 p-1 rounded-xl text-sm font-medium">
        <a href="?status=flagged" class="px-3 py-1.5 rounded-lg {{ $status === 'flagged' ? 'bg-white dark:bg-gray-700 shadow-sm' : 'text-gray-500' }}">Flagged</a>
        <a href="?status=suspected" class="px-3 py-1.5 rounded-lg {{ $status === 'suspected' ? 'bg-white dark:bg-gray-700 shadow-sm' : 'text-gray-500' }}">Suspected</a>
        <a href="?status=spammer" class="px-3 py-1.5 rounded-lg {{ $status === 'spammer' ? 'bg-white dark:bg-gray-700 shadow-sm' : 'text-gray-500' }}">Spammer</a>
        <a href="?status=all" class="px-3 py-1.5 rounded-lg {{ $status === 'all' ? 'bg-white dark:bg-gray-700 shadow-sm' : 'text-gray-500' }}">All</a>
    </div>
    <form method="GET" class="flex gap-2">
        <input type="hidden" name="status" value="{{ $status }}">
        <input name="search" value="{{ request('search') }}" placeholder="Search name, username, email" class="rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white w-64">
    </form>
</div>

<div class="{{ $card }} overflow-x-auto">
    <table class="w-full text-sm text-gray-700 dark:text-gray-200">
        <thead class="text-left text-xs uppercase text-gray-500">
            <tr>
                <th class="p-3">Account</th>
                <th class="p-3">Status</th>
                <th class="p-3">Behaviour Score</th>
                <th class="p-3">Flagged</th>
                <th class="p-3 text-right">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
        @forelse($users as $user)
        <tr>
            <td class="p-3">
                <div class="flex items-center gap-2">
                    <img src="{{ $user->avatar_url ?? 'https://ui-avatars.com/api/?name='.urlencode($user->name).'&size=32&background=random' }}" class="w-8 h-8 rounded-full object-cover" alt="">
                    <div>
                        <p class="font-semibold text-gray-900 dark:text-white">{{ $user->name }}</p>
                        <p class="text-xs text-gray-400">@{{ $user->username }}</p>
                    </div>
                </div>
            </td>
            <td class="p-3">
                <span class="px-2 py-0.5 rounded-full text-xs font-semibold
                    {{ $user->spam_status === 'spammer' ? 'bg-red-50 dark:bg-red-900/20 text-red-600' : ($user->spam_status === 'suspected' ? 'bg-amber-50 dark:bg-amber-900/20 text-amber-600' : 'bg-gray-100 dark:bg-gray-700 text-gray-500') }}">
                    {{ $user->spamStatusLabel() }}
                </span>
                @if($user->is_read_only)<span class="ml-1 px-2 py-0.5 rounded-full text-xs bg-blue-50 dark:bg-blue-900/20 text-blue-600">Read-only</span>@endif
                @if($user->isBanned())<span class="ml-1 px-2 py-0.5 rounded-full text-xs bg-gray-800 text-white">Banned</span>@endif
            </td>
            <td class="p-3 text-gray-500">{{ $user->behaviour_score ?? '—' }}{{ $user->behaviour_score !== null ? '/100' : '' }}</td>
            <td class="p-3 text-gray-400 text-xs">{{ $user->spam_status_at?->diffForHumans() ?? '—' }}</td>
            <td class="p-3 text-right space-x-1 whitespace-nowrap">
                @if($user->spam_status !== 'suspected')
                <form method="POST" action="/admin/spam-control/{{ $user->id }}/suspected" class="inline">@csrf<button class="text-xs font-semibold text-amber-600 hover:underline">Suspect</button></form>
                @endif
                @if($user->spam_status !== 'spammer')
                <form method="POST" action="/admin/spam-control/{{ $user->id }}/spammer" class="inline">@csrf<button class="text-xs font-semibold text-red-600 hover:underline">Mark Spammer</button></form>
                @endif
                <form method="POST" action="/admin/spam-control/{{ $user->id }}/read-only" class="inline">@csrf<button class="text-xs font-semibold text-blue-600 hover:underline">{{ $user->is_read_only ? 'Remove Read-only' : 'Read-only' }}</button></form>
                @if($user->spam_status !== 'regular')
                <form method="POST" action="/admin/spam-control/{{ $user->id }}/regular" class="inline">@csrf<button class="text-xs font-semibold text-green-600 hover:underline">Restore</button></form>
                @endif
            </td>
        </tr>
        @empty
        <tr><td colspan="5" class="p-6 text-center text-gray-400">No accounts here.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $users->links() }}</div>
@endsection
