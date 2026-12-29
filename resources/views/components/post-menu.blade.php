{{--
  "..." action menu for a post: Edit/Delete for the author, Save/Report/Copy
  link for everyone else. Built against the app's existing polymorphic
  bookmark ("bookmarkable_type"/"bookmarkable_id") and content-report
  ("reportable_type"/"reportable_id") contracts, keyed here with type
  "post" — reusable for Question/Story later by passing their own model
  and a matching "type" string to those same /bookmarks/toggle and
  /report endpoints.
--}}
@props(['post'])
@php
$_isOwner = auth()->check() && auth()->id() === $post->author_id;
$_isSaved = auth()->check() && auth()->user()->bookmarks()
    ->where('bookmarkable_type', \App\Models\Blog\Post::class)
    ->where('bookmarkable_id', $post->id)->exists();
@endphp
<div class="relative" x-data="{
    open: false,
    saved: {{ $_isSaved ? 'true' : 'false' }},
    reporting: false,
    toggleSave() {
        fetch('/bookmarks/toggle', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
            body: JSON.stringify({ type: 'post', id: {{ $post->id }} })
        }).then(r => r.json()).then(d => { this.saved = d.saved; this.open = false; });
    },
    copyLink() {
        navigator.clipboard.writeText('{{ url('/posts/' . $post->slug) }}');
        this.open = false;
    },
    submitReport(reason) {
        fetch('/report', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
            body: JSON.stringify({ type: 'post', id: {{ $post->id }}, reason: reason })
        }).then(r => r.json()).then(d => { alert(d.message); this.reporting = false; this.open = false; });
    }
}" @click.outside="open = false; reporting = false">
    <button @click="open = !open" type="button" class="w-8 h-8 flex items-center justify-center rounded-full text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 hover:text-gray-600 dark:hover:text-gray-300 transition-colors" aria-label="More options">
        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path d="M10 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4z"/></svg>
    </button>

    <div x-show="open" x-cloak @click.stop
         class="absolute right-0 mt-1 w-52 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 py-1.5 z-20">

        <div x-show="!reporting">
            @if($_isOwner)
            <a href="/posts/{{ $post->id }}/edit" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                ✏️ Edit
            </a>
            <form method="POST" action="/posts/{{ $post->id }}" onsubmit="return confirm('Delete this post? This cannot be undone.');">
                @csrf @method('DELETE')
                <button type="submit" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20">
                    🗑️ Delete
                </button>
            </form>
            @else
            @auth
            <button @click="toggleSave()" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                <span x-text="saved ? '🔖 Saved' : '🔖 Save post'"></span>
            </button>
            @endauth
            <button @click="copyLink()" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                🔗 Copy link
            </button>
            @auth
            <button @click="reporting = true" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                🚩 Report post
            </button>
            @endauth
            @endif
        </div>

        <div x-show="reporting" x-cloak class="px-3 py-2">
            <p class="text-xs font-semibold text-gray-500 mb-1.5 px-1">Why are you reporting this?</p>
            @foreach(['spam' => 'Spam', 'misinformation' => 'Misinformation', 'hate_speech' => 'Hate speech', 'violence' => 'Violence', 'copyright' => 'Copyright', 'other' => 'Other'] as $key => $label)
            <button @click="submitReport('{{ $key }}')" type="button" class="w-full text-left px-2 py-1.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 rounded-lg">{{ $label }}</button>
            @endforeach
            <button @click="reporting = false" type="button" class="w-full text-left px-2 py-1.5 text-xs text-gray-400 hover:text-gray-600 mt-1">← Back</button>
        </div>
    </div>
</div>
