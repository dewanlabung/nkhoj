@extends('layouts.app')
@section('shell', 'off')
@section('title', 'Topics')
@section('description', 'Browse posts by topic and follow what you like.')

@section('content')
<div class="mb-6">
    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Topics</h1>
    <p class="text-sm text-gray-500 dark:text-gray-400">Browse posts by topic and follow what you like.</p>
</div>

<div class="flex items-center gap-6 border-b border-gray-200 dark:border-gray-700 mb-5 text-sm font-semibold">
    <a href="/topics" class="pb-2 -mb-px {{ $tab === 'all' ? 'border-b-2 border-brand-500 text-brand-600' : 'text-gray-500' }}">All Topics</a>
    @auth
    <a href="/topics?tab=following" class="pb-2 -mb-px {{ $tab === 'following' ? 'border-b-2 border-brand-500 text-brand-600' : 'text-gray-500' }}">
        Following <span class="ml-1 text-xs bg-gray-100 dark:bg-gray-700 px-1.5 py-0.5 rounded-full">{{ $followingCount }}</span>
    </a>
    <a href="/my-topics" class="pb-2 -mb-px text-gray-500 hover:text-gray-700 ml-auto">My Topics Feed</a>
    @endauth
</div>

<form method="GET" class="mb-5">
    @if($tab === 'following')<input type="hidden" name="tab" value="following">@endif
    <div class="relative max-w-md">
        <svg class="absolute left-3 top-2.5 w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
        <input type="text" name="q" value="{{ $q }}" placeholder="Search topics" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-800 dark:text-white rounded-full pl-9 pr-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-brand-500">
    </div>
</form>

<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
    @forelse($topics as $topic)
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden flex flex-col">
        <div class="h-1" style="background: {{ $topic->color ?? '#6366f1' }}"></div>
        <div class="p-5 flex-1 flex flex-col">
            <div class="flex items-center gap-3 mb-2">
                <span class="w-10 h-10 rounded-lg flex items-center justify-center text-lg flex-shrink-0"
                    style="background: {{ $topic->color ?? '#6366f1' }}22;">{{ $topic->icon ?: '#' }}</span>
                <div class="min-w-0">
                    <a href="/topics/{{ $topic->slug }}" class="font-bold text-gray-900 dark:text-white hover:text-brand-600 block truncate">{{ $topic->displayName() }}</a>
                    <p class="text-xs text-gray-400">{{ $topic->followers_count }} followers · {{ $topic->posts_count }} posts</p>
                    @include('partials.topic-movement', ['move' => \App\Models\Core\Widget::topicMovement($topic->id)])
                </div>
            </div>
            @if($topic->description)
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-3 line-clamp-2">{{ $topic->description }}</p>
            @endif
            @if($topic->children->isNotEmpty())
            <div class="flex flex-wrap gap-1.5 mb-4">
                @foreach($topic->children as $child)
                <a href="/topics/{{ $child->slug }}" class="text-xs font-semibold px-2 py-0.5 rounded-full"
                    style="background: {{ $child->color ?? $topic->color ?? '#6366f1' }}1a; color: {{ $child->color ?? $topic->color ?? '#6366f1' }}">{{ $child->icon }} {{ $child->displayName() }}</a>
                @endforeach
            </div>
            @endif
            <div class="mt-auto">
                @auth
                <form method="POST" action="/topics/{{ $topic->id }}/follow">
                    @csrf
                    @php $isFollowing = in_array($topic->id, $followedIds); @endphp
                    <button class="w-full flex items-center justify-center gap-1.5 py-2 rounded-lg text-sm font-semibold transition-colors {{ $isFollowing ? 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' : 'bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-600 text-gray-900 dark:text-white' }}">
                        @if($isFollowing)
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg> Following
                        @else
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg> Follow
                        @endif
                    </button>
                </form>
                @else
                <a href="/login" class="w-full flex items-center justify-center gap-1.5 py-2 rounded-lg text-sm font-semibold border border-gray-200 dark:border-gray-600 text-gray-900 dark:text-white">+ Follow</a>
                @endauth
            </div>
        </div>
    </div>
    @empty
    <div class="col-span-full text-center py-16 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700">
        <p class="text-gray-400">{{ $tab === 'following' ? "You aren't following any topics yet." : 'No topics yet.' }}</p>
    </div>
    @endforelse
</div>
@endsection
