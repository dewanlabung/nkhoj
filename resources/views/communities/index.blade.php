@extends('layouts.app')
@section('shell', 'off')
@section('title', 'Communities – Nkhoj')

@section('content')
<div class="relative rounded-2xl overflow-hidden mb-8" style="background:linear-gradient(135deg,#059669 0%,#0d9488 50%,#0891b2 100%)">
    <div class="relative px-6 py-10 text-white">
        <p class="text-emerald-200 text-sm font-semibold uppercase tracking-widest mb-2">Find Your People</p>
        <h1 class="text-3xl md:text-4xl font-black mb-3">Communities</h1>
        <p class="text-emerald-100 text-sm mb-6 max-w-lg">Join groups built around the topics you care about, or start your own.</p>
        <form method="GET" action="/communities" class="flex gap-2 max-w-xl">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="text" name="q" value="{{ $search }}" placeholder="Search communities…"
                   class="flex-1 px-4 py-2.5 rounded-xl text-gray-900 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-white/50">
            <button class="px-5 py-2.5 bg-white/20 hover:bg-white/30 backdrop-blur rounded-xl text-sm font-bold transition-colors">Search</button>
        </form>
    </div>
</div>

<div class="flex gap-6">
    <aside class="hidden lg:block w-56 flex-shrink-0 space-y-6">
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-4">
            <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">Topics</p>
            <div class="space-y-1">
                <a href="/communities?tab={{ $tab }}" class="block px-3 py-2 rounded-lg text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-750 transition-colors">All Topics</a>
                @foreach($topics as $t)
                    <a href="/communities?tab={{ $tab }}&topic={{ $t->id }}" class="block px-3 py-2 rounded-lg text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-750 transition-colors">{{ $t->name_en }}</a>
                @endforeach
            </div>
        </div>
        @auth
        <a href="/communities/create" class="block w-full text-center py-3 rounded-2xl font-bold text-white text-sm transition-all"
           style="background:linear-gradient(135deg,#059669,#0d9488)">+ Create Community</a>
        @endauth
    </aside>

    <div class="flex-1 min-w-0">
        <div class="flex items-center gap-1 mb-5 bg-white dark:bg-gray-800 rounded-2xl p-1.5 shadow-sm">
            @foreach(['all' => 'All', 'featured' => 'Featured', 'mine' => 'My Communities'] as $key => $label)
                @if($key !== 'mine' || auth()->check())
                <a href="/communities?tab={{ $key }}{{ $search ? '&q='.urlencode($search) : '' }}"
                   class="flex-1 text-center py-2 rounded-xl text-sm font-semibold transition-colors {{ $tab === $key ? 'bg-emerald-500 text-white shadow-sm' : 'text-gray-600 dark:text-gray-400 hover:bg-gray-50 dark:hover:bg-gray-700' }}">
                    {{ $label }}
                </a>
                @endif
            @endforeach
            @auth
            <a href="/communities/create" class="ml-1 px-4 py-2 rounded-xl text-sm font-bold text-white hidden md:block"
               style="background:linear-gradient(135deg,#059669,#0d9488)">+ Create</a>
            @endauth
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            @forelse($communities as $c)
            <a href="/communities/{{ $c->slug }}" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-4 flex gap-3 hover:shadow-md transition-shadow">
                @if($c->cover_url)
                <img src="{{ $c->cover_url }}" class="w-16 h-16 rounded-xl object-cover flex-shrink-0">
                @else
                <div class="w-16 h-16 rounded-xl flex-shrink-0 flex items-center justify-center text-3xl text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">👥</div>
                @endif
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <p class="font-bold text-gray-900 dark:text-white truncate">{{ $c->name }}</p>
                        @if($c->privacy !== 'public')
                        <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                        @endif
                    </div>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">{{ $c->members_count }} members @if($c->topic) · {{ $c->topic->name_en }} @endif</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 line-clamp-2">{{ $c->description }}</p>
                </div>
            </a>
            @empty
            <div class="col-span-2 text-center py-16 text-gray-400 dark:text-gray-500">
                <p class="text-sm">No communities yet.</p>
                @auth<a href="/communities/create" class="text-emerald-600 text-sm font-semibold">Start the first one →</a>@endauth
            </div>
            @endforelse
        </div>

        <div class="mt-6">{{ $communities->links() }}</div>
    </div>
</div>
@endsection
