{{-- Community feed cards — rendered standalone for AJAX tab switching and infinite scroll --}}
@php $postsLayout = $postsLayout ?? 'list'; @endphp
<div id="posts-feed-list" class="grid grid-cols-1 {{ $postsLayout === 'grid' ? 'sm:grid-cols-2 lg:grid-cols-3' : '' }} gap-4">
    @php app(\App\Services\Badges\BadgeService::class)->preload($posts->pluck('author_id')); @endphp
    @forelse($posts as $post)
    @if($postsLayout === 'grid')
    <article class="relative bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm hover:shadow-md transition-shadow overflow-hidden">
        <a href="/posts/{{ $post->slug }}" class="group block">
            <div class="relative" style="aspect-ratio:16/9; overflow:hidden;">
                @if($post->thumbnail_url)
                <img src="{{ $post->thumbnail_url }}" loading="lazy" alt="" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                @else
                <div class="w-full h-full bg-gradient-to-br from-brand-100 to-indigo-100 flex items-center justify-center">
                    <span class="text-3xl font-black text-brand-200">{{ strtoupper(substr($post->title, 0, 1)) }}</span>
                </div>
                @endif
                @if($post->category)
                <div class="absolute top-2 left-2">
                    <span class="text-xs px-2 py-0.5 bg-brand-500 text-white rounded-full font-semibold font-nepali">{{ $post->category->name_ne ?? $post->category->name_en }}</span>
                </div>
                @endif
            </div>
            <div class="p-3">
                <h3 class="text-sm font-bold text-gray-900 dark:text-white group-hover:text-brand-600 transition-colors line-clamp-2 font-nepali leading-snug">{{ $post->title }}</h3>
                <div class="flex items-center gap-1.5 mt-1.5 text-xs text-gray-400">
                    @if(\App\Services\SiteOption::on('show_post_author'))<span class="truncate">{{ $post->author->name }}</span>@endif
                    @if(\App\Services\SiteOption::on('show_post_view_count'))<span>{{ number_format($post->view_count) }} views</span>@endif
                </div>
            </div>
        </a>
        <div class="absolute top-1.5 right-1.5">
            <x-post-menu :post="$post" :light="true" />
        </div>
    </article>
    @else
    <article class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
        <div class="flex items-center gap-3 p-4 pb-2">
            <a href="/profile/{{ $post->author->username }}" class="w-10 h-10 rounded-full overflow-hidden bg-brand-500 flex items-center justify-center text-white font-bold flex-shrink-0">
                @if($post->author->avatar_url)
                <img src="{{ $post->author->avatar_url }}" alt="{{ $post->author->name }}" loading="lazy" class="w-full h-full object-cover">
                @else
                {{ mb_strtoupper(mb_substr($post->author->name, 0, 1)) }}
                @endif
            </a>
            <div class="min-w-0">
                <div class="flex items-center gap-1.5 min-w-0">
                    <a href="/profile/{{ $post->author->username }}" class="text-sm font-bold text-gray-900 dark:text-white truncate">{{ $post->author->name }}</a>
                    <x-user-badges :user="$post->author" place="feed" :size="16" />
                </div>
                <p class="text-xs text-gray-500">{{ $post->published_at->diffForHumans() }}@if($post->category) · <a href="/topics/{{ $post->category->slug }}" class="font-nepali">{{ $post->category->name_ne ?? $post->category->name_en }}</a>@endif
                @if(!empty($followedTags) && ($_from = $post->tags->first(fn ($t) => in_array($t->id, $followedTags)))) · <a href="/hashtags/{{ $_from->slug }}" class="text-brand-600 font-semibold">#{{ $_from->name }}</a>@endif</p>
            </div>
            <x-post-menu :post="$post" class="ml-auto" />
        </div>
        <a href="/posts/{{ $post->slug }}" class="block">
            <div class="px-4 pb-3">
                <h3 class="font-bold text-gray-900 dark:text-white leading-snug font-nepali">{{ $post->title }}</h3>
                @if($post->excerpt)
                <p class="text-sm text-gray-600 dark:text-gray-300 mt-1 line-clamp-2 font-nepali">{{ $post->excerpt }}</p>
                @endif
            </div>
            @if($post->thumbnail_url)
            <img src="{{ $post->thumbnail_url }}" alt="" loading="lazy" class="w-full aspect-video object-cover">
            @endif
        </a>
        <div class="flex items-center gap-6 px-4 py-2 border-t border-gray-50 dark:border-gray-700 text-sm font-semibold text-gray-500">
            <a href="/posts/{{ $post->slug }}" class="py-1 hover:text-brand-600">Read</a>
            <a href="/posts/{{ $post->slug }}#comments" class="py-1 hover:text-brand-600">Comment</a>
            <button type="button" data-url="{{ url('/posts/' . $post->slug) }}" data-title="{{ $post->title }}" class="py-1 hover:text-brand-600"
                onclick="navigator.share ? navigator.share({ url: this.dataset.url, title: this.dataset.title }).catch(() => {}) : navigator.clipboard.writeText(this.dataset.url).then(() => this.textContent = 'Link copied')">Share</button>
            <span class="ml-auto text-xs font-normal">{{ number_format($post->view_count) }} views</span>
        </div>
    </article>
    @endif
    @empty
    <div class="text-center py-16 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700">
        <p class="text-gray-500 dark:text-gray-400 font-nepali">यस श्रेणीमा कुनै लेख छैन।</p>
    </div>
    @endforelse
</div>

<div hidden data-feed-meta data-has-more="{{ $posts->hasMorePages() ? 'true' : 'false' }}" data-current-page="{{ $posts->currentPage() }}"></div>

@if($posts->hasPages())
<noscript><div class="flex justify-center mt-8">{{ $posts->links() }}</div></noscript>
@endif
