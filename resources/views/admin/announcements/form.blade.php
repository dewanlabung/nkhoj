@extends('layouts.admin')
@section('title', 'Announcements')
@section('content')
<div class="space-y-6">
    <h1 class="text-2xl font-semibold">{{ $item->exists ? 'Edit announcement' : 'New announcement' }}</h1>

    <form id="ann-form" method="POST" action="{{ $item->exists ? url('/admin/announcements/'.$item->id) : url('/admin/announcements') }}" class="space-y-4 text-gray-700 dark:text-gray-300">
        @csrf
        @if($errors->any())<p class="rounded-lg bg-rose-50 text-rose-800 p-3 text-sm">{{ $errors->first() }}</p>@endif
        @if($item->exists) @method('PUT') @endif

        <label class="block"><span class="text-sm font-medium">Name (admin only)</span>
            <input name="name" value="{{ old('name', $item->name) }}" required class="mt-1 w-full rounded-lg border p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white"></label>

        <label class="block"><span class="text-sm font-medium">Title (optional)</span>
            <input name="title" value="{{ old('title', $item->title) }}" maxlength="150" class="mt-1 w-full rounded-lg border p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white"></label>

        <label class="block"><span class="text-sm font-medium">Message</span>
            <textarea name="message" rows="3" maxlength="500" required class="mt-1 w-full rounded-lg border p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white">{{ old('message', $item->message) }}</textarea></label>

        <label class="block"><span class="text-sm font-medium">Link (optional)</span>
            <input type="url" name="link_url" value="{{ old('link_url', $item->link_url) }}" class="mt-1 w-full rounded-lg border p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white"></label>

        <div class="grid grid-cols-2 gap-4">
            <label class="block"><span class="text-sm font-medium">Type</span>
                <select name="type" class="mt-1 w-full rounded-lg border p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    @foreach(['info','success','warning','danger'] as $t)
                        <option value="{{ $t }}" @selected(old('type', $item->type) === $t)>{{ ucfirst($t) }}</option>
                    @endforeach
                </select></label>

            <label class="block"><span class="text-sm font-medium">Show to</span>
                <select name="audience" class="mt-1 w-full rounded-lg border p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    @foreach(['everyone' => 'Everyone', 'visitors' => 'Visitors only', 'members' => 'Signed-in members', 'admins' => 'Admins only'] as $v => $label)
                        <option value="{{ $v }}" @selected(old('audience', $item->audience) === $v)>{{ $label }}</option>
                    @endforeach
                </select></label>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <label class="block"><span class="text-sm font-medium">Starts</span>
                <input type="datetime-local" name="starts_at" required value="{{ old('starts_at', optional($item->starts_at)->format('Y-m-d\TH:i')) }}" class="mt-1 w-full rounded-lg border p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white"></label>
            <label class="block"><span class="text-sm font-medium">Ends</span>
                <input type="datetime-local" name="ends_at" required value="{{ old('ends_at', optional($item->ends_at)->format('Y-m-d\TH:i')) }}" class="mt-1 w-full rounded-lg border p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white"></label>
        </div>

        <label class="flex items-center gap-2"><input type="checkbox" name="closable" value="1" @checked(old('closable', $item->closable))> Members and visitors can close it</label>

        <fieldset class="rounded-lg border p-4 space-y-2">
            <legend class="px-1 text-sm font-medium">Mass notification</legend>
            <label class="flex items-center gap-2"><input type="checkbox" name="send_notification" value="1" @checked(old('send_notification', $item->send_notification))> Send a notification when it starts</label>
            <input name="notification_message" maxlength="255" placeholder="Notification text (defaults to the title or message)"
                   value="{{ old('notification_message', $item->notification_message) }}" class="w-full rounded-lg border p-2">
        </fieldset>

        {{-- Live preview: updates as the admin types. Text is set with textContent, so no HTML runs. --}}
        <section class="rounded-lg border p-4 space-y-2" aria-labelledby="preview-title">
            <div class="flex items-center justify-between">
                <h2 id="preview-title" class="text-sm font-medium">Preview</h2>
                <span class="text-xs text-gray-500">Shows how members see it</span>
            </div>
            <div id="ann-preview" class="flex items-start gap-3 rounded-xl border p-4 shadow-sm bg-sky-50 border-sky-200 text-sky-900" role="status">
                <div class="min-w-0 grow">
                    <p id="ann-preview-title" class="font-semibold"></p>
                    <p class="text-sm opacity-90 break-words"><span id="ann-preview-message">Your message appears here.</span>
                        <a id="ann-preview-link" class="underline font-medium" href="#" hidden>Read more</a></p>
                </div>
                <span id="ann-preview-close" class="shrink-0 rounded-full p-1 opacity-70" aria-hidden="true" hidden>
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </span>
            </div>
            <p id="ann-preview-warning" class="text-sm text-amber-700" hidden></p>
        </section>

        <button class="rounded-lg bg-indigo-600 px-4 py-2 text-white">Save</button>
    </form>
</div>

<script>
(function () {
    const form = document.getElementById('ann-form');
    const preview = document.getElementById('ann-preview');
    const tones = {
        info: 'bg-sky-50 border-sky-200 text-sky-900',
        success: 'bg-emerald-50 border-emerald-200 text-emerald-900',
        warning: 'bg-amber-50 border-amber-200 text-amber-900',
        danger: 'bg-rose-50 border-rose-200 text-rose-900',
    };

    function render() {
        const get = (name) => form.elements[name];
        const title = get('title').value.trim();
        const message = get('message').value.trim();
        const link = get('link_url').value.trim();
        const type = get('type').value;
        const audience = get('audience').value;
        const notify = get('send_notification').checked;

        // Keep the tone classes in sync with the member banner.
        preview.className = 'flex items-start gap-3 rounded-xl border p-4 shadow-sm ' + (tones[type] || tones.info);

        const titleEl = document.getElementById('ann-preview-title');
        titleEl.textContent = title;
        titleEl.hidden = title === '';

        document.getElementById('ann-preview-message').textContent = message || 'Your message appears here.';

        const linkEl = document.getElementById('ann-preview-link');
        linkEl.href = link || '#';
        linkEl.hidden = link === '';

        document.getElementById('ann-preview-close').hidden = !get('closable').checked;

        const warn = [];
        if (notify && audience === 'visitors') warn.push('Notifications cannot be sent to visitors.');
        if (message.length > 500) warn.push('The message is longer than 500 characters.');
        const warnEl = document.getElementById('ann-preview-warning');
        warnEl.textContent = warn.join(' ');
        warnEl.hidden = warn.length === 0;
    }

    form.addEventListener('input', render);
    form.addEventListener('change', render);
    render();
})();
</script>
@endsection
