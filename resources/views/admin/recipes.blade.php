@extends('layouts.admin')
@section('title', 'Recipes')

@section('content')

@if(session('success'))
<div class="bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 text-green-700 dark:text-green-400 rounded-xl px-4 py-3 text-sm mb-5">{{ session('success') }}</div>
@endif

<div class="flex items-center justify-between mb-5">
    <div>
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">Recipes</h1>
        <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">{{ $recipes->total() }} total</p>
    </div>
    <form method="GET" action="/admin/recipes">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Search by title…"
               class="border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-brand-500">
    </form>
</div>

<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
    <div class="divide-y divide-gray-50 dark:divide-gray-700/50">
        @forelse($recipes as $recipe)
        <div class="px-5 py-3 flex items-center gap-3 hover:bg-gray-50 dark:hover:bg-gray-700/30 transition-colors">
            @if($recipe->thumbnail_url)
            <img src="{{ $recipe->thumbnail_url }}" alt="" class="w-12 h-12 rounded-lg object-cover flex-shrink-0 bg-gray-100 dark:bg-gray-700">
            @else
            <div class="w-12 h-12 rounded-lg flex-shrink-0 bg-gray-100 dark:bg-gray-700 flex items-center justify-center text-gray-300 dark:text-gray-500 text-xl">🍽️</div>
            @endif
            <div class="flex-1 min-w-0">
                <a href="/recipe/{{ $recipe->slug }}" target="_blank" class="font-semibold text-sm text-gray-900 dark:text-white hover:text-brand-600 truncate block">{{ $recipe->title }}</a>
                <p class="text-xs text-gray-400 dark:text-gray-500">
                    {{ $recipe->user->name ?? 'Unknown' }} ·
                    {{ $recipe->created_at->format('M j, Y') }}
                    @if($recipe->cuisine_type) · {{ $recipe->cuisine_type }} @endif
                </p>
            </div>
            <div class="flex items-center gap-4 flex-shrink-0 text-xs text-gray-400 dark:text-gray-500">
                <span>❤️ {{ $recipe->likes_count }}</span>
                <span>👁️ {{ $recipe->views_count }}</span>
            </div>
            <div class="flex items-center gap-2 flex-shrink-0">
                <form method="POST" action="/admin/recipes/{{ $recipe->id }}/toggle-published">
                    @csrf
                    <button type="submit"
                        class="px-2 py-0.5 text-xs font-semibold rounded-full transition {{ $recipe->is_published ? 'bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400' : 'bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400' }}">
                        {{ $recipe->is_published ? 'Published' : 'Hidden' }}
                    </button>
                </form>
                <form method="POST" action="/admin/recipes/{{ $recipe->id }}/toggle-featured">
                    @csrf
                    <button type="submit"
                        class="p-1.5 rounded-lg transition {{ $recipe->is_featured ? 'bg-amber-50 dark:bg-amber-900/20 text-amber-500 hover:bg-amber-100' : 'bg-gray-100 dark:bg-gray-700 text-gray-400 hover:bg-gray-200' }}"
                        title="{{ $recipe->is_featured ? 'Unfeature' : 'Feature' }}">
                        <svg class="w-3.5 h-3.5" fill="{{ $recipe->is_featured ? 'currentColor' : 'none' }}" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.196-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.783-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/></svg>
                    </button>
                </form>
                <form method="POST" action="/admin/recipes/{{ $recipe->id }}" onsubmit="return confirm('Delete this recipe permanently?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="p-1.5 rounded-lg bg-red-50 dark:bg-red-900/20 text-red-500 hover:bg-red-100 dark:hover:bg-red-900/40 transition">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                </form>
            </div>
        </div>
        @empty
        <div class="px-5 py-10 text-center text-gray-400 dark:text-gray-500 text-sm">No recipes yet.</div>
        @endforelse
    </div>
</div>

<div class="mt-5">{{ $recipes->links() }}</div>

@endsection
