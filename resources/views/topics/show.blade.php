@extends('layouts.app')
@section('shell', 'left')
@php
    $__seo = app(\App\Services\SeoHelper::class);
    $__topicName = $topic->displayName();
@endphp
@section('title', $__seo->title('category', ['category' => $__topicName]))
@section('description', $topic->description ?: $__seo->description('category', ['category' => $__topicName]))

@section('content')
@php $activeTab = request('tab', 'posts'); @endphp
<div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
    <div class="lg:col-span-2">
        {{-- Header --}}
        <div class="flex items-start justify-between gap-3 mb-4">
            <div class="flex items-center gap-3">
                <span class="w-12 h-12 rounded-xl flex items-center justify-center text-2xl flex-shrink-0"
                    style="background: {{ $topic->color ?? '#6366f1' }}22;">{{ $topic->icon ?: '#' }}</span>
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $topic->displayName() }}</h1>
                    <p class="text-sm text-gray-400">{{ $topic->followers_count ?? $topic->followers()->count() }} followers · {{ $posts->total() }} posts</p>
                </div>
            </div>
            @auth
            <div class="flex items-center gap-2 flex-shrink-0">
                <form method="POST" action="/topics/{{ $topic->id }}/follow">
                    @csrf
                    <button class="flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold {{ $following ? 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' : 'bg-brand-500 hover:bg-brand-600 text-white' }}">
                        {{ $following ? '✓ Following' : '+ Follow' }}
                    </button>
                </form>
                <form method="POST" action="/topics/{{ $topic->id }}/mute">
                    @csrf
                    <button title="{{ $isMuted ? 'Unmute' : 'Mute' }}" class="w-9 h-9 flex items-center justify-center rounded-lg border border-gray-200 dark:border-gray-600 text-gray-500">
                        @if($isMuted)
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.25 9.75L19.5 12m0 0l2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25M15 9.75a3 3 0 00-6 0v4.5a3 3 0 006 0v-1.5"/></svg>
                        @else
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                        @endif
                    </button>
                </form>
            </div>
            @endauth
        </div>

        @if($topic->children->isNotEmpty())
        <div class="flex flex-wrap gap-2 mb-5">
            @foreach($topic->children as $child)
            <a href="/topics/{{ $child->slug }}" class="text-xs font-semibold px-3 py-1 rounded-full"
                style="background: {{ $child->color ?? $topic->color ?? '#6366f1' }}1a; color: {{ $child->color ?? $topic->color ?? '#6366f1' }}">{{ $child->icon }} {{ $child->displayName() }}</a>
            @endforeach
        </div>
        @endif

        @if($topic->slug === 'visa-guide')
        <div class="flex flex-wrap gap-2 mb-4">
            <a href="/visa" class="px-4 py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold">मेरो भिसा सेन्टर</a>
            <a href="/visa/test/profile" class="px-4 py-2 rounded-lg border border-gray-200 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">प्रोफाइल सर्वे</a>
            <a href="/ask-question" class="px-4 py-2 rounded-lg border border-gray-200 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">प्रश्न सोध्ने</a>
        </div>
        <div class="mb-4">@include('visa._notices', ['notices' => $visaNotices, 'card' => 'bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 p-4'])</div>
        @endif

        {{-- Tabs --}}
        <div class="flex gap-1 overflow-x-auto bg-gray-100 dark:bg-gray-800 p-1 rounded-xl mb-5">
            <a href="?tab=posts" class="flex-1 text-center py-1.5 text-sm font-medium rounded-lg transition-colors {{ $activeTab === 'posts' ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">
                Articles ({{ $posts->total() }})
            </a>
            <a href="?tab=questions" class="flex-1 text-center py-1.5 text-sm font-medium rounded-lg transition-colors {{ $activeTab === 'questions' ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">
                Questions ({{ $questions->total() }})
            </a>
            <a href="?tab=polls" class="flex-1 whitespace-nowrap text-center px-2 py-1.5 text-sm font-medium rounded-lg transition-colors {{ $activeTab === 'polls' ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">
                Polls ({{ $polls->count() }})
            </a>
            <a href="?tab=events" class="flex-1 text-center py-1.5 text-sm font-medium rounded-lg transition-colors {{ $activeTab === 'events' ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">
                Events ({{ $events->total() }})
            </a>
            <a href="?tab=reels" class="flex-1 text-center py-1.5 text-sm font-medium rounded-lg transition-colors {{ $activeTab === 'reels' ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">
                Reels ({{ $reels->total() }})
            </a>
            <a href="?tab=recipes" class="flex-1 text-center py-1.5 text-sm font-medium rounded-lg transition-colors {{ $activeTab === 'recipes' ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">
                Recipes ({{ $recipes->total() }})
            </a>
        </div>

        @if($activeTab === 'posts')
        <div class="flex gap-1 mb-4 text-sm font-medium">
            <a href="?sort=latest" class="px-3 py-1 rounded-full {{ $sort === 'latest' ? 'bg-brand-50 dark:bg-brand-900/20 text-brand-600' : 'text-gray-500' }}">Latest</a>
            <a href="?sort=top" class="px-3 py-1 rounded-full {{ $sort === 'top' ? 'bg-brand-50 dark:bg-brand-900/20 text-brand-600' : 'text-gray-500' }}">Top</a>
        </div>

        @auth
        @if($canPost)
        <a href="/posts/create?category_id={{ $topic->id }}" class="flex items-center gap-3 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4 mb-5 hover:border-brand-300 transition-colors">
            <span class="w-9 h-9 rounded-full bg-gray-200 dark:bg-gray-700 flex-shrink-0"></span>
            <span class="text-sm text-gray-400">What is on your mind?</span>
        </a>
        @endif
        @endauth

        <div class="space-y-5">
            @forelse($posts as $post)
            <article class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm hover:shadow-md transition-shadow p-5 flex gap-4">
                @if($post->thumbnail_url)
                <a href="/posts/{{ $post->slug }}" class="flex-shrink-0">
                    <img src="{{ $post->thumbnail_url }}" alt="" class="w-28 h-20 object-cover rounded-lg" loading="lazy">
                </a>
                @endif
                <div class="flex-1 min-w-0">
                    <h3 class="font-semibold text-gray-900 dark:text-white hover:text-brand-600 transition-colors line-clamp-2 mb-1">
                        <a href="/posts/{{ $post->slug }}">{{ $post->title }}</a>
                    </h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400 line-clamp-2 mb-2">{{ $post->excerpt }}</p>
                    <div class="flex items-center gap-2 text-xs text-gray-400">
                        <span>{{ $post->author->name ?? '' }}</span>
                        <span>·</span>
                        <span>{{ $post->published_at->diffForHumans() }}</span>
                        @if($post->category_id !== $topic->id)
                        <span>·</span>
                        <a href="/topics/{{ $post->category->slug }}" class="font-medium" style="color: {{ $post->category->color ?? '#6366f1' }}">{{ $post->category->displayName() }}</a>
                        @endif
                    </div>
                </div>
            </article>
            @empty
            <div class="text-center py-16 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700">
                <p class="text-gray-400">No articles in this topic yet.</p>
            </div>
            @endforelse
        </div>
        <div class="mt-6">{{ $posts->appends(['tab' => 'posts'])->links() }}</div>
        @endif

        @if($activeTab === 'questions')
        <div class="space-y-4">
            @forelse($questions as $q)
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5 flex gap-4 hover:shadow-md transition-shadow">
                <div class="flex flex-col items-center gap-3 flex-shrink-0 text-center w-12">
                    <div class="text-sm font-bold {{ $q->votes > 0 ? 'text-brand-600' : 'text-gray-500 dark:text-gray-400' }}">
                        {{ $q->votes }}<span class="block text-[10px] font-normal text-gray-400">votes</span>
                    </div>
                    <div class="text-sm font-bold {{ $q->best_answer_id ? 'text-green-500' : 'text-gray-500 dark:text-gray-400' }}">
                        {{ $q->answers_count }}<span class="block text-[10px] font-normal text-gray-400">answers</span>
                    </div>
                </div>
                <div class="flex-1 min-w-0">
                    <a href="/questions/{{ $q->slug }}" class="text-base font-semibold text-gray-900 dark:text-white hover:text-brand-600 leading-snug block mb-1">{{ $q->title }}</a>
                    @if($q->content)<p class="text-sm text-gray-500 dark:text-gray-400 line-clamp-2 mb-2">{{ strip_tags($q->content) }}</p>@endif
                    <div class="flex items-center gap-2 text-xs text-gray-400">
                        @if($q->best_answer_id)
                        <span class="px-2 py-0.5 bg-green-50 dark:bg-green-900/20 text-green-600 rounded-full font-medium flex items-center gap-1">
                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg> Answered
                        </span>
                        @endif
                        <span>{{ $q->is_anonymous ? 'Anonymous' : ($q->user->name ?? '') }}</span>
                        <span>·</span><span>{{ $q->created_at->diffForHumans() }}</span>
                        <span>·</span><span>{{ $q->views_count }} views</span>
                    </div>
                </div>
            </div>
            @empty
            <div class="text-center py-16 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700">
                <p class="text-gray-400">No questions in this topic yet.</p>
                <a href="/ask-question" class="inline-block mt-3 px-4 py-2 bg-brand-500 text-white text-sm font-semibold rounded-xl hover:bg-brand-600 transition-colors">Ask the first question</a>
            </div>
            @endforelse
        </div>
        <div class="mt-6">{{ $questions->appends(['tab' => 'questions'])->links() }}</div>
        @endif

        @if($activeTab === 'polls')
        <div class="space-y-4">
            @forelse($polls as $poll)
                @include('partials.poll-card', ['poll' => $poll])
            @empty
            <div class="text-center py-16 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700"><p class="text-gray-400">No polls in this topic yet.</p></div>
            @endforelse
        </div>
        @endif

        @if($activeTab === 'events')
        <div class="space-y-4">
            @forelse($events as $event)
            <a href="/events/{{ $event->slug }}" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm hover:shadow-md transition-shadow p-5 flex gap-4">
                <div class="w-24 h-20 rounded-lg bg-gray-100 dark:bg-gray-700 flex items-center justify-center text-2xl flex-shrink-0 overflow-hidden">
                    @if($event->thumbnail_url)<img src="{{ $event->thumbnail_url }}" alt="" class="w-full h-full object-cover">@else📅@endif
                </div>
                <div class="flex-1 min-w-0">
                    <h3 class="font-semibold text-gray-900 dark:text-white line-clamp-1 mb-1">{{ $event->title }}</h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400 line-clamp-2 mb-2">{{ $event->description }}</p>
                    <div class="flex items-center gap-2 text-xs text-gray-400">
                        <span>{{ $event->starts_at?->format('M j, Y') }}</span>
                        @if($event->going_count || $event->interested_count)<span>·</span><span>{{ $event->going_count + $event->interested_count }} interested</span>@endif
                    </div>
                </div>
            </a>
            @empty
            <div class="text-center py-16 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700">
                <p class="text-gray-400">No events in this topic yet.</p>
            </div>
            @endforelse
        </div>
        <div class="mt-6">{{ $events->appends(['tab' => 'events'])->links() }}</div>
        @endif

        @if($activeTab === 'reels')
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
            @forelse($reels as $reel)
            <a href="/reels#{{ $reel->id }}" class="block">
                <div class="aspect-[9/16] rounded-xl bg-gray-900 flex items-center justify-center text-3xl overflow-hidden">
                    @if($reel->thumbnail_url)<img src="{{ $reel->thumbnail_url }}" alt="" class="w-full h-full object-cover">@else🎬@endif
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1.5 truncate">{{ $reel->title ?: $reel->description }}</p>
            </a>
            @empty
            <div class="col-span-full text-center py-16 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700">
                <p class="text-gray-400">No reels in this topic yet.</p>
            </div>
            @endforelse
        </div>
        <div class="mt-6">{{ $reels->appends(['tab' => 'reels'])->links() }}</div>
        @endif

        @if($activeTab === 'recipes')
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
            @forelse($recipes as $recipe)
            <a href="/recipe/{{ $recipe->slug }}" class="block">
                <div class="aspect-square rounded-xl bg-gray-100 dark:bg-gray-700 flex items-center justify-center text-2xl overflow-hidden">
                    @if($recipe->thumbnail_url)<img src="{{ $recipe->thumbnail_url }}" alt="" class="w-full h-full object-cover">@else🍽️@endif
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1.5 truncate">{{ $recipe->title }}</p>
            </a>
            @empty
            <div class="col-span-full text-center py-16 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700">
                <p class="text-gray-400">No recipes in this topic yet.</p>
            </div>
            @endforelse
        </div>
        <div class="mt-6">{{ $recipes->appends(['tab' => 'recipes'])->links() }}</div>
        @endif
    </div>

    <aside class="space-y-6">
        @include('partials.ad-zone', ['position' => 'sidebar'])
        @include('partials.widget-zone', ['position' => 'category_page'])
        @if($members->isNotEmpty())
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
            <h3 class="font-bold text-gray-900 dark:text-white text-sm mb-4">Active Members</h3>
            <div class="space-y-3">
                @foreach($members as $m)
                <div class="flex items-center gap-2">
                    <img src="{{ $m->author->avatar_url ?? 'https://ui-avatars.com/api/?name='.urlencode($m->author->name ?? '?').'&size=40&background=random' }}" class="w-8 h-8 rounded-full object-cover flex-shrink-0" alt="">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-gray-800 dark:text-white truncate">{{ $m->author->name ?? 'Member' }}</p>
                        <p class="text-xs text-gray-400">{{ $m->total }} post{{ $m->total === 1 ? '' : 's' }}</p>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @endif

        @if($related->isNotEmpty())
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
            <h3 class="font-bold text-gray-900 dark:text-white text-sm mb-4">Related Topics</h3>
            <div class="space-y-1">
                @foreach($related as $rel)
                <a href="/topics/{{ $rel->slug }}" class="flex justify-between items-center py-2 text-sm text-gray-600 dark:text-gray-400 hover:text-brand-600 transition-colors border-b border-gray-50 dark:border-gray-700 last:border-0">
                    <span>{{ $rel->icon }} {{ $rel->displayName() }}</span>
                    <span class="text-xs text-gray-400">{{ $rel->followers_count }} followers</span>
                </a>
                @endforeach
            </div>
        </div>
        @endif

        <a href="/topics" class="w-full flex items-center justify-center gap-2 py-3 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-200 font-semibold text-sm rounded-xl transition-colors block hover:border-brand-300">
            All Topics
        </a>
    </aside>
</div>
@endsection
