{{--
  One "source" pill: avatar/initial circle + name, used for the Popular Blogs,
  Popular Pages and Trending rows.
  $href, $name required. $avatar optional (image URL). $sub optional subtitle.
--}}
<a href="{{ $href }}" class="shrink-0 flex items-center gap-2 pl-1.5 pr-4 py-1.5 rounded-full border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 hover:border-brand-400 dark:hover:border-brand-500 transition-colors">
    <span class="w-7 h-7 rounded-full overflow-hidden bg-brand-500 flex items-center justify-center text-white text-xs font-bold flex-shrink-0">
        @if(!empty($avatar))
        <img src="{{ $avatar }}" alt="" loading="lazy" class="w-full h-full object-cover">
        @else
        {{ mb_strtoupper(mb_substr($name, 0, 1)) }}
        @endif
    </span>
    <span class="min-w-0">
        <span class="block text-sm font-semibold text-gray-800 dark:text-gray-200 truncate max-w-[9rem]">{{ $name }}</span>
        @isset($sub)<span class="block text-[11px] text-gray-400 truncate max-w-[9rem]">{{ $sub }}</span>@endisset
    </span>
</a>
