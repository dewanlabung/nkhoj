@extends('layouts.admin')
@section('title', 'Announcements › Settings')
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-2xl font-semibold text-gray-900 dark:text-white">Announcement Settings</h2>
            <p class="text-sm text-gray-500 mt-1">Choose who sees announcements and how many at once.</p>
        </div>
        <a href="{{ url('/admin/announcements') }}" class="inline-flex items-center gap-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700"><span aria-hidden="true">←</span> Go Back</a>
    </div>

    <form method="POST" action="{{ url('/admin/announcements/settings') }}" class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
        <div class="p-4 sm:p-6 space-y-5">
            @csrf @method('PUT')
            @include('admin.announcements._toggle', ['name' => 'enabled', 'label' => 'Show announcements', 'help' => 'Turn all announcements on or off.', 'checked' => $cfg['enabled']])
            @include('admin.announcements._toggle', ['name' => 'guests_enabled', 'label' => 'Show to visitors', 'help' => 'People who are not signed in can see them.', 'checked' => $cfg['guests_enabled']])
            @include('admin.announcements._toggle', ['name' => 'default_closable', 'label' => 'Closable by default', 'help' => 'New announcements can be closed.', 'checked' => $cfg['default_closable']])
        </div>
        <div class="p-4 sm:p-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
            <label class="block text-sm font-medium text-gray-900 dark:text-white">Most announcements shown at once (1–10)
                <input type="number" name="max_visible" min="1" max="10" value="{{ $cfg['max_visible'] }}" class="mt-1.5 w-full rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm"></label>
            <label class="block text-sm font-medium text-gray-900 dark:text-white">Cache time in seconds (0 = off)
                <input type="number" name="cache_seconds" min="0" max="3600" value="{{ $cfg['cache_seconds'] }}" class="mt-1.5 w-full rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm"></label>
        </div>
        <div class="p-4 sm:p-6 flex justify-end">
            <button class="rounded-lg bg-gray-900 dark:bg-white px-5 py-2.5 text-sm font-semibold text-white dark:text-gray-900 hover:opacity-90">Save Settings</button>
        </div>
    </form>
</div>
@endsection
