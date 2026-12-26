{{--
  One post card for the blog hub.
  $post    - Post model (withoutBody, with author + category loaded)
  $compact - true for the smaller "Latest" grid, false for "Top Stories"
--}}
@php $compact = $compact ?? false; @endphp
<a href="/posts/{{ $post->slug }}" class="flex gap-3 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden hover:shadow-md transition-shadow p-3">
    <div class="shrink-0 {{ $compact ? 'w-20 h-20' : 'w-28 h-28 sm:w-36 sm:h-36' }} rounded-lg overflow-hidden bg-gray-100 dark:bg-gray-700">
        @if($post->thumbnail_url)
        <img src="{{ $post->thumbnail_url }}" alt="" loading="lazy" class="w-full h-full object-cover">
        @else
        <div class="w-full h-full flex items-center justify-center text-gray-300 dark:text-gray-500">
            <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
        </div>
        @endif
    </div>
    <div class="min-w-0 flex-1 flex flex-col">
        <p class="text-xs text-gray-400 truncate">
            <span class="font-semibold text-gray-500 dark:text-gray-400">{{ $post->author->name }}</span>
            · {{ $post->published_at?->diffForHumans() }}
            @if($post->category) · <span class="font-nepali">{{ $post->category->displayName() }}</span>@endif
        </p>
        <p class="font-bold text-gray-900 dark:text-white leading-snug font-nepali {{ $compact ? 'text-sm line-clamp-2' : 'text-base line-clamp-2 mt-0.5' }}">{{ $post->title }}</p>
        @if(!$compact && $post->excerpt)
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1 line-clamp-2 font-nepali">{{ $post->excerpt }}</p>
        @endif
    </div>
</a>
