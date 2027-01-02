@extends('layouts.app')
@section('shell', 'left')
@section('title', $user->name . ' — NKHOJ')

@section('content')
<div class="max-w-md mx-auto py-16 text-center">
    @if($user->avatar_url)
    <img src="{{ $user->avatar_url }}" class="w-20 h-20 rounded-full object-cover mx-auto mb-4 border border-gray-100 dark:border-gray-700 grayscale" alt="">
    @else
    <div class="w-20 h-20 rounded-full bg-gray-300 dark:bg-gray-700 flex items-center justify-center text-white text-2xl font-bold mx-auto mb-4">
        {{ strtoupper(substr($user->name, 0, 1)) }}
    </div>
    @endif

    <h1 class="text-lg font-bold text-gray-900 dark:text-white">{{ $user->name }}</h1>
    <p class="text-sm text-gray-400 mb-4">{{ '@' . $user->username }}</p>

    <div class="inline-flex items-center gap-1.5 text-xs text-gray-400 bg-gray-100 dark:bg-gray-800 rounded-full px-3 py-1 mb-4">
        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
        You blocked this account
    </div>

    <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">You won't see their posts or messages, and they won't see yours.</p>

    <div x-data="{ loading: false, unblocked: false }" x-show="!unblocked">
        <button
            @click="loading = true; fetch('/users/{{ $user->id }}/unblock', { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } }).then(() => { unblocked = true; location.reload(); }).catch(() => loading = false)"
            :disabled="loading"
            class="px-6 py-2 rounded-full text-sm font-semibold border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 disabled:opacity-50">
            Unblock
        </button>
    </div>
</div>
@endsection
