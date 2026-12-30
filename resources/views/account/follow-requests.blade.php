@extends('layouts.account')
@section('title', 'Follow Requests')

@section('main')
<div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
    <h1 class="font-bold text-gray-900 dark:text-white mb-1">Follow Requests</h1>
    <p class="text-sm text-gray-400 mb-6">People who want to follow your locked profile. Approve to let them see it.</p>

    @if(session('success'))<div class="mb-4 px-4 py-3 bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-300 rounded-xl text-sm">{{ session('success') }}</div>@endif

    @if($requesters->isEmpty())
    <p class="text-sm text-gray-400 py-6 text-center">No pending follow requests.</p>
    @else
    <div class="divide-y divide-gray-50 dark:divide-gray-700/50">
        @foreach($requesters as $requester)
        <div class="flex items-center justify-between gap-3 py-4">
            <a href="/profile/{{ $requester->username }}" class="flex items-center gap-3 min-w-0">
                @if($requester->avatar_url)
                <img src="{{ $requester->avatar_url }}" class="w-10 h-10 rounded-full object-cover flex-shrink-0" alt="">
                @else
                <div class="w-10 h-10 rounded-full bg-gradient-to-br from-brand-500 to-brand-700 flex items-center justify-center text-white font-bold text-sm flex-shrink-0">
                    {{ strtoupper(substr($requester->name, 0, 1)) }}
                </div>
                @endif
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ $requester->name }}</p>
                    <p class="text-xs text-gray-400 truncate">{{ '@' . $requester->username }}</p>
                </div>
            </a>
            <div class="flex items-center gap-2 flex-shrink-0">
                <form method="POST" action="/account/follow-requests/{{ $requester->id }}/approve">
                    @csrf
                    <button class="px-4 py-1.5 bg-brand-500 hover:bg-brand-600 text-white text-xs font-semibold rounded-full transition-colors">Approve</button>
                </form>
                <form method="POST" action="/account/follow-requests/{{ $requester->id }}/decline">
                    @csrf
                    <button class="px-4 py-1.5 border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 text-xs font-semibold rounded-full hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">Decline</button>
                </form>
            </div>
        </div>
        @endforeach
    </div>
    @endif
</div>
@endsection
