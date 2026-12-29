{{-- One poll: question, answers with shares, voting in place, and its menu. --}}
@php
$_total = $poll->options->sum('votes_count');
$_rows = $poll->options->map(fn ($o) => ['id' => $o->id, 'text' => $o->text, 'percent' => $_total > 0 ? round($o->votes_count / $_total * 100) : 0])->values();
$_closed = $poll->isExpired();
// Only for signed-in readers: guest pages are cached and shared, so a visitor's own vote is remembered in their browser.
$_voted = auth()->check() && \App\Models\MediaContent\PollVote::where('poll_id', $poll->id)->where('user_id', auth()->id())->exists();
@endphp
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4" x-data="{
    rows: @js($_rows), total: {{ $_total }}, message: '', busy: false, choice: null,
    closed: @js($_closed), voted: @js($_voted), peek: false,
    init() {
        try { if (localStorage.getItem('poll-voted-{{ $poll->id }}')) this.voted = true; } catch (e) {}
    },
    get results() { return this.closed || this.voted || this.peek; },
    remember() {
        this.voted = true;
        try { localStorage.setItem('poll-voted-{{ $poll->id }}', '1'); } catch (e) {}
    },
    async vote() {
        const id = this.choice;
        if (this.busy || !id) return;
        this.busy = true;
        try {
            const r = await fetch('/polls/{{ $poll->id }}/vote', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify({ option_id: id }),
            });
            const d = await r.json().catch(() => ({}));
            if (r.ok) { this.rows = d.results; this.total = d.total; this.message = 'Your vote is counted.'; this.remember(); }
            else if (d.voted) { this.rows = d.results; this.total = d.total; this.message = 'You have already voted.'; this.remember(); }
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
    {{-- Choose an answer, then press Vote. --}}
    <form x-show="!results" x-id="['poll']" @submit.prevent="vote()" class="mt-3 space-y-2">
        <template x-for="row in rows" :key="row.id">
            <label class="flex items-center gap-2 px-3 py-2 rounded-lg border cursor-pointer text-sm text-gray-700 dark:text-gray-200"
                :class="choice === row.id ? 'border-brand-500 bg-brand-50 dark:bg-gray-700' : 'border-gray-200 dark:border-gray-600'">
                <input type="radio" :name="$id('poll')" :value="row.id" @change="choice = row.id" :checked="choice === row.id" class="text-brand-500 flex-shrink-0">
                <span class="font-nepali break-words min-w-0" x-text="row.text"></span>
            </label>
        </template>
        <button type="submit" :disabled="busy || !choice" class="w-full py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold disabled:opacity-50">
            <span x-text="busy ? 'Sending…' : 'Vote'">Vote</span>
        </button>
        <button type="button" @click="peek = true" class="w-full text-xs text-brand-600 font-semibold">View results</button>
    </form>
    <div x-show="results" x-cloak class="space-y-2 mt-3">
        <template x-for="row in rows" :key="row.id">
            <div>
                <p class="flex justify-between gap-2 text-xs text-gray-700 dark:text-gray-300 mb-0.5">
                    <span class="font-nepali break-words min-w-0" x-text="row.text"></span>
                    <span class="font-bold text-brand-500" x-text="row.percent + '%'"></span>
                </p>
                <div class="h-1.5 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden"><div class="h-full bg-brand-500 rounded-full" :style="`width: ${row.percent}%`"></div></div>
            </div>
        </template>
        <button type="button" x-show="peek && !voted && !closed" @click="peek = false" class="text-xs text-brand-600 font-semibold">← Back to voting</button>
    </div>
    <p x-show="message" x-text="message" role="status" class="text-xs text-gray-600 dark:text-gray-300 mt-2"></p>
    <p class="text-xs text-gray-400 mt-2 flex justify-between">
        <span>{{ $_closed ? 'Closed' : ($poll->audience === 'public' ? '' : ($poll->audience === 'friends' ? 'Friends only' : 'Only you')) }}</span>
        <span><span x-text="total">{{ $_total }}</span> votes</span>
    </p>
</div>
