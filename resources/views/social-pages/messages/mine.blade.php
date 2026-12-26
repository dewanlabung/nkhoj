@extends('layouts.app')
@section('title', 'Messages with pages')

@section('content')
<div class="flex items-center justify-between gap-3 mb-4">
    <h1 class="text-lg font-bold text-gray-900 dark:text-white">Messages with pages</h1>
    <a href="/pages" class="text-sm text-blue-600 font-semibold whitespace-nowrap">← Pages</a>
</div>
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 divide-y divide-gray-100 dark:divide-gray-700 overflow-hidden">
    @forelse($conversations as $c)
        <a href="/pages/{{ $c->page->slug }}/messages" class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50 dark:hover:bg-gray-700">
            <img src="{{ $c->page->avatar }}" alt="" class="w-10 h-10 rounded-full object-cover bg-gray-100">
            <span class="min-w-0 flex-1">
                <span class="block text-sm truncate text-gray-900 dark:text-white {{ $c->visitor_unread ? 'font-bold' : 'font-medium' }}">{{ $c->page->name }}</span>
                <span class="block text-xs text-gray-400">{{ $c->last_message_at?->diffForHumans() }}</span>
            </span>
            @if($c->visitor_unread)<span class="text-xs font-bold bg-blue-600 text-white rounded-full px-2 py-0.5">{{ $c->visitor_unread }}</span>@endif
        </a>
    @empty
        <p class="px-4 py-10 text-center text-sm text-gray-400">You haven't messaged any pages yet.</p>
    @endforelse
</div>
<div class="mt-4">{{ $conversations->links() }}</div>
@endsection
