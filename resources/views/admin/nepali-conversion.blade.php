@extends('layouts.admin')
@section('title', 'Nepali conversion')

@section('content')

@if(session('success'))
<div class="mb-4 px-4 py-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 text-green-700 dark:text-green-300 rounded-xl text-sm">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="mb-4 px-4 py-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-300 rounded-xl text-sm">{{ session('error') }}</div>
@endif

{{-- Only for window.thumbnailStudio, which draws the official-notice picture in the browser. --}}
<div class="hidden">@include('dashboard.partials.thumbnail-studio')</div>

<div x-data="nepaliConversion()" class="space-y-6">
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
        <h1 class="font-semibold text-gray-900 dark:text-white text-lg">English posts: {{ $english->count() }}</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Tick the posts to rewrite in Nepali. Each keeps its address, comments, reactions and tags, gets an
            official-notice thumbnail, and its English text is saved so you can put it back below.
            Each conversion is one Gemini call on your AI Content key. Nothing changes until you press a button.
        </p>

        @if($english->isEmpty())
        <p class="text-sm text-gray-500 mt-4">No English posts found.</p>
        @else
        <form method="POST" action="/admin/nepali-conversion/trash" x-ref="trashForm"
            onsubmit="return confirm('Move the ticked posts to the trash? You can bring them back at the bottom of this page.')">
            @csrf
            <div class="flex flex-wrap items-center gap-2 mt-4 mb-3">
                <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                    <input type="checkbox" @change="all($event.target.checked)" class="rounded border-gray-300"> Tick all
                </label>
                <button type="button" @click="run()" :disabled="busy || !ticked().length"
                    class="px-4 py-2 bg-brand-500 text-white text-sm rounded-lg hover:bg-brand-600 font-medium">
                    <span x-text="busy ? 'Converting…' : 'Convert ticked to Nepali'"></span>
                </button>
                <button type="submit" :disabled="busy"
                    class="px-4 py-2 bg-red-50 text-red-600 text-sm rounded-lg hover:bg-red-100 font-medium">Move ticked to trash</button>
                <span class="text-sm text-gray-500" x-text="progress"></span>
            </div>

            <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-gray-400 border-b border-gray-100 dark:border-gray-700">
                    <tr><th class="py-2 pr-2"></th><th class="py-2 pr-2">Title</th><th class="py-2 pr-2">Section</th><th class="py-2 pr-2">Status</th><th class="py-2 pr-2">Comments</th><th class="py-2 pr-2">Reactions</th><th class="py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @foreach($english as $post)
                    <tr>
                        <td class="py-2 pr-2"><input type="checkbox" name="ids[]" value="{{ $post->id }}" class="post-tick rounded border-gray-300"></td>
                        <td class="py-2 pr-2"><a href="/posts/{{ $post->slug }}" target="_blank" class="text-gray-900 dark:text-white hover:text-brand-500">{{ $post->title }}</a></td>
                        <td class="py-2 pr-2 text-gray-500">{{ $post->category?->name_en ?? '—' }}</td>
                        <td class="py-2 pr-2 text-gray-500">{{ $post->status }}</td>
                        <td class="py-2 pr-2 text-gray-500">{{ $post->comments_count }}</td>
                        <td class="py-2 pr-2 text-gray-500">{{ $post->reactions_count }}</td>
                        <td class="py-2 text-xs" x-text="rows[{{ $post->id }}] || ''"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        </form>
        @endif
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
        <h2 class="font-semibold text-gray-900 dark:text-white">Converted to Nepali</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">"Put English back" restores the text, SEO fields and thumbnail it had before.</p>
        @forelse($recent as $post)
        <div class="flex items-center gap-3 py-2 border-b border-gray-100 dark:border-gray-700 text-sm">
            <a href="/posts/{{ $post->slug }}" target="_blank" class="flex-1 text-gray-900 dark:text-white hover:text-brand-500 font-nepali">{{ $post->title }}</a>
            <form method="POST" action="/admin/nepali-conversion/{{ $post->id }}/english" onsubmit="return confirm('Put the English version back?')">
                @csrf
                <button class="text-xs text-gray-500 hover:text-brand-500">Put English back</button>
            </form>
        </div>
        @empty
        <p class="text-sm text-gray-500 mt-3">None yet.</p>
        @endforelse
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
        <h2 class="font-semibold text-gray-900 dark:text-white">Trash</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Deleted posts, newest first. This includes posts removed by the old edit-page bug, where Save deleted the post.</p>
        @forelse($trashed as $post)
        <div class="flex items-center gap-3 py-2 border-b border-gray-100 dark:border-gray-700 text-sm">
            <span class="flex-1 text-gray-900 dark:text-white">{{ $post->title }}</span>
            <span class="text-xs text-gray-400">{{ $post->deleted_at?->format('Y-m-d H:i') }}</span>
            <form method="POST" action="/admin/nepali-conversion/trashed/{{ $post->id }}/restore">
                @csrf
                <button class="text-xs text-brand-500 hover:text-brand-600 font-medium">Bring back</button>
            </form>
        </div>
        @empty
        <p class="text-sm text-gray-500 mt-3">The trash is empty.</p>
        @endforelse
    </div>
</div>

<script>
window.nepaliConversion = function () {
    const token = document.querySelector('meta[name=csrf-token]').content;

    // Same "Official notice" design as the thumbnail studio on the post editor.
    async function notice(title, label) {
        const studio = window.thumbnailStudio();
        const canvas = Object.assign(document.createElement('canvas'), { width: 1200, height: 630 });
        Object.assign(studio, { $refs: { canvas }, style: 'notice', color: '#b91c1c', icon: '📢', title, label: label || 'सूचना' });
        await studio.draw();
        return new Promise(done => studio.file(done));
    }

    return {
        busy: false, progress: '', rows: {},
        ticked() { return Array.from(document.querySelectorAll('.post-tick:checked')).map(box => box.value); },
        all(on) { document.querySelectorAll('.post-tick').forEach(box => { box.checked = on; }); },
        async run() {
            const ids = this.ticked();
            if (!ids.length || !confirm(`Rewrite ${ids.length} post(s) in Nepali? The English text is kept as a backup.`)) return;
            this.busy = true;
            let done = 0;
            for (const id of ids) {
                this.progress = `${done} of ${ids.length} done`;
                this.rows[id] = 'Converting…';
                try {
                    const response = await fetch(`/admin/nepali-conversion/${id}`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } });
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok || !data.ok) throw new Error(data.message || 'Could not convert.');

                    this.rows[id] = 'Making thumbnail…';
                    const form = new FormData();
                    form.append('thumbnail', await notice(data.title, data.label));
                    const picture = await fetch(`/admin/nepali-conversion/${id}/thumbnail`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: form });
                    this.rows[id] = picture.ok ? '✓ Nepali, with thumbnail' : '✓ Nepali (thumbnail failed)';
                    document.querySelector(`.post-tick[value="${id}"]`).checked = false;
                } catch (e) {
                    this.rows[id] = '✗ ' + e.message;
                }
                done++;
            }
            this.progress = `${done} of ${ids.length} done. Reload the page to see the lists update.`;
            this.busy = false;
        },
    };
};
</script>
@endsection
