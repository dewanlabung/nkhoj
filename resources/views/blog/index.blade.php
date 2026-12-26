@extends('layouts.app')
@section('shell', 'off')
@section('title', 'Blog')
@section('description', 'Browse posts by topic, author and page.')

@section('content')
<div class="mb-5">
    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Blog</h1>
    <p class="text-sm text-gray-500 dark:text-gray-400">Latest posts, picked for you — by topic, author and page.</p>
</div>

{{-- Topic tabs --}}
<div class="flex gap-5 overflow-x-auto scrollbar-hide border-b border-gray-200 dark:border-gray-700 mb-6 text-sm font-semibold">
    <a href="/blog" class="shrink-0 pb-2 -mb-px {{ !$activeTopic ? 'border-b-2 border-brand-500 text-brand-600' : 'text-gray-500 dark:text-gray-400' }}">All</a>
    @foreach($topics as $topic)
    <a href="/blog?topic={{ $topic->slug }}" class="shrink-0 pb-2 -mb-px font-nepali {{ $activeTopic?->id === $topic->id ? 'border-b-2 border-brand-500 text-brand-600' : 'text-gray-500 dark:text-gray-400' }}">{{ $topic->displayName() }}</a>
    @endforeach
</div>

{{-- Popular Blogs (top authors) --}}
@if($topAuthors->isNotEmpty())
<div class="mb-5">
    <h2 class="text-xs font-bold uppercase text-gray-400 mb-2 tracking-wide">Popular Blogs</h2>
    <div class="flex gap-2 overflow-x-auto scrollbar-hide pb-1">
        @foreach($topAuthors as $author)
            @include('blog._source-pill', ['href' => '/profile/' . $author->username, 'name' => $author->name, 'avatar' => $author->avatar_url])
        @endforeach
    </div>
</div>
@endif

{{-- Popular Pages --}}
@if($popularPages->isNotEmpty())
<div class="mb-5">
    <h2 class="text-xs font-bold uppercase text-gray-400 mb-2 tracking-wide">Popular Pages</h2>
    <div class="flex gap-2 overflow-x-auto scrollbar-hide pb-1">
        @foreach($popularPages as $page)
            @include('blog._source-pill', ['href' => '/pages/' . $page->slug, 'name' => $page->name, 'avatar' => $page->avatar_url])
        @endforeach
    </div>
</div>
@endif

{{-- Trending hashtags --}}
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

{{-- Top stories --}}
@if($topStories->isNotEmpty())
<h2 class="font-bold text-lg text-gray-900 dark:text-white mb-3">Top Stories</h2>
<div class="space-y-3 mb-6">
    @foreach($topStories as $post)
        @include('blog._post-card', ['post' => $post, 'compact' => false])
    @endforeach
</div>
@endif

{{-- Picks for you --}}
@if($picks->isNotEmpty())
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4 mb-6">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-1">Picks for you</h2>
    <div class="divide-y divide-gray-100 dark:divide-gray-700">
        @foreach($picks as $post)
        <a href="/posts/{{ $post->slug }}" class="block py-2.5">
            <p class="text-xs text-gray-400 truncate">{{ $post->author->name }} · {{ $post->published_at?->diffForHumans() }}</p>
            <p class="text-sm font-semibold text-gray-800 dark:text-gray-200 font-nepali line-clamp-2">{{ $post->title }}</p>
        </a>
        @endforeach
    </div>
</div>
@endif

{{-- Latest --}}
<h2 class="font-bold text-lg text-gray-900 dark:text-white mb-3">{{ $activeTopic ? $activeTopic->displayName() . ' — Latest' : 'Latest' }}</h2>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-2">
    @forelse($latest as $post)
        @include('blog._post-card', ['post' => $post, 'compact' => true])
    @empty
    <div class="col-span-full text-center py-16 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700">
        <p class="text-gray-400 font-nepali">यस श्रेणीमा कुनै लेख छैन।</p>
    </div>
    @endforelse
</div>
@if($latest->hasPages())
<div class="flex justify-center mt-4 mb-6">{{ $latest->links() }}</div>
@endif

{{-- Widgets configured for the shared sidebar position, shown here too --}}
@if($sidebarWidgets->isNotEmpty())
<h2 class="font-bold text-lg text-gray-900 dark:text-white mb-3 mt-4">More from Nkhoj</h2>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    @foreach($sidebarWidgets as $widget)
        @include('partials._widget', ['widget' => $widget, 'data' => $widgetData])
    @endforeach
</div>
@endif
@endsection
