{{-- Right bar shared by every page that uses the shell. --}}
@php
$_box = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4';
$_h = app(\App\Services\Hashtags::class);
$_mine = auth()->check()
    ? \App\Models\Blog\Tag::whereIn('id', $_h->followedIds(auth()->id()))->orderBy('name_en')->limit(10)->get()
    : collect();
$_popular = \Illuminate\Support\Facades\Cache::remember('shell_hashtags', 600, fn () =>
    $_h->withNumbers()->where('is_blocked', false)->orderByDesc('week_total')->limit(8)->get()->where('week_total', '>', 0)->values());
$_read = \Illuminate\Support\Facades\Cache::remember('home_trending', 600, fn () =>
    \App\Models\Blog\Post::withoutBody()->published()->where('audience', \App\Core\Services\AudienceVisibility::PUBLIC_)->orderByDesc('view_count')->limit(5)->get());
@endphp
@if($_mine->isNotEmpty())
<div class="{{ $_box }}">
    <div class="flex justify-between text-sm mb-2"><h2 class="font-bold text-gray-900 dark:text-white">Hashtags you follow</h2><a href="/hashtags?tab=following" class="text-brand-600 font-semibold">Manage</a></div>
    @foreach($_mine as $_tag)<a href="/hashtags/{{ $_tag->slug }}" class="block py-1 text-sm text-gray-600 dark:text-gray-300 truncate">#{{ $_tag->name }}</a>@endforeach
</div>
@endif
@include('partials.ad-zone', ['position' => 'sidebar'])
{{-- Poll widgets set to "Sidebar (all pages)". --}}
@foreach(\App\Models\Core\Widget::forPosition('sidebar')->where('type', 'voting_poll') as $_widget)
    @include('partials._widget', ['widget' => $_widget, 'data' => []])
@endforeach
@include('homepage._trending', ['trending' => $_read])
@if($_popular->isNotEmpty())
<div class="{{ $_box }}">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-2">Popular this week</h2>
    <div class="flex flex-wrap gap-1.5">
        @foreach($_popular as $_tag)<a href="/hashtags/{{ $_tag->slug }}" class="px-3 py-1 rounded-full text-xs font-medium bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300">#{{ $_tag->name }}</a>@endforeach
    </div>
</div>
@endif
