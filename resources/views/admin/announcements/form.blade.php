@extends('layouts.admin')
@section('title', $item->exists ? 'Announcements › Edit' : 'Announcements › Add New')
@section('content')
@php
    $field = 'mt-1.5 w-full rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm text-gray-900 dark:text-white';
    $label = 'block text-sm font-medium text-gray-900 dark:text-white';
    $help = 'mt-1.5 text-sm text-gray-500';
    $head = 'text-sm font-semibold text-gray-800 dark:text-gray-200';
    $section = 'p-4 sm:p-6 space-y-5';
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-2xl font-semibold text-gray-900 dark:text-white">{{ $item->exists ? 'Edit Announcement' : 'Add Announcement' }}</h2>
            <p class="text-sm text-gray-500 mt-1">Create a message and choose when it appears on the newsfeed.</p>
        </div>
        <a href="{{ url('/admin/announcements') }}" class="inline-flex items-center gap-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700"><span aria-hidden="true">←</span> Go Back</a>
    </div>

    @if($errors->any())<p class="rounded-lg bg-rose-50 text-rose-800 p-3 text-sm">{{ $errors->first() }}</p>@endif

    <form id="ann-form" method="POST" action="{{ $item->exists ? url('/admin/announcements/'.$item->id) : url('/admin/announcements') }}"
          class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
        <div class="{{ $section }}">
            @csrf
            @if($item->exists) @method('PUT') @endif
            <h3 class="{{ $head }}">Announcement Details</h3>
            <div>
                <label class="{{ $label }}" for="ann-name">Name</label>
                <input id="ann-name" name="name" maxlength="120" required value="{{ old('name', $item->name) }}" class="{{ $field }}">
                <p class="{{ $help }}">Used only in the admin panel to identify this announcement.</p>
            </div>
            <div>
                <label class="{{ $label }}" for="ann-title">Title</label>
                <input id="ann-title" name="title" maxlength="150" value="{{ old('title', $item->title) }}" class="{{ $field }}">
                <p class="{{ $help }}">Shown above the announcement message. Leave it empty for a message without a title.</p>
            </div>
            <div>
                <label class="{{ $label }}" for="ann-type">Type</label>
                <select id="ann-type" name="type" class="{{ $field }}">
                    @foreach(['info','success','warning','danger'] as $t)
                        <option value="{{ $t }}" @selected(old('type', $item->type) === $t)>{{ ucfirst($t) }}</option>
                    @endforeach
                </select>
                <p class="{{ $help }}">Choose the visual tone that matches the message.</p>
            </div>
        </div>

        <div class="{{ $section }}">
            <h3 class="{{ $head }}">Audience</h3>
            <div>
                <label class="{{ $label }}" for="ann-audience">Show To</label>
                <select id="ann-audience" name="audience" class="{{ $field }}">
                    @foreach(['everyone' => 'Everyone', 'visitors' => 'Visitors only', 'members' => 'Signed-in members', 'admins' => 'Admins only'] as $v => $text)
                        <option value="{{ $v }}" @selected(old('audience', $item->audience) === $v)>{{ $text }}</option>
                    @endforeach
                </select>
                <p class="{{ $help }}">Visitors are people who are not signed in.</p>
            </div>
            @include('admin.announcements._toggle', ['name' => 'closable', 'label' => 'Closable', 'help' => 'Turn it off to keep this announcement visible until it ends.', 'checked' => $errors->any() ? (bool) old('closable') : $item->closable])
        </div>

        <div class="{{ $section }}">
            <h3 class="{{ $head }}">Content</h3>
            <div>
                <label class="{{ $label }} mb-1.5" for="ann-message">Message</label>
                <textarea id="ann-message" name="message" rows="6" class="{{ $field }}">{{ old('message', $item->message) }}</textarea>
                <p class="{{ $help }}">Formatting, lists, links and pictures are kept. Scripts and embeds are removed.</p>
            </div>
            <div>
                <label class="{{ $label }}" for="ann-link">Link (optional)</label>
                <input id="ann-link" type="url" name="link_url" value="{{ old('link_url', $item->link_url) }}" class="{{ $field }}">
                <p class="{{ $help }}">Adds a “Read more” link under the message.</p>
            </div>
        </div>

        <div class="{{ $section }}">
            <h3 class="{{ $head }}">Schedule</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <label class="{{ $label }}">Start Date
                    <input type="datetime-local" name="starts_at" required value="{{ old('starts_at', optional($item->starts_at)->format('Y-m-d\TH:i')) }}" class="{{ $field }}"></label>
                <label class="{{ $label }}">End Date
                    <input type="datetime-local" name="ends_at" required value="{{ old('ends_at', optional($item->ends_at)->format('Y-m-d\TH:i')) }}" class="{{ $field }}"></label>
            </div>
            <p class="{{ $help }}">Times use the server clock. Your current server time is: {{ now()->format('Y-m-d H:i') }} ({{ config('app.timezone') }})</p>
        </div>

        <div class="{{ $section }}">
            <h3 class="{{ $head }}">Mass Notification</h3>
            @include('admin.announcements._toggle', ['name' => 'send_notification', 'label' => 'Send as Mass Notification', 'help' => 'Notify the announcement audience when the announcement starts.', 'checked' => $errors->any() ? (bool) old('send_notification') : $item->send_notification])
            <div id="ann-notify-text">
                <label class="{{ $label }}" for="ann-notify">Notification text</label>
                <input id="ann-notify" name="notification_message" maxlength="255" placeholder="Leave empty to use the title or message" value="{{ old('notification_message', $item->notification_message) }}" class="{{ $field }}">
            </div>
        </div>

        <div class="{{ $section }}">
            <div class="flex items-center justify-between gap-4">
                <h3 class="{{ $head }}">Live Preview</h3>
                <span class="text-xs text-gray-500">Preview only</span>
            </div>
            <div id="ann-preview" class="flex items-start gap-3 rounded-xl border p-4" role="status">
                <div class="min-w-0 grow">
                    <p id="ann-preview-title" class="font-semibold" hidden></p>
                    <div id="ann-preview-message" class="ann-body text-sm">Your announcement message will appear here.</div>
                    <a id="ann-preview-link" class="text-sm underline font-medium" href="#" hidden>Read more</a>
                </div>
                <span id="ann-preview-close" class="shrink-0 p-1 opacity-70" aria-hidden="true" hidden>✕</span>
            </div>
            <p id="ann-preview-warning" class="text-sm text-amber-700" hidden></p>
        </div>

        <div class="p-4 sm:p-6 flex justify-end">
            <button class="rounded-lg bg-gray-900 dark:bg-white px-5 py-2.5 text-sm font-semibold text-white dark:text-gray-900 hover:opacity-90">{{ $item->exists ? 'Save Changes' : 'Create Announcement' }}</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
@include('partials.tinymce', ['editorId' => 'ann-message', 'height' => 280, 'mediaType' => 'posts', 'convertUrls' => false,
    'toolbar' => 'undo redo | bold italic underline strikethrough | alignleft aligncenter alignright | bullist numlist | link image | removeformat code'])
<script>
(function () {
    const form = document.getElementById('ann-form');
    const el = (id) => document.getElementById(id);
    const tones = {
        info: 'bg-sky-50 border-sky-200 text-sky-900',
        success: 'bg-emerald-50 border-emerald-200 text-emerald-900',
        warning: 'bg-amber-50 border-amber-200 text-amber-900',
        danger: 'bg-rose-50 border-rose-200 text-rose-900',
    };

    function render() {
        const get = (name) => form.elements[name];
        el('ann-preview').className = 'flex items-start gap-3 rounded-xl border p-4 ' + (tones[get('type').value] || tones.info);

        const title = get('title').value.trim();
        el('ann-preview-title').textContent = title;
        el('ann-preview-title').hidden = title === '';

        // Parsed away from the page, so nothing in it can run.
        const doc = new DOMParser().parseFromString(get('message').value, 'text/html');
        doc.querySelectorAll('script,style,iframe,object,embed,svg').forEach((node) => node.remove());
        doc.querySelectorAll('*').forEach((node) => [...node.attributes].forEach((attr) => {
            if (attr.name.startsWith('on') || /^\s*javascript:/i.test(attr.value)) node.removeAttribute(attr.name);
        }));
        const empty = !doc.body.textContent.trim() && !doc.body.querySelector('img');
        el('ann-preview-message').innerHTML = empty ? 'Your announcement message will appear here.' : doc.body.innerHTML;

        const link = get('link_url').value.trim();
        el('ann-preview-link').href = /^https?:\/\//i.test(link) ? link : '#';
        el('ann-preview-link').hidden = link === '';
        el('ann-preview-close').hidden = !get('closable').checked;

        const notify = get('send_notification').checked;
        el('ann-notify-text').hidden = !notify;
        const warning = notify && get('audience').value === 'visitors' ? 'Notifications cannot be sent to visitors.' : '';
        el('ann-preview-warning').textContent = warning;
        el('ann-preview-warning').hidden = !warning;
    }

    form.addEventListener('input', render);
    form.addEventListener('change', render);
    render();
})();
</script>
@endpush
