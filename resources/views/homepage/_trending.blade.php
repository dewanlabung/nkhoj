@if($trending->count())
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-bold text-gray-900 dark:text-white text-sm">Most read</h3>
        <a href="/trending" class="text-xs font-semibold text-brand-600">See all</a>
    </div>
    <ol class="space-y-3">
        @foreach($trending->take(3) as $i => $post)
        <li class="flex gap-3">
            <span class="text-lg font-black text-brand-500">{{ $i + 1 }}</span>
            <div class="min-w-0">
                <a href="/posts/{{ $post->slug }}" class="text-sm font-medium text-gray-800 dark:text-gray-200 hover:text-brand-600 line-clamp-2 font-nepali">{{ $post->title }}</a>
                <p class="text-xs text-gray-400">{{ number_format($post->view_count) }} views</p>
            </div>
        </li>
        @endforeach
    </ol>
</div>
@endif
