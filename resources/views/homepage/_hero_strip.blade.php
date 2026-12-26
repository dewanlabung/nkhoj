{{-- Magazine top: one large story; the next two beside it (desktop) or in a swipe row (phone) --}}
@if($heroStrip->count())
<div class="flex flex-col sm:flex-row gap-3 mb-5">
    @foreach([$heroStrip->take(1), $heroStrip->slice(1)->values()] as $column => $stories)
    @if($stories->count())
    <div class="{{ $column === 0 ? 'flex sm:flex-[2] min-w-0' : 'flex sm:flex-col gap-3 sm:flex-1 min-w-0 overflow-x-auto scrollbar-hide snap-x' }}">
        @foreach($stories as $i => $hero)
        <a href="/posts/{{ $hero->slug }}" class="group relative rounded-2xl overflow-hidden flex flex-col justify-end p-4 bg-gradient-to-br {{ $column === 0 ? 'from-brand-500 to-indigo-800 w-full min-h-[230px] sm:min-h-[292px]' : ($i === 0 ? 'from-teal-600 to-cyan-800' : 'from-orange-600 to-pink-800') . ' w-3/4 sm:w-full flex-shrink-0 sm:flex-shrink sm:flex-1 min-h-[140px] snap-start' }}">
            @if($hero->thumbnail_url)
            <img src="{{ $hero->thumbnail_url }}" alt="" @if($column) loading="lazy" @endif class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
            @endif
            <span class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/30 to-transparent"></span>
            @if($hero->category)
            <span class="relative text-xs text-white/80 font-nepali">{{ $hero->category->name_ne ?? $hero->category->name_en }}</span>
            @endif
            <h2 class="relative font-bold text-white leading-snug font-nepali line-clamp-2 {{ $column === 0 ? 'text-lg' : 'text-sm' }}">{{ $hero->title }}</h2>
            <span class="relative text-xs text-white/70 mt-1">{{ $hero->author->name }} · {{ $hero->published_at->diffForHumans() }}</span>
        </a>
        @endforeach
    </div>
    @endif
    @endforeach
</div>
@endif
