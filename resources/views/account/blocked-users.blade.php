@extends('layouts.account')
@section('title', 'Blocked Accounts')

@section('main')
<div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 shadow-sm p-6">
    <h1 class="font-bold text-gray-900 dark:text-white mb-1">Blocked Accounts</h1>
    <p class="text-sm text-gray-400 mb-6">People you've blocked can't see your posts or message you, and you won't see theirs.</p>

    @if(session('success'))<div class="mb-4 px-4 py-3 bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-300 rounded-xl text-sm">{{ session('success') }}</div>@endif

    @if($blocked->isEmpty())
    <p class="text-sm text-gray-400 py-6 text-center">You haven't blocked anyone.</p>
    @else
    <div class="divide-y divide-gray-50 dark:divide-gray-700/50">
        @foreach($blocked as $user)
        <div class="flex items-center justify-between gap-3 py-4">
            <a href="/profile/{{ $user->username }}" class="flex items-center gap-3 min-w-0">
                @if($user->avatar_url)
                <img src="{{ $user->avatar_url }}" class="w-10 h-10 rounded-full object-cover flex-shrink-0 grayscale" alt="">
                @else
                <div class="w-10 h-10 rounded-full bg-gray-300 dark:bg-gray-700 flex items-center justify-center text-white font-bold text-sm flex-shrink-0">
                    {{ strtoupper(substr($user->name, 0, 1)) }}
                </div>
                @endif
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ $user->name }}</p>
                    <p class="text-xs text-gray-400 truncate">{{ '@' . $user->username }}</p>
                </div>
            </a>
            <form method="POST" action="/users/{{ $user->id }}/unblock" class="flex-shrink-0">
                @csrf
                <button class="px-4 py-1.5 border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 text-xs font-semibold rounded-full hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">Unblock</button>
            </form>
        </div>
        @endforeach
    </div>
    @if($blocked->hasPages())
    <div class="mt-6">{{ $blocked->links() }}</div>
    @endif
    @endif
</div>
@endsection
