{{--
  "..." action menu for a post: Edit/Privacy/Copy link/Move to trash for the
  author, Save/Copy link/Report for everyone else (owner can Save too).
  Built against the app's existing polymorphic bookmark
  ("bookmarkable_type"/"bookmarkable_id"), content-report
  ("reportable_type"/"reportable_id") and shared audience/privacy
  (PATCH /privacy/post/{id}) contracts, keyed here with type "post" —
  reusable for Question/Story later by passing their own model and a
  matching "type" string to those same /bookmarks/toggle and /report
  endpoints. Delete is already a soft delete (Post uses SoftDeletes), so
  it recovers like Facebook's "Move to trash", not a permanent wipe.
  $light - true on a photo/gradient card background (white icon + dark menu).
--}}
@props(['post', 'light' => false])
@php
$_isOwner = auth()->check() && auth()->id() === $post->author_id;
$_isSaved = auth()->check() && auth()->user()->bookmarks()
    ->where('bookmarkable_type', \App\Models\Blog\Post::class)
    ->where('bookmarkable_id', $post->id)->exists();
@endphp
<div {{ $attributes->class(['relative']) }} x-data="{
    open: false,
    saved: {{ $_isSaved ? 'true' : 'false' }},
    reporting: false,
    settingPrivacy: false,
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
}" @click.outside="open = false; reporting = false; settingPrivacy = false">
    <button @click="open = !open" type="button"
        class="w-8 h-8 flex items-center justify-center rounded-full transition-colors {{ $light ? 'text-white hover:bg-white/20' : 'text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 hover:text-gray-600 dark:hover:text-gray-300' }}"
        aria-label="More options">
        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path d="M10 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4z"/></svg>
    </button>

    <div x-show="open" x-cloak @click.stop
         class="absolute right-0 mt-1 w-56 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 py-1.5 z-20">

        <div x-show="!reporting && !settingPrivacy">
            @if($_isOwner)
            <a href="/posts/{{ $post->id }}/edit" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                ✏️ Edit
            </a>
            <button @click="settingPrivacy = true" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                🔒 Edit privacy
            </button>
            @endif
            @auth
            <button @click="toggleSave()" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                <span x-text="saved ? '🔖 Saved' : '🔖 Save post'"></span>
            </button>
            @endauth
            <button @click="copyLink()" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                🔗 Copy link
            </button>
            @if($_isOwner)
            <form method="POST" action="/posts/{{ $post->id }}" onsubmit="return confirm('Move this post to trash? This cannot be undone from here.');">
                @csrf @method('DELETE')
                <button type="submit" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20">
                    🗑️ Move to trash
                </button>
            </form>
            @else
            @auth
            <button @click="reporting = true" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                🚩 Report post
            </button>
            @endauth
            @endif
        </div>

        @if($_isOwner)
        <div x-show="settingPrivacy" x-cloak class="px-3 py-2">
            <p class="text-xs font-semibold text-gray-500 mb-1.5 px-1">Who can see this post?</p>
            @foreach(['public' => 'Public', 'friends' => 'Friends', 'only_me' => 'Only me'] as $value => $label)
            <form method="POST" action="/privacy/post/{{ $post->id }}">
                @csrf @method('PATCH')
                <input type="hidden" name="visibility" value="{{ $value }}">
                <button type="submit" class="w-full text-left px-2 py-1.5 text-sm rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center justify-between {{ ($post->audience ?? 'public') === $value ? 'font-semibold text-brand-600' : 'text-gray-700 dark:text-gray-200' }}">
                    {{ $label }}
                    @if(($post->audience ?? 'public') === $value)<span>✓</span>@endif
                </button>
            </form>
            @endforeach
            <button @click="settingPrivacy = false" type="button" class="w-full text-left px-2 py-1.5 text-xs text-gray-400 hover:text-gray-600 mt-1">← Back</button>
        </div>
        @endif

        <div x-show="reporting" x-cloak class="px-3 py-2">
            <p class="text-xs font-semibold text-gray-500 mb-1.5 px-1">Why are you reporting this?</p>
            @foreach(['spam' => 'Spam', 'misinformation' => 'Misinformation', 'hate_speech' => 'Hate speech', 'violence' => 'Violence', 'copyright' => 'Copyright', 'other' => 'Other'] as $key => $label)
            <button @click="submitReport('{{ $key }}')" type="button" class="w-full text-left px-2 py-1.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 rounded-lg">{{ $label }}</button>
            @endforeach
            <button @click="reporting = false" type="button" class="w-full text-left px-2 py-1.5 text-xs text-gray-400 hover:text-gray-600 mt-1">← Back</button>
        </div>
    </div>
</div>
