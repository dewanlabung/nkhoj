@extends('layouts.app')
@section('shell', 'off')
@section('title', 'Blog')
@section('description', 'Browse posts by topic, author and page.')

@php $sections = $blogSections ?? \App\Http\Controllers\BlogController::getDefaultSections(); @endphp

@section('content')
<div class="mb-5">
    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Blog</h1>
    <p class="text-sm text-gray-500 dark:text-gray-400">Latest posts, picked for you — by topic, author and page.</p>
</div>

@foreach($sections as $section)
@if($section['enabled'] ?? true)

@if($section['key'] === 'topic_tabs')
<div class="flex gap-5 overflow-x-auto scrollbar-hide border-b border-gray-200 dark:border-gray-700 mb-6 text-sm font-semibold">
    <a href="/blog" class="shrink-0 pb-2 -mb-px {{ !$activeTopic ? 'border-b-2 border-brand-500 text-brand-600' : 'text-gray-500 dark:text-gray-400' }}">All</a>
    @foreach($topics as $topic)
    <a href="/blog?topic={{ $topic->slug }}" class="shrink-0 pb-2 -mb-px font-nepali {{ $activeTopic?->id === $topic->id ? 'border-b-2 border-brand-500 text-brand-600' : 'text-gray-500 dark:text-gray-400' }}">{{ $topic->displayName() }}</a>
    @endforeach
</div>

@elseif($section['key'] === 'sources_strip')
@if($sources->isNotEmpty())
<div class="mb-5">
    <h2 class="text-xs font-bold uppercase text-gray-400 mb-2 tracking-wide">Sources</h2>
    <div class="flex gap-2 overflow-x-auto scrollbar-hide pb-1">
        @foreach($sources as $source)
            @include('blog._source-pill', ['href' => $source['href'], 'name' => $source['name'], 'avatar' => $source['avatar']])
        @endforeach
    </div>
</div>
@endif

@elseif($section['key'] === 'trending_tags')
@if($trendingTags->isNotEmpty())
<div class="mb-6">
    <h2 class="text-xs font-bold uppercase text-gray-400 mb-2 tracking-wide">Trending</h2>
    <div class="flex gap-2 overflow-x-auto scrollbar-hide pb-1">
        @foreach($trendingTags as $tag)
            @include('blog._source-pill', ['href' => '/hashtags/' . $tag->slug, 'name' => '#' . $tag->name])
        @endforeach
    </div>
</div>
@endif

@elseif($section['key'] === 'top_stories')
@if($topStories->isNotEmpty())
<h2 class="font-bold text-lg text-gray-900 dark:text-white mb-3">Top Stories</h2>
@include('blog._hero-strip', ['topStories' => $topStories])
@endif

@elseif($section['key'] === 'picks_for_you')
@if($picks->isNotEmpty())
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4 mb-6">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-1">Picks for you</h2>
    <div class="divide-y divide-gray-100 dark:divide-gray-700">
        @foreach($picks as $post)
        <div class="flex items-center gap-3 py-2.5">
            <a href="/posts/{{ $post->slug }}" class="flex items-center gap-3 flex-1 min-w-0">
                <div class="shrink-0 w-14 h-14 rounded-lg overflow-hidden bg-gray-100 dark:bg-gray-700">
                    @if($post->thumbnail_url)
                    <img src="{{ $post->thumbnail_url }}" alt="" loading="lazy" class="w-full h-full object-cover">
                    @else
                    <div class="w-full h-full flex items-center justify-center text-sm font-black text-gray-300 dark:text-gray-500">{{ strtoupper(substr($post->title, 0, 1)) }}</div>
                    @endif
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-xs text-gray-400 truncate">{{ $post->author->name }} · {{ $post->published_at?->diffForHumans() }}</p>
                    <p class="text-sm font-semibold text-gray-800 dark:text-gray-200 font-nepali line-clamp-2">{{ $post->title }}</p>
                </div>
            </a>
            <x-post-menu :post="$post" />
        </div>
        @endforeach
    </div>
</div>
@endif

@elseif($section['key'] === 'your_topics')
@if($yourTopics->isNotEmpty())
<div class="mb-6">
    <h2 class="font-bold text-lg text-gray-900 dark:text-white mb-3">Your Topics</h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        @foreach($yourTopics as $group)
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
            <div class="flex items-center justify-between mb-1">
                <h3 class="font-bold text-sm text-gray-900 dark:text-white font-nepali">{{ $group['topic']->displayName() }}</h3>
                <a href="/blog?topic={{ $group['topic']->slug }}" class="text-xs font-semibold text-brand-500 hover:text-brand-600 flex items-center gap-0.5 flex-shrink-0">
                    View all
                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </a>
            </div>
            <div class="divide-y divide-gray-100 dark:divide-gray-700">
                @foreach($group['posts'] as $post)
                <div class="flex items-center gap-2 py-2">
                    <a href="/posts/{{ $post->slug }}" class="flex-1 min-w-0">
                        <p class="text-xs text-gray-400 truncate">{{ $post->author->name }} · {{ $post->published_at?->diffForHumans() }}</p>
                        <p class="text-sm font-semibold text-gray-800 dark:text-gray-200 font-nepali line-clamp-2">{{ $post->title }}</p>
                    </a>
                    <x-post-menu :post="$post" />
                </div>
                @endforeach
            </div>
        </div>
        @endforeach
    </div>
</div>
@endif

@elseif($section['key'] === 'latest_feed')
<h2 class="font-bold text-lg text-gray-900 dark:text-white mb-3">{{ $activeTopic ? $activeTopic->displayName() . ' — Latest' : 'Latest' }}</h2>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-2">
    @forelse($latest as $post)
        @include('blog._magazine-card', ['post' => $post])
    @empty
    <div class="col-span-full text-center py-16 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700">
        <p class="text-gray-400 font-nepali">यस श्रेणीमा कुनै लेख छैन।</p>
    </div>
    @endforelse
</div>
@if($latest->hasPages())
<div class="flex justify-center mt-4 mb-6">{{ $latest->links() }}</div>
@endif

@elseif($section['key'] === 'extra_widgets')
@if($sidebarWidgets->isNotEmpty())
<h2 class="font-bold text-lg text-gray-900 dark:text-white mb-3 mt-4">More from Nkhoj</h2>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    @foreach($sidebarWidgets as $widget)
        @include('partials._widget', ['widget' => $widget, 'data' => $widgetData, 'context' => 'blog'])
    @endforeach
</div>
@endif
@endif

@endif
@endforeach
@endsection
