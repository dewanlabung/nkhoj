@extends('layouts.app')
@section('title', 'Inbox — ' . $page->name)

@section('content')
<div class="flex items-center justify-between gap-3 mb-4">
    <h1 class="text-lg font-bold text-gray-900 dark:text-white min-w-0 truncate">{{ $page->name }} · Inbox</h1>
    <a href="/pages/{{ $page->slug }}" class="text-sm text-blue-600 font-semibold whitespace-nowrap">← Back to page</a>
</div>
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 divide-y divide-gray-100 dark:divide-gray-700 overflow-hidden">
    @forelse($conversations as $c)
        <a href="/pages/{{ $page->slug }}/inbox/{{ $c->id }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50 dark:hover:bg-gray-700">
            <span class="min-w-0">
                <span class="block text-sm truncate text-gray-900 dark:text-white {{ $c->page_unread ? 'font-bold' : 'font-medium' }}">{{ $c->user->name }}</span>
                <span class="block text-xs text-gray-400">{{ $c->last_message_at?->diffForHumans() }}</span>
            </span>
            @if($c->page_unread)<span class="text-xs font-bold bg-blue-600 text-white rounded-full px-2 py-0.5">{{ $c->page_unread }}</span>@endif
        </a>
    @empty
        <p class="px-4 py-10 text-center text-sm text-gray-400">No messages yet.</p>
    @endforelse
</div>
<div class="mt-4">{{ $conversations->links() }}</div>
@endsection
