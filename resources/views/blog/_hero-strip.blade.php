{{--
  Magazine-style top stories: one large feature card + up to four smaller
  cards in a 2x2 grid beside it. Blog hub only — do not share with
  homepage/_hero_strip (the main homepage keeps its current layout untouched).
  Cards fade only their bottom portion to black so the photo itself stays
  visible, not covered edge-to-edge.
  $topStories - Collection of Post (withoutBody, author+category loaded)
--}}
@if($topStories->isNotEmpty())
@php $lead = $topStories->first(); $rest = $topStories->slice(1)->values(); @endphp
<div class="grid grid-cols-1 lg:grid-cols-2 gap-3 mb-6">
    <div class="group relative rounded-2xl flex flex-col justify-end p-5 min-h-[320px] lg:min-h-[420px] bg-gradient-to-br from-brand-500 to-indigo-800">
        <a href="/posts/{{ $lead->slug }}" class="absolute inset-0 z-[1]" aria-label="{{ $lead->title }}"></a>
        <span class="absolute inset-0 overflow-hidden rounded-2xl">
        @if($lead->thumbnail_url)
        <img src="{{ $lead->thumbnail_url }}" alt="" class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
        @endif
        <span class="absolute inset-x-0 bottom-0 h-2/3 bg-gradient-to-t from-black/90 via-black/40 to-transparent"></span>
        </span>
        <div class="absolute top-2 right-2 z-10">
            <x-post-menu :post="$lead" :light="true" />
        </div>
        @if($lead->category)
        <span class="relative inline-block w-fit text-xs px-2 py-0.5 rounded-full font-semibold text-white mb-2" style="background-color: {{ $lead->category->color ?? '#6366f1' }}">{{ $lead->category->displayName() }}</span>
        @endif
        <h2 class="relative font-bold text-white text-xl lg:text-2xl leading-snug font-nepali line-clamp-2">{{ $lead->title }}</h2>
        <span class="relative text-xs text-white/80 mt-2 flex items-center gap-3">
            <span>{{ $lead->author->name }} · {{ $lead->published_at?->diffForHumans() }}</span>
            <span class="ml-auto flex items-center gap-2 shrink-0">
                <span>💬 {{ number_format($lead->comments_count ?? 0) }}</span>
                <span>👁 {{ number_format($lead->view_count) }}</span>
            </span>
        </span>
    </div>
    @if($rest->isNotEmpty())
    <div class="grid grid-cols-2 gap-3">
        @foreach($rest as $i => $story)
        <div class="group relative rounded-2xl flex flex-col justify-end p-3.5 min-h-[150px] lg:min-h-[200px] bg-gradient-to-br {{ ['from-teal-600 to-cyan-800', 'from-orange-600 to-pink-800', 'from-purple-600 to-indigo-900', 'from-rose-600 to-red-900'][$i % 4] }}">
        <a href="/posts/{{ $story->slug }}" class="absolute inset-0 z-[1]" aria-label="{{ $story->title }}"></a>
            <span class="absolute inset-0 overflow-hidden rounded-2xl">
        @if($story->thumbnail_url)
            <img src="{{ $story->thumbnail_url }}" alt="" loading="lazy" class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
            @endif
            <span class="absolute inset-x-0 bottom-0 h-3/4 bg-gradient-to-t from-black/90 via-black/40 to-transparent"></span>
        </span>
            <div class="absolute top-1.5 right-1.5 z-10">
                <x-post-menu :post="$story" :light="true" />
            </div>
            @if($story->category)
            <span class="relative inline-block w-fit text-[10px] px-1.5 py-0.5 rounded-full font-semibold text-white mb-1" style="background-color: {{ $story->category->color ?? '#6366f1' }}">{{ $story->category->displayName() }}</span>
            @endif
            <h3 class="relative font-bold text-white text-sm leading-snug font-nepali line-clamp-2">{{ $story->title }}</h3>
            <span class="relative text-[11px] text-white/70 mt-1">{{ $story->author->name }} · 👁 {{ number_format($story->view_count) }}</span>
        </div>
        @endforeach
    </div>
    @endif
</div>
@endif
