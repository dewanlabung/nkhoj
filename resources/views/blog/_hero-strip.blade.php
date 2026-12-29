{{--
  Magazine-style top stories: one large feature card + up to two smaller
  cards beside it. Blog hub only — do not share with homepage/_hero_strip
  (the main homepage keeps its current layout untouched).
  $topStories - Collection of Post (withoutBody, author+category loaded)
--}}
@if($topStories->isNotEmpty())
<div class="flex flex-col sm:flex-row gap-3 mb-6">
    @php $lead = $topStories->first(); @endphp
    <div class="sm:flex-[2] min-w-0">
        <a href="/posts/{{ $lead->slug }}" class="group relative rounded-2xl overflow-hidden flex flex-col justify-end p-5 min-h-[260px] sm:min-h-[360px] bg-gradient-to-br from-brand-500 to-indigo-800">
            @if($lead->thumbnail_url)
            <img src="{{ $lead->thumbnail_url }}" alt="" class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
            @endif
            <span class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/30 to-transparent"></span>
            @if($lead->category)
            <span class="relative inline-block w-fit text-xs px-2 py-0.5 rounded-full font-semibold text-white mb-2" style="background-color: {{ $lead->category->color ?? '#6366f1' }}">{{ $lead->category->displayName() }}</span>
            @endif
            <h2 class="relative font-bold text-white text-xl leading-snug font-nepali line-clamp-2">{{ $lead->title }}</h2>
            <span class="relative text-xs text-white/70 mt-1.5 flex items-center gap-3">
                <span>{{ $lead->author->name }} · {{ $lead->published_at?->diffForHumans() }}</span>
                <span class="ml-auto flex items-center gap-2">
                    <span>💬 {{ number_format($lead->comments_count ?? 0) }}</span>
                    <span>👁 {{ number_format($lead->view_count) }}</span>
                </span>
            </span>
        </a>
    </div>
    @if($topStories->count() > 1)
    <div class="flex flex-row sm:flex-col gap-3 sm:flex-1 min-w-0 overflow-x-auto scrollbar-hide snap-x">
        @foreach($topStories->slice(1) as $i => $story)
        <a href="/posts/{{ $story->slug }}" class="group relative rounded-2xl overflow-hidden flex flex-col justify-end p-4 w-3/4 sm:w-full flex-shrink-0 sm:flex-1 min-h-[160px] snap-start bg-gradient-to-br {{ $i === 0 ? 'from-teal-600 to-cyan-800' : 'from-orange-600 to-pink-800' }}">
            @if($story->thumbnail_url)
            <img src="{{ $story->thumbnail_url }}" alt="" loading="lazy" class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
            @endif
            <span class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/30 to-transparent"></span>
            @if($story->category)
            <span class="relative text-xs text-white/80 font-nepali">{{ $story->category->displayName() }}</span>
            @endif
            <h3 class="relative font-bold text-white text-sm leading-snug font-nepali line-clamp-2">{{ $story->title }}</h3>
            <span class="relative text-xs text-white/70 mt-1 flex items-center gap-2">
                <span>{{ $story->author->name }} · {{ $story->published_at?->diffForHumans() }}</span>
                <span class="ml-auto">👁 {{ number_format($story->view_count) }}</span>
            </span>
        </a>
        @endforeach
    </div>
    @endif
</div>
@endif
