@extends('layouts.admin')
@section('title', 'Newsletter')
@section('content')
@php
    $field = 'mt-1.5 w-full rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm text-gray-900 dark:text-white';
    $label = 'block text-sm font-medium text-gray-900 dark:text-white';
    $head = 'text-sm font-semibold text-gray-800 dark:text-gray-200';
    $section = 'p-4 sm:p-6 space-y-5';
    $card = 'rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800';
    $pill = ['draft' => 'bg-gray-100 text-gray-700', 'sending' => 'bg-sky-50 text-sky-700', 'completed' => 'bg-emerald-50 text-emerald-700', 'failed' => 'bg-rose-50 text-rose-700'];
    $sending = $history->firstWhere('status', 'sending') ?? \App\Models\EmailCampaign::where('status', 'sending')->first();
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-2xl font-semibold text-gray-900 dark:text-white">Newsletter</h2>
            <p class="text-sm text-gray-500 mt-1">Send email to opted-in members and subscribers.</p>
        </div>
        <a href="/admin/newsletter" class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200">Subscribers ({{ number_format($subscribers) }}) &amp; templates</a>
    </div>

    @if(session('error'))<p class="rounded-lg bg-rose-50 text-rose-800 p-3 text-sm">{{ session('error') }}</p>@endif
    @if($errors->any())<p class="rounded-lg bg-rose-50 text-rose-800 p-3 text-sm">{{ $errors->first() }}</p>@endif
    @unless($mailReady)<p class="rounded-lg bg-amber-50 text-amber-800 p-3 text-sm">Email is not set up, so nothing can be sent yet. Add your mail server in <a class="underline" href="/admin/settings">Settings</a>.</p>@endunless

    <form id="nl-form" method="POST" action="/admin/newsletter/campaigns" class="{{ $card }} divide-y divide-gray-200 dark:divide-gray-700"
          x-data="{ test: {{ old('is_test', $errors->any() || session('error') ? null : '1') ? 'true' : 'false' }}, to: @js(old('recipient_filter', 'all')) }">
        <div class="{{ $section }}">
            @csrf
            <h3 class="{{ $head }}">Test Message</h3>
            <label class="flex items-center justify-between gap-4 cursor-pointer">
                <span>
                    <span class="{{ $label }}">Test Message</span>
                    <span class="block text-sm text-gray-500">The message is sent to one test address only.</span>
                </span>
                <span class="relative inline-flex shrink-0">
                    <input type="checkbox" name="is_test" value="1" class="peer sr-only" x-model="test">
                    <span class="h-6 w-11 rounded-full bg-gray-200 dark:bg-gray-600 transition-colors peer-checked:bg-gray-900 dark:peer-checked:bg-indigo-500 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-400"></span>
                    <span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5"></span>
                </span>
            </label>
            <label class="{{ $label }}" x-show="test">Test address
                <input type="email" name="test_email" value="{{ old('test_email', auth()->user()->email) }}" class="{{ $field }}"></label>
        </div>

        <div class="{{ $section }}">
            <h3 class="{{ $head }}">Compose</h3>
            <label class="{{ $label }}">Send to
                <select name="recipient_filter" x-model="to" class="{{ $field }}">
                    @foreach($audiences as $key => $text)
                        <option value="{{ $key }}">{{ $text }}@isset($counts[$key]) ({{ number_format($counts[$key]) }})@endisset</option>
                    @endforeach
                </select></label>

            <fieldset x-show="to === 'groups'" x-cloak>
                <legend class="{{ $label }}">User groups</legend>
                <div class="mt-2 flex flex-wrap gap-4">
                    @foreach(\App\Services\Newsletter\Mailing::ROLES as $role => $text)
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="roles[]" value="{{ $role }}" @checked(in_array($role, old('roles', [])))> {{ $text }} ({{ number_format($roleCounts[$role]) }})</label>
                    @endforeach
                </div>
            </fieldset>

            @if($templates->isNotEmpty())
            <label class="{{ $label }}">Start from a template
                <select id="nl-template" class="{{ $field }}">
                    <option value="">None</option>
                    @foreach($templates as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                </select></label>
            @endif

            <label class="{{ $label }}">Subject
                <input name="subject" maxlength="255" required autocomplete="off" value="{{ old('subject') }}" class="{{ $field }}"></label>

            <div>
                <label class="{{ $label }} mb-1.5" for="nl-message">Message</label>
                <textarea id="nl-message" name="html_content" rows="10" class="{{ $field }}">{{ old('html_content') }}</textarea>
                <p class="mt-1.5 text-sm text-gray-500">An unsubscribe link is added to the bottom of every newsletter.</p>
            </div>
        </div>

        <div class="p-4 sm:p-6 flex justify-end">
            <button class="rounded-lg bg-gray-900 dark:bg-white px-5 py-2.5 text-sm font-semibold text-white dark:text-gray-900 hover:opacity-90"
                    @click="if (!test && !confirm(/\[[^\]]{3,}\]/.test((window.tinymce?.get('nl-message')?.getContent({ format: 'text' }) || '') + ' ' + $root.querySelector('[name=subject]').value) ? 'It still has [bracketed] text to replace. Send it anyway?' : 'Send this newsletter to everyone in the chosen audience?')) $event.preventDefault()">
                <span x-text="test ? 'Send Test' : 'Send'">Send</span>
            </button>
        </div>
    </form>

    <div class="{{ $card }} overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 p-4">
            <h3 class="{{ $head }}">Sent newsletters</h3>
            <form method="POST" action="/admin/newsletter/speed" class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                @csrf
                <label>Emails per minute <input type="number" name="per_minute" min="1" max="100" value="{{ $perMinute }}" class="w-20 rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 px-2 py-1 text-sm"></label>
                <button class="rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-1">Save</button>
            </form>
        </div>
        @if($sending)<p class="border-t border-gray-100 dark:border-gray-700 px-4 py-2 text-sm text-sky-700">Sending in batches. It continues while this page is open, or on its own if the cron job is set up.</p>@endif
        <div class="relative overflow-x-auto border-t border-gray-100 dark:border-gray-700">
            <table class="w-full text-sm text-gray-700 dark:text-gray-300">
                <thead class="text-left text-gray-500">
                    <tr><th class="px-4 py-3">Subject</th><th class="px-4 py-3">Audience</th><th class="px-4 py-3">Progress</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"><span class="sr-only">Actions</span></th></tr>
                </thead>
                <tbody>
                @forelse($history as $c)
                    <tr class="border-t border-gray-100 dark:border-gray-700" data-campaign="{{ $c->id }}">
                        <td class="px-4 py-3"><span class="block font-semibold text-gray-900 dark:text-white">{{ $c->subject }}</span><span class="block text-xs text-gray-500">{{ $c->created_at->format('d M Y, H:i') }}</span></td>
                        <td class="px-4 py-3">{{ $audiences[$c->recipient_filter] ?? $c->recipient_filter }}</td>
                        <td class="px-4 py-3 whitespace-nowrap"><span data-progress>{{ number_format($c->sent_count) }} / {{ number_format($c->total_recipients) }}</span>@if($c->failed_count)<span class="block text-xs text-rose-600">{{ number_format($c->failed_count) }} failed</span>@endif</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $pill[$c->status] ?? $pill['draft'] }}">{{ ucfirst($c->status) }}</span></td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($c->status === 'draft')
                            <form method="POST" action="/admin/newsletter/campaigns/{{ $c->id }}/send" class="inline mr-3" onsubmit="return confirm('Send this draft now?')">@csrf<button class="text-gray-700 dark:text-gray-200 hover:underline">Send</button></form>
                            @endif
                            <form method="POST" action="/admin/newsletter/campaigns/{{ $c->id }}" class="inline" onsubmit="return confirm('{{ $c->status === 'sending' ? 'Stop sending and delete this newsletter?' : 'Delete this newsletter?' }}')">
                                @csrf @method('DELETE')<button class="text-rose-600 hover:underline">{{ $c->status === 'sending' ? 'Stop' : 'Delete' }}</button></form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">Nothing sent yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($history->hasPages())<div class="p-4">{{ $history->links() }}</div>@endif
    </div>
</div>
@endsection

@push('scripts')
@include('partials.tinymce', ['editorId' => 'nl-message', 'height' => 360, 'mediaType' => 'posts', 'convertUrls' => false])
<script>
(function () {
    const templates = @json($templates->keyBy('id'));
    document.getElementById('nl-template')?.addEventListener('change', (e) => {
        const t = templates[e.target.value];
        if (!t) return;
        document.querySelector('#nl-form [name=subject]').value = t.subject;
        document.getElementById('nl-message').value = t.html_content;
        window.tinymce?.get('nl-message')?.setContent(t.html_content);
    });

    // "Use" on the templates screen lands here with ?template=ID.
    const wanted = new URLSearchParams(location.search).get('template');
    const picker = document.getElementById('nl-template');
    if (picker && templates[wanted] && !document.querySelector('#nl-form [name=subject]').value) {
        picker.value = wanted;
        picker.dispatchEvent(new Event('change'));
    }

    @if($sending)
    const token = document.querySelector('meta[name=csrf-token]').content;
    async function tick() {
        try {
            const r = await fetch('/admin/newsletter/campaigns/{{ $sending->id }}/send-batch', { method: 'POST', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
            const c = await r.json();
            const cell = document.querySelector(`[data-campaign="${c.id}"] [data-progress]`);
            if (cell) cell.textContent = `${c.sent_count.toLocaleString()} / ${c.total_recipients.toLocaleString()}`;
            if (c.status !== 'sending') return;
        } catch (e) { /* try again on the next round */ }
        setTimeout(tick, 20000);
    }
    tick();
    @endif
})();
</script>
@endpush
