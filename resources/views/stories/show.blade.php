@extends('layouts.app')
@section('shell', 'off')
@section('title', $story->user->name . "'s Story — नखोज")
@section('content')
<div class="max-w-sm mx-auto relative bg-black rounded-2xl overflow-hidden" style="height: 85vh; max-height: 720px;"
     x-data="{paused: false, showShare: false}">

    @if($story->media_url && $story->media_type === 'video')
    <video src="{{ $story->media_url }}" class="w-full h-full object-cover" autoplay playsinline loop
           x-ref="vid" @click="$refs.vid.paused ? $refs.vid.play() : $refs.vid.pause(); paused = $refs.vid.paused"></video>
    @elseif($story->media_url)
    <img src="{{ $story->media_url }}" alt="" class="w-full h-full object-cover">
    @else
    <div class="w-full h-full bg-gradient-to-br from-brand-500 to-indigo-700 flex items-center justify-center p-6">
        <p class="text-white text-lg font-bold font-nepali text-center leading-snug">{{ $story->caption }}</p>
    </div>
    @endif

    {{-- Progress bar (auto-advance disabled since we don't have JS routing) --}}
    <div class="absolute top-0 left-0 right-0 h-1 bg-white/30 rounded-full m-2">
        <div class="h-full bg-white rounded-full animate-[progress_5s_linear]" style="animation-fill-mode:forwards"></div>
    </div>

    {{-- Header --}}
    <div class="absolute top-4 left-0 right-0 px-4 flex items-center gap-3">
        <div class="w-9 h-9 rounded-full bg-brand-400 flex items-center justify-center text-white font-bold text-sm flex-shrink-0">
            {{ strtoupper(substr($story->user->name, 0, 1)) }}
        </div>
        <div class="flex-1">
            <p class="text-white text-sm font-bold">{{ $story->user->name }}</p>
            <p class="text-white/70 text-xs">{{ $story->created_at->diffForHumans() }}</p>
        </div>
        @auth
        @if(auth()->id() === $story->user_id || auth()->user()->isAdmin())
        <form method="POST" action="/stories/{{ $story->id }}" onsubmit="return confirm('Delete this story?')" class="inline">
            @csrf @method('DELETE')
            <button type="submit" class="text-white/70 hover:text-red-400 text-lg" title="Delete story">🗑</button>
        </form>
        @endif
        @endauth
        <div class="relative">
            <button @click="showShare = !showShare" class="text-white/70 hover:text-white text-xl">📤</button>

            {{-- Share Menu --}}
            <div x-show="showShare" @click.outside="showShare = false" class="absolute right-0 top-8 bg-gray-900 border border-gray-700 rounded-lg shadow-lg py-2 min-w-max z-10">
                <button @click="navigator.share ? navigator.share({title: '{{ $story->user->name }}\'s Story', url: window.location.href}) : alert('Share not supported')"
                    class="block w-full text-left px-4 py-2 text-white text-sm hover:bg-gray-800 transition-colors">
                    🔗 Share Story
                </button>
                <button @click="navigator.clipboard.writeText(window.location.href); alert('Link copied!'); showShare = false"
                    class="block w-full text-left px-4 py-2 text-white text-sm hover:bg-gray-800 transition-colors">
                    📋 Copy Link
                </button>
                <button @click="window.open('https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(window.location.href), '_blank')"
                    class="block w-full text-left px-4 py-2 text-white text-sm hover:bg-gray-800 transition-colors">
                    f Share on Facebook
                </button>
                <button @click="window.open('https://twitter.com/intent/tweet?url=' + encodeURIComponent(window.location.href) + '&text=' + encodeURIComponent('Check out ' + '{{ $story->user->name }}' + '\'s story'), '_blank')"
                    class="block w-full text-left px-4 py-2 text-white text-sm hover:bg-gray-800 transition-colors">
                    𝕏 Share on X
                </button>
            </div>
        </div>
        <a href="/stories" class="text-white/70 hover:text-white text-xl">✕</a>
    </div>

    {{-- Caption --}}
    @if($story->caption)
    <div class="absolute bottom-0 left-0 right-0 p-5 bg-gradient-to-t from-black/80 to-transparent">
        <p class="text-white text-sm">{{ $story->caption }}</p>
    </div>
    @endif

    @if($story->media_type === 'video')
    <div class="absolute inset-0 flex items-center justify-center pointer-events-none">
        <div x-show="paused" class="w-14 h-14 bg-black/50 rounded-full flex items-center justify-center">
            <svg class="w-7 h-7 text-white ml-1" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
        </div>
    </div>
    @endif
</div>

<style>
@keyframes progress { from { width: 0 } to { width: 100% } }
</style>
@endsection
