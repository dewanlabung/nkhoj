@extends('layouts.app')
@section('shell', 'left')
@section('title', $recipe->title . ' – Nkhoj Recipes')
@section('description', Str::limit(strip_tags($recipe->description ?? ''), 155))
@php
    $__recipeKeywords = collect([$recipe->topic?->name_en, $recipe->cuisine_type, $recipe->meal_type])
        ->merge($recipe->tags->pluck('name'))
        ->filter()->unique()->implode(', ');
@endphp
@section('keywords', $__recipeKeywords)

@push('head')
<meta property="og:title" content="{{ $recipe->title }}">
<meta property="og:type" content="article">
<meta property="og:url" content="{{ url('/recipe/' . $recipe->slug) }}">
@if($recipe->thumbnail_url)<meta property="og:image" content="{{ $recipe->thumbnail_url }}">@endif
@if($recipe->description)<meta property="og:description" content="{{ Str::limit(strip_tags($recipe->description), 160) }}">@endif
<meta property="og:site_name" content="Nkhoj">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $recipe->title }}">
@if($recipe->description)<meta name="twitter:description" content="{{ Str::limit(strip_tags($recipe->description), 160) }}">@endif
@if($recipe->thumbnail_url)<meta name="twitter:image" content="{{ $recipe->thumbnail_url }}">@endif
<script type="application/ld+json">
{
    "@context": "https://schema.org",
    "@type": "Recipe",
    "name": "{{ addslashes($recipe->title) }}",
    @if($recipe->description)"description": "{{ addslashes(strip_tags($recipe->description)) }}",@endif
    @if($recipe->thumbnail_url)"image": ["{{ $recipe->thumbnail_url }}"],@endif
    @if($recipe->prep_time)"prepTime": "{{ addslashes($recipe->prep_time) }}",@endif
    @if($recipe->cook_time)"cookTime": "{{ addslashes($recipe->cook_time) }}",@endif
    @if($recipe->servings)"recipeYield": "{{ addslashes($recipe->servings) }}",@endif
    @if($__recipeKeywords)"keywords": "{{ addslashes($__recipeKeywords) }}",@endif
    "author": { "@type": "Person", "name": "{{ addslashes($recipe->user->name) }}" },
    "datePublished": "{{ $recipe->created_at->toIso8601String() }}",
    "url": "{{ url('/recipe/' . $recipe->slug) }}"
}
</script>
@endpush

@section('content')
@php $reviews = $ratings->filter(fn ($r) => filled($r->review)); @endphp
<div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
<div class="lg:col-span-2">
    <nav class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400 mb-6">
        <a href="/recipe" class="hover:text-brand-500">Recipes</a>
        @if($recipe->cuisine_type)<span>/</span><a href="/recipe?cuisine={{ urlencode($recipe->cuisine_type) }}" class="hover:text-brand-500">{{ $recipe->cuisine_type }}</a>@endif
        <span>/</span><span class="text-gray-700 dark:text-gray-300 truncate">{{ $recipe->title }}</span>
    </nav>

    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm overflow-hidden mb-6">
        @if($recipe->thumbnail_url)
        <div class="relative aspect-video overflow-hidden">
            <img src="{{ $recipe->thumbnail_url }}" class="w-full h-full object-cover" alt="{{ $recipe->title }}">
        </div>
        @endif

        <div class="p-6 md:p-8">
            {{-- Badges --}}
            <div class="flex flex-wrap items-center gap-2 mb-4">
                @if($recipe->cuisine_type)<span class="px-3 py-1 rounded-full text-xs font-bold bg-orange-50 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400">{{ $recipe->cuisine_type }}</span>@endif
                @if($recipe->meal_type)<span class="px-3 py-1 rounded-full text-xs font-bold bg-pink-50 dark:bg-pink-900/30 text-pink-600 dark:text-pink-400 capitalize">{{ $recipe->meal_type }}</span>@endif
                @if($recipe->difficulty)<span class="px-3 py-1 rounded-full text-xs font-bold {{ $recipe->difficulty_color }}">{{ ucfirst($recipe->difficulty) }}</span>@endif
                @if($recipe->topic)<a href="/topics/{{ $recipe->topic->slug }}" class="px-3 py-1 rounded-full text-xs font-bold bg-brand-50 dark:bg-brand-900/30 text-brand-600 dark:text-brand-400">{{ $recipe->topic->icon }} {{ $recipe->topic->name_en }}</a>@endif
            </div>

            <h1 class="text-2xl md:text-3xl font-black text-gray-900 dark:text-white mb-2">{{ $recipe->title }}</h1>
            @if($recipe->description)<p class="text-sm text-gray-500 dark:text-gray-400 mb-5">{{ $recipe->description }}</p>@endif

            <div class="flex items-center gap-2 mb-6">
                @if($recipe->user->avatar_url)
                    <img src="{{ $recipe->user->avatar_url }}" class="w-8 h-8 rounded-full object-cover">
                @else
                    <div class="w-8 h-8 rounded-full bg-orange-500 flex items-center justify-center text-white text-sm font-bold">{{ strtoupper(substr($recipe->user->name, 0, 1)) }}</div>
                @endif
                <div>
                    <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $recipe->user->name }}</p>
                    <p class="text-xs text-gray-400">{{ $recipe->created_at->diffForHumans() }}</p>
                </div>
                @if(auth()->check() && auth()->id() === $recipe->user_id)
                <a href="/recipe/{{ $recipe->id }}/edit" class="ml-auto text-xs font-semibold text-brand-600 hover:text-brand-700">Edit Recipe</a>
                @endif
            </div>

            {{-- Recipe info cards --}}
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
                @if($recipe->prep_time)
                <div class="bg-orange-50 dark:bg-orange-900/20 rounded-xl p-3">
                    <p class="text-xs font-semibold text-orange-500 mb-1">⏱ Prep</p>
                    <p class="font-bold text-gray-900 dark:text-white text-sm">{{ $recipe->prep_time }}</p>
                </div>
                @endif
                @if($recipe->cook_time)
                <div class="bg-red-50 dark:bg-red-900/20 rounded-xl p-3">
                    <p class="text-xs font-semibold text-red-500 mb-1">🔥 Cook</p>
                    <p class="font-bold text-gray-900 dark:text-white text-sm">{{ $recipe->cook_time }}</p>
                </div>
                @endif
                @if($recipe->servings)
                <div class="bg-pink-50 dark:bg-pink-900/20 rounded-xl p-3">
                    <p class="text-xs font-semibold text-pink-500 mb-1">🍽️ Serves</p>
                    <p class="font-bold text-gray-900 dark:text-white text-sm">{{ $recipe->servings }}</p>
                </div>
                @endif
                @if($recipe->ratings_count > 0)
                <div class="bg-yellow-50 dark:bg-yellow-900/20 rounded-xl p-3">
                    <p class="text-xs font-semibold text-yellow-600 mb-1">⭐ Rating</p>
                    <p class="font-bold text-gray-900 dark:text-white text-sm">{{ number_format($recipe->rating_avg, 1) }} ({{ $recipe->ratings_count }})</p>
                </div>
                @endif
            </div>

            {{-- Like + views --}}
            @auth
            <div class="flex items-center gap-3 mb-6" x-data="{ liked: {{ $isLiked ? 'true' : 'false' }}, count: {{ $recipe->likes_count }} }">
                <button @click="
                    fetch('/recipe/{{ $recipe->id }}/like', { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } })
                        .then(r => r.json()).then(d => { liked = d.liked; count = d.count; })
                "
                    class="flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-bold transition-colors"
                    :class="liked ? 'bg-red-50 text-red-500 dark:bg-red-900/30' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-red-50 hover:text-red-500'">
                    <svg class="w-4 h-4" :fill="liked ? 'currentColor' : 'none'" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                    <span x-text="count"></span>
                </button>
                <span class="text-xs text-gray-400">{{ number_format($recipe->views_count) }} views</span>
            </div>
            @endauth

            {{-- Recipe / Reviews tabs --}}
            <div x-data="{ tab: 'recipe' }" class="pt-6 border-t border-gray-100 dark:border-gray-700">
                <div class="flex gap-1 bg-gray-100 dark:bg-gray-700/50 rounded-xl p-1 mb-6 max-w-xs">
                    <button type="button" @click="tab = 'recipe'"
                        class="flex-1 text-center py-1.5 text-sm font-semibold rounded-lg transition-colors"
                        :class="tab === 'recipe' ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300'">Recipe</button>
                    <button type="button" @click="tab = 'reviews'"
                        class="flex-1 text-center py-1.5 text-sm font-semibold rounded-lg transition-colors"
                        :class="tab === 'reviews' ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300'">
                        Reviews @if($reviews->isNotEmpty())<span class="font-normal">({{ $reviews->count() }})</span>@endif
                    </button>
                </div>

                <div x-show="tab === 'recipe'">
                    {{-- Ingredients --}}
                    @if(!empty($recipe->ingredients))
                    <div class="mb-6">
                        <h4 class="text-sm font-bold text-gray-700 dark:text-gray-200 mb-3">🥕 Ingredients</h4>
                        <ul class="space-y-1.5">
                            @foreach($recipe->ingredients as $ing)
                            <li class="text-sm text-gray-700 dark:text-gray-300 flex gap-2">
                                <span class="text-brand-500">•</span>
                                @if(!empty($ing['amount']))<span class="font-semibold">{{ $ing['amount'] }}</span>@endif
                                <span>{{ $ing['item'] ?? '' }}</span>
                            </li>
                            @endforeach
                        </ul>
                    </div>
                    @endif

                    {{-- Instructions --}}
                    <div class="mb-6">
                        <h4 class="text-sm font-bold text-gray-700 dark:text-gray-200 mb-3">📝 Instructions</h4>
                        <div class="prose prose-sm dark:prose-invert max-w-none">
                            {!! $recipe->body !!}
                        </div>
                    </div>

                    {{-- Notes --}}
                    @if($recipe->notes)
                    <div class="mb-6 bg-amber-50 dark:bg-amber-900/20 border border-amber-100 dark:border-amber-800 rounded-xl p-4">
                        <h5 class="text-xs font-bold text-amber-700 dark:text-amber-400 uppercase tracking-wide mb-1">Tips & Notes</h5>
                        <p class="text-sm text-amber-800 dark:text-amber-300 whitespace-pre-line">{{ $recipe->notes }}</p>
                    </div>
                    @endif

                    {{-- Custom fields (Admin > Customization > Custom Fields) --}}
                    @if($customFields->isNotEmpty())
                    <div class="grid grid-cols-2 gap-3 text-sm mb-6">
                        @foreach($customFields as $field)
                        <div class="bg-gray-50 dark:bg-gray-700/40 rounded-xl p-3">
                            <p class="text-xs font-semibold text-gray-400 mb-1">{{ $field->label }}</p>
                            <p class="font-bold text-gray-900 dark:text-white text-sm">{{ $field->type === 'multiselect' ? str_replace(',', ', ', $field->value) : $field->value }}</p>
                        </div>
                        @endforeach
                    </div>
                    @endif

                    {{-- Tags --}}
                    @if($recipe->tags->isNotEmpty())
                    <div class="flex flex-wrap gap-1.5">
                        @foreach($recipe->tags as $tag)
                        <a href="/hashtags/{{ $tag->slug }}" class="px-2.5 py-1 bg-gray-50 dark:bg-gray-700 text-gray-600 dark:text-gray-300 text-xs font-semibold rounded-full hover:bg-gray-100 dark:hover:bg-gray-600 transition-colors">#{{ $tag->name }}</a>
                        @endforeach
                    </div>
                    @endif
                </div>

                <div x-show="tab === 'reviews'" x-cloak>
                    {{-- Rating + review widget --}}
                    @auth
                    <div class="bg-gray-50 dark:bg-gray-700/50 rounded-xl p-4 mb-6" x-data="{
                        rating: {{ $myRating->rating ?? 0 }},
                        review: @js($myRating->review ?? ''),
                        hover: 0,
                        sending: false,
                        done: false,
                        submit() {
                            if (!this.rating || this.sending) return;
                            this.sending = true;
                            this.done = false;
                            fetch('/recipe/{{ $recipe->id }}/rate', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                body: JSON.stringify({ rating: this.rating, review: this.review || null })
                            }).then(r => r.json()).then(() => { this.sending = false; this.done = true; })
                              .catch(() => { this.sending = false; });
                        }
                    }">
                        <p class="text-xs font-semibold text-gray-600 dark:text-gray-300 mb-2">{{ $myRating ? 'Update your rating' : 'Rate this recipe' }}</p>
                        <div class="flex items-center gap-1 mb-3">
                            <template x-for="i in [1,2,3,4,5]" :key="i">
                                <button type="button" @click="rating = i; done = false" @mouseenter="hover = i" @mouseleave="hover = 0"
                                    class="text-2xl leading-none transition-transform hover:scale-110" :class="(hover || rating) >= i ? 'text-yellow-400' : 'text-gray-300'">★</button>
                            </template>
                        </div>
                        <textarea x-model="review" @input="done = false" rows="2" maxlength="1000" placeholder="Share what you thought (optional)..."
                            class="w-full text-sm rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-800 dark:text-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-400 resize-none placeholder:text-gray-400"></textarea>
                        <div class="flex items-center gap-3 mt-2.5">
                            <button type="button" @click="submit()" :disabled="!rating || sending"
                                class="px-4 py-1.5 rounded-lg bg-brand-500 text-white text-xs font-bold disabled:opacity-40 disabled:cursor-not-allowed hover:bg-brand-600 transition-colors">
                                <span x-show="!sending">Submit</span>
                                <span x-show="sending" x-cloak>Saving…</span>
                            </button>
                            <span x-show="done" x-cloak x-transition class="text-xs text-green-600 font-medium">Thanks for your feedback!</span>
                        </div>
                    </div>
                    @endauth

                    {{-- Reviews list --}}
                    @if($reviews->isNotEmpty())
                    <div class="space-y-4">
                        @foreach($reviews as $r)
                        <div class="flex items-start gap-3">
                            @if($r->user->avatar_url)
                                <img src="{{ $r->user->avatar_url }}" class="w-9 h-9 rounded-full object-cover flex-shrink-0">
                            @else
                                <div class="w-9 h-9 rounded-full bg-orange-500 flex items-center justify-center text-white text-sm font-bold flex-shrink-0">{{ strtoupper(substr($r->user->name, 0, 1)) }}</div>
                            @endif
                            <div class="flex-1 min-w-0 bg-gray-50 dark:bg-gray-700/40 rounded-2xl rounded-tl-sm px-4 py-3">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 mb-1">
                                    <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ $r->user->name }}</span>
                                    <span class="text-yellow-400 text-xs tracking-tight" aria-hidden="true">{{ str_repeat('★', $r->rating) }}{{ str_repeat('☆', 5 - $r->rating) }}</span>
                                    <span class="text-xs text-gray-400">· {{ $r->created_at->diffForHumans() }}</span>
                                </div>
                                <p class="text-sm text-gray-700 dark:text-gray-300 whitespace-pre-line break-words">{{ $r->review }}</p>
                            </div>
                        </div>
                        @endforeach
                    </div>
                    @else
                    <p class="text-sm text-gray-400 text-center py-6">No reviews yet — be the first to share what you thought!</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Related recipes --}}
    @if($related->isNotEmpty())
    <div class="mb-6">
        <h3 class="font-bold text-gray-900 dark:text-white mb-3">You might also like</h3>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            @foreach($related as $r)
            <a href="/recipe/{{ $r->slug }}" class="group bg-white dark:bg-gray-800 rounded-2xl shadow-sm overflow-hidden hover:shadow-md transition-all">
                <div class="aspect-square bg-gray-100 dark:bg-gray-700 overflow-hidden">
                    @if($r->thumbnail_url)
                        <img src="{{ $r->thumbnail_url }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" alt="{{ $r->title }}">
                    @else
                        <div class="w-full h-full flex items-center justify-center text-3xl">🍽️</div>
                    @endif
                </div>
                <p class="p-2.5 text-xs font-semibold text-gray-900 dark:text-white line-clamp-2">{{ $r->title }}</p>
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>

<aside class="space-y-6">
    @if(isset($sidebarWidgets) && $sidebarWidgets->isNotEmpty())
        @foreach($sidebarWidgets as $widget)
            @include('partials._widget', ['widget' => $widget, 'data' => $widgetData ?? []])
        @endforeach
    @endif
</aside>
</div>
@endsection
