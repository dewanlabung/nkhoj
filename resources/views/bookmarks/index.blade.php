@extends('layouts.app')

@section('title', 'Saved Items')

@section('content')
@php
$_viewer = auth()->user();
$_tabs = ['all' => 'All saved', 'post' => 'Articles', 'recipe' => 'Recipes', 'question' => 'Questions', 'event' => 'Events', 'poll' => 'Polls', 'page' => 'Pages'];
$_tab = 'shrink-0 px-4 py-2 text-sm font-medium border-b-2 whitespace-nowrap ';
$_on = 'border-brand-500 text-brand-600';
$_off = 'border-transparent text-gray-600 dark:text-gray-300';
@endphp
<div class="space-y-4">
    <div>
        <h1 class="font-bold text-xl text-gray-900 dark:text-white">Saved</h1>
        <p class="text-xs text-gray-500">Only you can see what you've saved</p>
    </div>

    <nav aria-label="Saved types" class="flex gap-1 overflow-x-auto border-b border-gray-200 dark:border-gray-700">
        @foreach($_tabs as $key => $label)
            <a href="/bookmarks?type={{ $key }}" class="{{ $_tab }}{{ $filter === $key && !request('collection') ? $_on : $_off }}">{{ $label }}</a>
        @endforeach
        @foreach($collections as $col)
            <a href="/bookmarks?collection={{ $col->id }}" class="{{ $_tab }}{{ request('collection') == $col->id ? $_on : $_off }}">📁 {{ $col->name }} ({{ $col->bookmarks_count }})</a>
        @endforeach
    </nav>

    <div x-data="{ open: false, name: '' }">
        <button type="button" @click="open = !open" class="text-xs text-brand-600 font-semibold">+ New collection</button>
        <div x-show="open" x-cloak class="flex flex-wrap gap-2 mt-2">
            <input x-model="name" type="text" maxlength="100" aria-label="Collection name" placeholder="e.g. Visa, Recipes…" class="px-3 py-1.5 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-800 dark:text-white rounded-lg min-w-0">
            <button type="button" class="px-3 py-1.5 bg-brand-500 text-white text-xs font-semibold rounded-lg" @click="
                if (!name.trim()) return;
                fetch('/bookmark-collections', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ name }) })
                    .then(r => r.ok ? location.reload() : alert('Could not create the collection.'));
            ">Create</button>
        </div>
    </div>

    @if($bookmarks->count())
    <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4 items-start">
        @foreach($bookmarks as $bookmark)
        @php
            $item = $bookmark->bookmarkable;
            $card = null;
            if ($item instanceof \App\Domains\Blog\Models\Poll) {
                $visible = $item->canBeSeenBy($_viewer);
            } elseif ($item instanceof \App\Domains\Blog\Models\Post) {
                $visible = $item->author_id === $_viewer->id || ($item->status === 'published' && $item->isVisibleTo($_viewer));
                $card = ['Article', '/posts/' . $item->slug, $item->title, $item->thumbnail_url];
            } elseif ($item instanceof \App\Domains\Recipes\Models\Recipe) {
                $visible = $item->is_published || $item->user_id === $_viewer->id;
                $card = ['Recipe', '/recipe/' . $item->slug, $item->title, $item->thumbnail_url];
            } elseif ($item instanceof \App\Domains\Events\Models\Event) {
                $visible = true;
                $card = ['Event', '/events/' . $item->slug, $item->title, $item->thumbnail_url];
            } elseif ($item instanceof \App\Domains\QnA\Models\Question) {
                $visible = true;
                $card = ['Question', '/questions/' . $item->slug, $item->title, $item->featured_image];
            } elseif ($item instanceof \App\Models\SocialPages\SocialPage) {
                $visible = true;
                $card = ['Page', '/pages/' . $item->slug, $item->name, $item->cover_url];
            } else {
                $visible = false;
            }
        @endphp
        <div data-saved>
            @if($visible && $item instanceof \App\Domains\Blog\Models\Poll)
                @include('partials.poll-card', ['poll' => $item])
            @else
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
                @if($visible)
                    @if($card[3])<a href="{{ $card[1] }}" tabindex="-1"><img src="{{ $card[3] }}" alt="" loading="lazy" class="w-full h-36 object-cover"></a>@endif
                    <div class="p-4">
                        <span class="text-xs font-semibold text-brand-600 uppercase">{{ $card[0] }}</span>
                        <a href="{{ $card[1] }}" class="block font-bold text-sm text-gray-900 dark:text-white mt-1 line-clamp-2 break-words">{{ $card[2] }}</a>
                    </div>
                @else
                    <p class="p-4 text-sm text-gray-500">This item is no longer available.</p>
                @endif
            </div>
            @endif
            <p class="flex justify-between gap-2 text-xs text-gray-400 mt-1 px-1">
                <span>Saved {{ $bookmark->created_at?->diffForHumans() }}</span>
                <button type="button" class="font-semibold text-gray-500 hover:text-red-600" onclick="unsave({{ $bookmark->id }}, this)">Remove</button>
            </p>
        </div>
        @endforeach
    </div>
    <div>{{ $bookmarks->links() }}</div>
    @else
    <div class="text-center py-16">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-1">{{ $filter === 'all' ? 'Save things for later' : 'Nothing saved here yet' }}</h2>
        <p class="text-gray-500 text-sm">Open the ⋯ menu on an article, recipe, event, question or poll and choose <strong>Save</strong>.</p>
    </div>
    @endif
</div>

<script>
function unsave(bookmarkId, btn) {
    if (!confirm('Remove from saved?')) return;
    fetch('/bookmarks/' + bookmarkId, {
        method: 'DELETE',
        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, Accept: 'application/json' },
    }).then(r => r.ok ? btn.closest('[data-saved]').remove() : alert('Could not remove it. Refresh the page and try again.'));
}
</script>
@endsection
