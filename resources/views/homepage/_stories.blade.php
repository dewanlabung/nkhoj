@php
$_activeStories = \App\Models\MediaContent\Story::with(['user', 'post'])
    ->active()
    ->latest()
    ->get()
    ->groupBy('user_id');
$_storyHighlights = \App\Models\MediaContent\StoryHighlight::with(['stories' => fn($q) => $q->active()])
    ->whereHas('stories', fn($q) => $q->active())
    ->latest()
    ->limit(5)
    ->get();
@endphp

@if($_activeStories->count() || $_storyHighlights->count() || auth()->check())
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-3 mb-5">
    <div class="flex gap-3 overflow-x-auto scrollbar-hide">
        @auth
        <a href="/stories/create" class="flex-shrink-0 w-16 text-center">
            <span class="w-14 h-14 mx-auto rounded-full border-2 border-dashed border-brand-400 flex items-center justify-center text-2xl text-brand-600">+</span>
            <span class="block text-[11px] text-gray-500 mt-1">Your story</span>
        </a>
        @endauth
        @foreach($_activeStories->take(10) as $userStories)
        @php
            $first = $userStories->first();
            $link  = ($first->post_id && $first->post) ? '/posts/' . $first->post->slug : '/stories/' . $first->id;
        @endphp
        <a href="{{ $link }}" class="flex-shrink-0 w-16 text-center">
            <span class="block w-14 h-14 mx-auto rounded-full p-0.5 bg-gradient-to-tr from-brand-500 to-pink-500">
                <span class="flex w-full h-full rounded-full overflow-hidden border-2 border-white dark:border-gray-800 bg-brand-500 items-center justify-center text-white font-bold">
                    @if($first->media_url && $first->media_type === 'image')
                    <img src="{{ $first->media_url }}" alt="" loading="lazy" class="w-full h-full object-cover">
                    @else
                    {{ mb_strtoupper(mb_substr($first->user->name, 0, 1)) }}
                    @endif
                </span>
            </span>
            <span class="block text-[11px] text-gray-600 dark:text-gray-400 mt-1 truncate">{{ $first->user->name }}</span>
        </a>
        @endforeach
        @foreach($_storyHighlights as $highlight)
        @php $first = $highlight->stories->first(); @endphp
        @if($first)
        <a href="/stories/{{ $first->id }}" class="flex-shrink-0 w-16 text-center">
            <span class="flex w-14 h-14 mx-auto rounded-full overflow-hidden border-2 border-gray-300 dark:border-gray-600 bg-gray-400 items-center justify-center text-white">
                @if($first->media_url && $first->media_type === 'image')
                <img src="{{ $first->media_url }}" alt="" loading="lazy" class="w-full h-full object-cover">
                @else ★ @endif
            </span>
            <span class="block text-[11px] text-gray-600 dark:text-gray-400 mt-1 truncate">{{ $highlight->title }}</span>
        </a>
        @endif
        @endforeach
        <a href="/stories" class="flex-shrink-0 self-center text-xs font-semibold text-brand-600 px-2">View all</a>
    </div>
</div>
@endif
