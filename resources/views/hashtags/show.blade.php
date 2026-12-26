@extends('layouts.app')
@section('shell', 'left')
@php $__seo = app(\App\Services\SeoHelper::class); @endphp
@section('title', $__seo->title('tag', ['tag' => $tag->name]))
@section('description', $__seo->description('tag', ['tag' => $tag->name]))
@section('content')
@php
$box = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4';
$followed = auth()->check() ? app(\App\Services\Hashtags::class)->followedIds(auth()->id()) : [];
@endphp
<div class="space-y-4">
    <div class="{{ $box }} flex flex-wrap items-center gap-4">
        <span class="w-16 h-16 rounded-2xl bg-brand-500 text-white text-3xl font-black flex items-center justify-center" aria-hidden="true">#</span>
        <div class="flex-1 min-w-0">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white truncate">#{{ $tag->name }}</h1>
            <p class="text-sm text-gray-500">{{ (int) $tag->followers_total }} {{ \Illuminate\Support\Str::plural('follower', (int) $tag->followers_total) }} · {{ (int) $tag->posts_total }} {{ \Illuminate\Support\Str::plural('post', (int) $tag->posts_total) }} · {{ (int) $tag->week_total }} this week</p>
        </div>
        <div class="flex items-center gap-2">
            @if(!$tag->is_blocked) @include('hashtags._follow') @endif
            @auth
            <form method="POST" action="/hashtags/{{ $tag->id }}/mute">@csrf
                <button class="px-3 py-1.5 rounded-full border border-gray-200 dark:border-gray-600 text-xs font-bold text-gray-600 dark:text-gray-300">{{ $isMuted ? 'Unmute' : 'Mute' }}</button>
            </form>
            @endauth
            <button type="button" class="px-3 py-1.5 rounded-full border border-gray-200 dark:border-gray-600 text-xs font-bold text-gray-600 dark:text-gray-300"
                onclick="navigator.share ? navigator.share({ url: location.href }).catch(() => {}) : navigator.clipboard.writeText(location.href).then(() => this.textContent = 'Copied')">Share</button>
        </div>
    </div>
    @include('badges._flash')
    <div class="grid lg:grid-cols-[minmax(0,1fr)_320px] gap-6 items-start">
        <div class="space-y-3 min-w-0">
            <div class="flex items-center gap-4 text-sm font-semibold">
                <a href="?sort=latest{{ $format ? '&type=' . urlencode($format) : '' }}" class="{{ $sort === 'latest' ? 'text-brand-600' : 'text-gray-500' }}">Latest</a>
                <a href="?sort=top{{ $format ? '&type=' . urlencode($format) : '' }}" class="{{ $sort === 'top' ? 'text-brand-600' : 'text-gray-500' }}">Top</a>
                @if($formats->count() > 1)
                <form method="GET" class="ml-auto">
                    <input type="hidden" name="sort" value="{{ $sort }}">
                    <select name="type" aria-label="Post type" onchange="this.form.submit()" class="rounded-lg border-gray-200 dark:bg-gray-800 dark:border-gray-700 text-xs">
                        <option value="">All types</option>
                        @foreach($formats as $f)<option value="{{ $f }}" @selected($format === $f)>{{ ucfirst($f) }}</option>@endforeach
                    </select>
                </form>
                @endif
            </div>
            @include('partials.posts-feed')
            {{ $posts->links() }}
        </div>
        <aside class="space-y-4">
            @if($members->isNotEmpty())
            <div class="{{ $box }}">
                <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-2">Active members</h2>
                @foreach($members as $row)
                @if($row->author)
                <a href="/profile/{{ $row->author->username }}" class="flex justify-between py-1.5 text-sm text-gray-700 dark:text-gray-300"><span class="truncate">{{ $row->author->name }}</span><span class="text-xs text-gray-400">{{ $row->total }} {{ \Illuminate\Support\Str::plural('post', $row->total) }}</span></a>
                @endif
                @endforeach
            </div>
            @endif
            @if($related->isNotEmpty())
            <div class="space-y-2">
                <h2 class="font-bold text-sm text-gray-900 dark:text-white">Related hashtags</h2>
                @foreach($related as $item) @include('hashtags._tile', ['tag' => $item]) @endforeach
            </div>
            @endif
        </aside>
    </div>
</div>
@endsection
