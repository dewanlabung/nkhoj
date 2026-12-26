{{-- One hashtag with its numbers and a Follow button. --}}
<div class="flex items-center gap-3 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-3">
    <span class="w-10 h-10 rounded-lg bg-brand-50 dark:bg-gray-700 text-brand-600 font-black flex items-center justify-center flex-shrink-0" aria-hidden="true">#</span>
    <div class="flex-1 min-w-0">
        <a href="/hashtags/{{ $tag->slug }}" class="block text-sm font-bold text-gray-900 dark:text-white truncate">{{ $tag->name }}</a>
        <p class="text-xs text-gray-400 truncate">{{ (int) $tag->followers_total }} {{ \Illuminate\Support\Str::plural('follower', (int) $tag->followers_total) }} · {{ (int) $tag->week_total }} this week</p>
    </div>
    @include('hashtags._follow', ['following' => in_array($tag->id, $followed)])
</div>
