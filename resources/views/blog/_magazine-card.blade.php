{{--
  Image-forward grid card for the blog hub's "Latest" feed: cover photo,
  category pill overlay, title, byline with comment + view counts.
  Blog hub only — a separate partial from blog/_post-card (which the
  homepage's editor's-pick "list" layout also includes), so this never
  changes anything outside /blog.
  $post - Post model (withoutBody, author+category loaded, comments_count)
--}}
<div class="group relative block rounded-xl overflow-hidden bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-sm hover:shadow-md transition-shadow">
    <a href="/posts/{{ $post->slug }}" class="absolute inset-0 z-[1]" aria-label="{{ $post->title }}"></a>
    <div class="relative" style="aspect-ratio:4/3; overflow:hidden;">
        @if($post->thumbnail_url)
        <img src="{{ $post->thumbnail_url }}" alt="{{ $post->title }}" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
        @else
        <div class="w-full h-full bg-gradient-to-br from-brand-100 to-indigo-100 dark:from-gray-700 dark:to-gray-800 flex items-center justify-center">
            <span class="text-3xl font-black text-brand-200 dark:text-gray-600">{{ strtoupper(substr($post->title, 0, 1)) }}</span>
        </div>
        @endif
        @if($post->category)
        <span class="absolute top-2 left-2 text-xs px-2 py-0.5 rounded-full font-semibold text-white" style="background-color: {{ $post->category->color ?? '#6366f1' }}">{{ $post->category->displayName() }}</span>
        @endif
    </div>
    <div class="absolute top-1.5 right-1.5 z-10 bg-black/30 hover:bg-black/50 rounded-full backdrop-blur-sm">
        <x-post-menu :post="$post" :light="true" />
    </div>
    <div class="p-3">
        <h3 class="font-bold text-sm text-gray-900 dark:text-white leading-snug font-nepali line-clamp-2 group-hover:text-brand-600 transition-colors">{{ $post->title }}</h3>
        <div class="flex items-center gap-1.5 mt-1.5 text-xs text-gray-400">
            <span class="font-semibold text-gray-500 dark:text-gray-400 truncate">{{ $post->author->name }}</span>
            <span class="ml-auto flex items-center gap-2 shrink-0">
                <span>💬 {{ number_format($post->comments_count ?? 0) }}</span>
                <span>👁 {{ number_format($post->view_count) }}</span>
            </span>
        </div>
    </div>
</div>
