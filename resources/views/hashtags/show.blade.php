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
    <div class="{{ $box }} space-y-3">
        <div class="flex items-start gap-4">
            <span class="w-16 h-16 flex-shrink-0 rounded-2xl bg-brand-500 text-white text-3xl font-black flex items-center justify-center" aria-hidden="true">#</span>
            <div class="flex-1 min-w-0">
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white break-words">#{{ $tag->name }}</h1>
                <p class="text-sm text-gray-500 mt-1">{{ (int) $tag->followers_total }} {{ \Illuminate\Support\Str::plural('follower', (int) $tag->followers_total) }} · {{ (int) $tag->posts_total }} {{ \Illuminate\Support\Str::plural('post', (int) $tag->posts_total) }} · {{ (int) $tag->week_total }} this week</p>
                @if($trendingRank)
                <a href="/trending" class="inline-flex items-center gap-1 mt-1 text-xs font-bold text-brand-600 dark:text-brand-400">🔥 #{{ $trendingRank }} trending this week</a>
                @endif
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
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
            @if($events->isNotEmpty())
            <div class="{{ $box }}">
                <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Events tagged #{{ $tag->name }}</h2>
                <div class="flex gap-3 overflow-x-auto pb-1">
                    @foreach($events as $event)
                    <a href="/events/{{ $event->slug }}" class="flex-shrink-0 w-40">
                        <div class="w-40 h-24 rounded-xl bg-gray-100 dark:bg-gray-700 flex items-center justify-center text-2xl overflow-hidden">
                            @if($event->thumbnail_url)<img src="{{ $event->thumbnail_url }}" alt="" class="w-full h-full object-cover">@else📅@endif
                        </div>
                        <p class="text-xs font-semibold text-gray-800 dark:text-gray-200 mt-1.5 truncate">{{ $event->title }}</p>
                        <p class="text-xs text-gray-400">{{ $event->starts_at?->format('M j') }}</p>
                    </a>
                    @endforeach
                </div>
            </div>
            @endif
            @if($reels->isNotEmpty())
            <div class="{{ $box }}">
                <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Reels tagged #{{ $tag->name }}</h2>
                <div class="flex gap-3 overflow-x-auto pb-1">
                    @foreach($reels as $reel)
                    <a href="/reels#{{ $reel->id }}" class="flex-shrink-0 w-28">
                        <div class="w-28 h-44 rounded-xl bg-gray-900 flex items-center justify-center text-2xl overflow-hidden">
                            @if($reel->thumbnail_url)<img src="{{ $reel->thumbnail_url }}" alt="" class="w-full h-full object-cover">@else🎬@endif
                        </div>
                        <p class="text-xs text-gray-500 mt-1 truncate">{{ $reel->title ?: $reel->description }}</p>
                    </a>
                    @endforeach
                </div>
            </div>
            @endif
            @if($recipes->isNotEmpty())
            <div class="{{ $box }}">
                <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Recipes tagged #{{ $tag->name }}</h2>
                <div class="flex gap-3 overflow-x-auto pb-1">
                    @foreach($recipes as $recipe)
                    <a href="/recipe/{{ $recipe->slug }}" class="flex-shrink-0 w-40">
                        <div class="w-40 h-24 rounded-xl bg-gray-100 dark:bg-gray-700 flex items-center justify-center text-2xl overflow-hidden">
                            @if($recipe->thumbnail_url)<img src="{{ $recipe->thumbnail_url }}" alt="" class="w-full h-full object-cover">@else🍽️@endif
                        </div>
                        <p class="text-xs font-semibold text-gray-800 dark:text-gray-200 mt-1.5 truncate">{{ $recipe->title }}</p>
                    </a>
                    @endforeach
                </div>
            </div>
            @endif
            @if($questions->isNotEmpty())
            <div class="{{ $box }}">
                <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Questions tagged #{{ $tag->name }}</h2>
                @foreach($questions as $question)
                <a href="/questions/{{ $question->slug }}" class="block py-2 border-t border-gray-50 dark:border-gray-700 first:border-0">
                    <p class="text-sm font-medium text-gray-800 dark:text-gray-200 line-clamp-2">{{ $question->title }}</p>
                    <p class="text-xs text-gray-400">{{ $question->answers_count }} {{ \Illuminate\Support\Str::plural('answer', $question->answers_count) }}</p>
                </a>
                @endforeach
            </div>
            @endif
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
