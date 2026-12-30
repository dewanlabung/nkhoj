{{-- The "..." menu for a poll, matching the one on posts. Only what the viewer may do is shown. --}}
@props(['poll'])
@php
$_manage = $poll->canBeManagedBy(auth()->user());
$_saved = auth()->check() && auth()->user()->bookmarks()
    ->where('bookmarkable_type', \App\Domains\Blog\Models\Poll::class)->where('bookmarkable_id', $poll->id)->exists();
$_item = 'w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700';
@endphp
<div {{ $attributes->class(['relative flex-shrink-0']) }} x-data="{
    open: false, privacy: false, saved: {{ $_saved ? 'true' : 'false' }}, copied: false,
    async share() {
        const url = '{{ url('/polls/' . $poll->id) }}';
        if (navigator.share) { try { await navigator.share({ url }); this.open = false; return; } catch (e) { if (e.name === 'AbortError') return; } }
        try { await navigator.clipboard.writeText(url); this.copied = true; } catch (e) { window.prompt('Copy this link', url); }
    },
    toggleSave() {
        fetch('/bookmarks/toggle', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            body: JSON.stringify({ type: 'poll', id: {{ $poll->id }} }),
        }).then(r => r.json()).then(d => { this.saved = d.saved; this.open = false; });
    },
}" @click.outside="open = false; privacy = false">
    <button type="button" @click="open = !open; copied = false" aria-label="Poll options" :aria-expanded="open"
        class="w-8 h-8 flex items-center justify-center rounded-full text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700">
        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path d="M10 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4z"/></svg>
    </button>
    <div x-show="open" x-cloak class="absolute right-0 mt-1 w-52 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 py-1.5 z-20">
        <div x-show="!privacy">
            @if($_manage)
            <a href="/polls/{{ $poll->id }}/edit" class="{{ $_item }}">✏️ Edit</a>
            <button type="button" @click="privacy = true" class="{{ $_item }}">🔒 Edit privacy</button>
            @endif
            @auth
            <button type="button" @click="toggleSave()" class="{{ $_item }}"><span x-text="saved ? '🔖 Saved' : '🔖 Save poll'"></span></button>
            @endauth
            <button type="button" @click="share()" class="{{ $_item }}"><span x-text="copied ? '✓ Link copied' : '🔗 Share link'"></span></button>
            @if($_manage)
            <form method="POST" action="/polls/{{ $poll->id }}" onsubmit="return confirm('Delete this poll and its votes?')">
                @csrf @method('DELETE')
                <button type="submit" class="{{ $_item }} text-red-600">🗑️ Delete</button>
            </form>
            @endif
        </div>
        @if($_manage)
        <div x-show="privacy" x-cloak class="px-3 py-2">
            <p class="text-xs font-semibold text-gray-500 mb-1.5">Who can see this poll?</p>
            @foreach(['public' => 'Public', 'friends' => 'Friends', 'only_me' => 'Only me'] as $value => $label)
            <form method="POST" action="/polls/{{ $poll->id }}/privacy">
                @csrf @method('PATCH')
                <input type="hidden" name="audience" value="{{ $value }}">
                <button type="submit" class="w-full text-left px-2 py-1.5 text-sm rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-200">{{ $label }} {{ $poll->audience === $value ? '✓' : '' }}</button>
            </form>
            @endforeach
            <button type="button" @click="privacy = false" class="px-2 py-1 text-xs text-gray-400">← Back</button>
        </div>
        @endif
    </div>
</div>
