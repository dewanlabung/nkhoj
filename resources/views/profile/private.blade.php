@extends('layouts.app')
@section('shell', 'left')
@section('title', $user->name . ' — NKHOJ')

@section('content')
<div class="max-w-md mx-auto py-16 text-center">
    @if($user->avatar_url)
    <img src="{{ $user->avatar_url }}" class="w-20 h-20 rounded-full object-cover mx-auto mb-4 border border-gray-100 dark:border-gray-700" alt="">
    @else
    <div class="w-20 h-20 rounded-full bg-gradient-to-br from-brand-500 to-brand-700 flex items-center justify-center text-white text-2xl font-bold mx-auto mb-4">
        {{ strtoupper(substr($user->name, 0, 1)) }}
    </div>
    @endif

    <h1 class="text-lg font-bold text-gray-900 dark:text-white">{{ $user->name }}</h1>
    <p class="text-sm text-gray-400 mb-4">{{ '@' . $user->username }}</p>

    <div class="inline-flex items-center gap-1.5 text-xs text-gray-400 bg-gray-100 dark:bg-gray-800 rounded-full px-3 py-1 mb-4">
        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
        This account is private
    </div>

    <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">{{ $followerCount }} {{ Str::plural('follower', $followerCount) }}. Follow this account to see their posts.</p>

    @auth
    <div x-data="{ state: '{{ $isRequested ? 'requested' : 'none' }}', loading: false }">
        <button
            @click="loading = true; fetch('/follow/{{ $user->id }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } }).then(r=>r.json()).then(d=>{state = d.action === 'requested' ? 'requested' : 'none'; loading=false;}).catch(()=>loading=false)"
            :disabled="loading"
            :class="state === 'requested' ? 'bg-white dark:bg-gray-800 text-gray-500 border-gray-300' : 'bg-brand-500 text-white border-brand-500'"
            class="px-6 py-2 rounded-full text-sm font-semibold border transition-all disabled:opacity-50">
            <span x-text="state === 'requested' ? 'Requested' : 'Request to Follow'"></span>
        </button>
    </div>
    @else
    <a href="/login" class="inline-block px-6 py-2 bg-brand-500 text-white text-sm font-semibold rounded-full">Log in to Follow</a>
    @endauth
</div>
@endsection
