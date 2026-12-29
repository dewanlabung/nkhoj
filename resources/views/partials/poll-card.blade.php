{{-- One poll: question, answers with shares, voting in place, and its menu. --}}
@php
$_total = $poll->options->sum('votes_count');
$_rows = $poll->options->map(fn ($o) => ['id' => $o->id, 'text' => $o->text, 'percent' => $_total > 0 ? round($o->votes_count / $_total * 100) : 0])->values();
$_closed = $poll->isExpired();
@endphp
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4" x-data="{
    rows: @js($_rows), total: {{ $_total }}, message: '', busy: false,
    async vote(id) {
        if (this.busy) return;
        this.busy = true;
        try {
            const r = await fetch('/polls/{{ $poll->id }}/vote', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify({ option_id: id }),
            });
            const d = await r.json().catch(() => ({}));
            if (r.ok) { this.rows = d.results; this.total = d.total; this.message = 'Your vote is counted.'; }
            else this.message = d.error || 'Your vote could not be sent. Refresh the page and try again.';
        } catch (e) { this.message = 'No connection. Please try again.'; }
        this.busy = false;
    },
}">
    <div class="flex items-start justify-between gap-2">
        <div class="min-w-0">
            @isset($heading)<h3 class="font-bold text-gray-900 dark:text-white text-sm">📊 {{ $heading }}</h3>@endisset
            <a href="/polls/{{ $poll->id }}" class="block text-sm font-semibold text-gray-800 dark:text-gray-100 break-words font-nepali">{{ $poll->question }}</a>
        </div>
        <x-poll-menu :poll="$poll" />
    </div>
    <div class="space-y-2 mt-3">
        <template x-for="row in rows" :key="row.id">
            <button type="button" @click="vote(row.id)" :disabled="busy || {{ $_closed ? 'true' : 'false' }}" class="w-full text-left">
                <span class="flex justify-between gap-2 text-xs text-gray-700 dark:text-gray-300 mb-0.5">
                    <span class="font-nepali break-words min-w-0" x-text="row.text"></span>
                    <span class="font-bold text-brand-500" x-text="row.percent + '%'"></span>
                </span>
                <span class="block h-1.5 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden"><span class="block h-full bg-brand-500 rounded-full" :style="`width: ${row.percent}%`"></span></span>
            </button>
        </template>
    </div>
    <p x-show="message" x-text="message" role="status" class="text-xs text-gray-600 dark:text-gray-300 mt-2"></p>
    <p class="text-xs text-gray-400 mt-2 flex justify-between">
        <span>{{ $_closed ? 'Closed' : ($poll->audience === 'public' ? '' : ($poll->audience === 'friends' ? 'Friends only' : 'Only you')) }}</span>
        <span><span x-text="total">{{ $_total }}</span> votes</span>
    </p>
</div>
