{{--
  Shared "..." action menu, reused across post format modules (Post, Recipe,
  Question, Event). Owner branch: Edit/Edit privacy/Copy link/Move to trash
  or Delete. Everyone else: Save/Copy link/Report (owner can Save too). Per
  $type, only options the backend actually supports are shown — nothing here
  is a UI-only stub:
    - post:     full set. Soft-deleted (Post uses SoftDeletes) -> "Move to
                trash". Has an audience column -> "Edit privacy" shown.
    - recipe:   Edit/Delete/Save/Copy link/Report. No audience column, so no
                "Edit privacy". Recipe has no SoftDeletes -> a real delete,
                worded as such, not "trash". Save/Report go through the same
                shared bookmarks/content_reports tables Post uses (Recipe
                already had a bookmarks() relation on the same polymorphic
                table; BookmarkService/ContentReportController's type maps
                were extended with 'recipe' alongside this component).
    - event:    Edit/Delete/Save/Copy link/Report. Same shape as recipe (no
                audience column, hard delete, shared bookmarks/reports table
                — EventController gained edit/update/destroy and Event
                gained a bookmarks() relation alongside this component).
    - question: Edit/Save/Copy link/Report, but NO Delete — QuestionController
                has no author-facing delete route (only admin can act via a
                separate "close question" flow), so Delete is left out rather
                than faked. Save and Report call Question's OWN existing
                endpoints (/questions/{id}/bookmark, /questions/{id}/flag)
                instead of the generic ones, since those already exist with
                their own response shape and (for flag) their own reason set
                — not worth forcing through a different contract. On the
                question's own show page (not its index cards), pass
                $following (bool) and $canClose (bool, already resolved by
                the caller from the admin/editor role check) to also fold in
                Follow/Unfollow and an admin-only Close, consolidating what
                used to be a separate scattered action row on that page.
  $light - true on a photo/gradient card background (white icon + dark menu).
--}}
@props(['post', 'type' => 'post', 'light' => false, 'following' => null, 'canClose' => false])
@php
$_ownerColumn = in_array($type, ['recipe', 'question', 'event']) ? 'user_id' : 'author_id';
$_isOwner = auth()->check() && auth()->id() === $post->{$_ownerColumn};

$_editUrl = match ($type) {
    'recipe'   => "/recipe/{$post->id}/edit",
    'question' => "/questions/{$post->id}/edit",
    'event'    => "/events/{$post->id}/edit",
    default    => "/posts/{$post->id}/edit",
};
$_showUrl = match ($type) {
    'recipe'   => url('/recipe/' . $post->slug),
    'question' => url('/questions/' . $post->slug),
    'event'    => url('/events/' . $post->slug),
    default    => url('/posts/' . $post->slug),
};
$_deleteUrl = match ($type) {
    'recipe'   => "/recipe/{$post->id}",
    'event'    => "/events/{$post->id}",
    'question' => null,
    default    => "/posts/{$post->id}",
};
$_deleteIsSoft = $type === 'post';
$_hasPrivacy = $type === 'post';
$_label = match ($type) { 'recipe' => 'recipe', 'question' => 'question', 'event' => 'event', default => 'post' };

$_bookmarkableType = $type === 'post' ? \App\Models\Blog\Post::class : get_class($post);
$_isSaved = auth()->check() && auth()->user()->bookmarks()
    ->whereIn('bookmarkable_type', \App\Models\Blog\Bookmark::typesFor($_bookmarkableType))
    ->where('bookmarkable_id', $post->id)->exists();

$_reportReasons = $type === 'question'
    ? ['spam' => 'Spam', 'off-topic' => 'Off-topic', 'duplicate' => 'Duplicate', 'inappropriate' => 'Inappropriate']
    : ['spam' => 'Spam', 'misinformation' => 'Misinformation', 'hate_speech' => 'Hate speech', 'violence' => 'Violence', 'copyright' => 'Copyright', 'other' => 'Other'];

$_showFollow = $type === 'question' && $following !== null && auth()->check();
$_showClose  = $type === 'question' && $canClose;
@endphp
<div {{ $attributes->class(['relative']) }} x-data="{
    open: false,
    saved: {{ $_isSaved ? 'true' : 'false' }},
    reporting: false,
    settingPrivacy: false,
    @if($type === 'question')
    following: {{ $following ? 'true' : 'false' }},
    closing: false,
    toggleFollow() {
        fetch('/questions/{{ $post->id }}/follow', {
            method: 'POST',
            headers: {'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}
        }).then(r => r.json()).then(d => { this.following = d.following; });
    },
    @endif
    toggleSave() {
        @if($type === 'question')
        fetch('/questions/{{ $post->id }}/bookmark', {
            method: 'POST',
            headers: {'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}
        }).then(r => r.ok ? r.json() : Promise.reject()).then(d => { this.saved = d.bookmarked; }).catch(() => alert('Could not save. Refresh the page and try again.'));
        @else
        fetch('/bookmarks/toggle', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
            body: JSON.stringify({ type: '{{ $type }}', id: {{ $post->id }} })
        }).then(r => r.ok ? r.json() : Promise.reject()).then(d => { this.saved = d.saved; }).catch(() => alert('Could not save. Refresh the page and try again.'));
        @endif
    },
    copyLink() {
        navigator.clipboard.writeText('{{ $_showUrl }}');
        this.open = false;
    },
    submitReport(reason) {
        @if($type === 'question')
        fetch('/questions/{{ $post->id }}/flag', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
            body: JSON.stringify({ reason: reason })
        }).then(r => r.json()).then(() => { alert('Reported. Thank you.'); this.reporting = false; this.open = false; });
        @else
        fetch('/report', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
            body: JSON.stringify({ type: '{{ $type }}', id: {{ $post->id }}, reason: reason })
        }).then(r => r.json()).then(d => { alert(d.message); this.reporting = false; this.open = false; });
        @endif
    }
}" @click.outside="open = false; reporting = false; settingPrivacy = false; @if($type === 'question')closing = false;@endif">
    <button @click="open = !open" type="button"
        class="w-8 h-8 flex items-center justify-center rounded-full transition-colors {{ $light ? 'text-white hover:bg-white/20' : 'text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 hover:text-gray-600 dark:hover:text-gray-300' }}"
        aria-label="More options">
        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path d="M10 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4z"/></svg>
    </button>

    <div x-show="open" x-cloak @click.stop
         class="absolute right-0 mt-1 w-56 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 py-1.5 z-20">

        <div x-show="!reporting && !settingPrivacy{{ $type === 'question' ? ' && !closing' : '' }}">
            @if($_isOwner)
            <a href="{{ $_editUrl }}" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                ✏️ Edit
            </a>
            @if($_hasPrivacy)
            <button @click="settingPrivacy = true" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                🔒 Edit privacy
            </button>
            @endif
            @endif
            @auth
            <button @click="toggleSave()" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                <span x-text="saved ? '✅ Saved (tap to remove)' : '🔖 Save {{ $_label }}'"></span>
            </button>
            <a x-show="saved" x-cloak href="/bookmarks" class="block px-4 py-1 text-xs font-semibold text-brand-600">View saved items →</a>
            @endauth
            @if($_showFollow)
            <button @click="toggleFollow()" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                <span x-text="following ? '🔕 Unfollow' : '🔔 Follow'"></span>
            </button>
            @endif
            <button @click="copyLink()" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                🔗 Copy link
            </button>
            @if($_showClose)
            <button @click="closing = true" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                ⛔ Close question
            </button>
            @endif
            @if($_isOwner && $_deleteUrl)
            <form method="POST" action="{{ $_deleteUrl }}" onsubmit="return confirm('{{ $_deleteIsSoft ? 'Move this post to trash? This cannot be undone from here.' : "Delete this {$_label}? This permanently removes it." }}');">
                @csrf @method('DELETE')
                <button type="submit" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20">
                    {{ $_deleteIsSoft ? '🗑️ Move to trash' : '🗑️ Delete' }}
                </button>
            </form>
            @elseif(!$_isOwner)
            @auth
            <button @click="reporting = true" type="button" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                🚩 Report {{ $_label }}
            </button>
            @endauth
            @endif
        </div>

        @if($_isOwner && $_hasPrivacy)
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
            @foreach($_reportReasons as $key => $label)
            <button @click="submitReport('{{ $key }}')" type="button" class="w-full text-left px-2 py-1.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 rounded-lg">{{ $label }}</button>
            @endforeach
            <button @click="reporting = false" type="button" class="w-full text-left px-2 py-1.5 text-xs text-gray-400 hover:text-gray-600 mt-1">← Back</button>
        </div>

        @if($_showClose)
        <div x-show="closing" x-cloak class="px-3 py-2">
            <p class="text-xs font-semibold text-gray-500 mb-2 px-1">Close this question</p>
            <form method="POST" action="/questions/{{ $post->id }}/close" class="space-y-2">
                @csrf
                <input type="text" name="reason" placeholder="Reason (e.g. off-topic, duplicate)" required
                       class="w-full text-xs border border-gray-200 dark:border-gray-600 dark:bg-gray-700 rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-400">
                <input type="number" name="duplicate_of" placeholder="Duplicate of question ID (optional)"
                       class="w-full text-xs border border-gray-200 dark:border-gray-600 dark:bg-gray-700 rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-400">
                <button type="submit" class="w-full px-3 py-1.5 bg-gray-700 text-white text-xs font-semibold rounded-lg hover:bg-gray-800">Close Question</button>
            </form>
            <button @click="closing = false" type="button" class="w-full text-left px-2 py-1.5 text-xs text-gray-400 hover:text-gray-600 mt-1">← Back</button>
        </div>
        @endif
    </div>
</div>
