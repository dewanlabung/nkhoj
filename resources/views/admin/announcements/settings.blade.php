@extends('layouts.admin')
@section('title', 'Announcements')
@section('content')
<div class="space-y-6">
    <h1 class="text-2xl font-semibold">Announcement settings</h1>
    @if(session('status'))<p class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>@endif

    <form method="POST" action="{{ url('/admin/announcements/settings') }}" class="space-y-4 text-gray-700 dark:text-gray-300">
        @csrf @method('PUT')
        <label class="flex items-center gap-2"><input type="checkbox" name="enabled" value="1" @checked($cfg['enabled'])> Show announcements on the site</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="guests_enabled" value="1" @checked($cfg['guests_enabled'])> Show announcements to visitors who are not signed in</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="default_closable" value="1" @checked($cfg['default_closable'])> New announcements can be closed by default</label>

        <label class="block"><span class="text-sm font-medium">Most announcements shown at once (1–10)</span>
            <input type="number" name="max_visible" min="1" max="10" value="{{ $cfg['max_visible'] }}" class="mt-1 w-32 rounded-lg border p-2"></label>

        <label class="block"><span class="text-sm font-medium">Cache time in seconds (0–3600, 0 = off)</span>
            <input type="number" name="cache_seconds" min="0" max="3600" value="{{ $cfg['cache_seconds'] }}" class="mt-1 w-32 rounded-lg border p-2"></label>

        <button class="rounded-lg bg-indigo-600 px-4 py-2 text-white">Save settings</button>
    </form>
</div>
@endsection
