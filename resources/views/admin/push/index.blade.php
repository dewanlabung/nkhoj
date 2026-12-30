@extends('layouts.admin')
@section('title', 'Push alerts')

@section('content')
@php
    $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700';
    $field = 'mt-1 w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm text-gray-900 dark:text-white dark:bg-gray-800';
    $ran = $lastRun ? \Illuminate\Support\Carbon::parse($lastRun) : null;
@endphp
<div class="space-y-4">
    @if($problem)<p role="alert" class="{{ $card }} p-4 text-sm text-red-600">Alerts cannot be sent from this server: {{ $problem }}</p>@endif
    <p class="text-xs {{ $ran && $ran->gt(now()->subMinutes(5)) ? 'text-gray-400' : 'text-amber-600' }}">{{ $ran ? 'The sender last ran ' . $ran->diffForHumans() . '.' : 'The scheduler has not run the sender yet.' }}</p>
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
        @foreach(['Devices' => $devices, 'Members' => $members, 'Sent, 7 days' => $counts['sent'] ?? 0, 'Failed, 7 days' => $counts['failed'] ?? 0, 'Waiting' => ($counts['queued'] ?? 0) + ($counts['sending'] ?? 0)] as $label => $value)
        <div class="{{ $card }} p-4"><p class="text-xs text-gray-500">{{ $label }}</p><p class="text-2xl font-bold text-gray-900 dark:text-white">{{ number_format($value) }}</p></div>
        @endforeach
    </div>
    <form method="POST" action="/admin/push" class="{{ $card }} p-4 space-y-3" onsubmit="return confirm('Send this alert now?')">
        @csrf
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">Send an alert</h2>
        @if($errors->any())<p role="alert" class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
        <label class="block text-xs font-semibold text-gray-500">Title<input name="title" required maxlength="80" value="{{ old('title') }}" class="{{ $field }}"></label>
        <label class="block text-xs font-semibold text-gray-500">Message<input name="body" required maxlength="160" value="{{ old('body') }}" class="{{ $field }}"></label>
        <label class="block text-xs font-semibold text-gray-500">Page to open (starts with /)<input name="url" maxlength="300" value="{{ old('url') }}" placeholder="/topics" class="{{ $field }}"></label>
        <label class="block text-xs font-semibold text-gray-500">To
            <select name="topic_id" class="{{ $field }}"><option value="">Everyone with alerts on</option>@foreach($topics as $topic)<option value="{{ $topic->id }}">Followers of {{ $topic->name_en }}</option>@endforeach</select>
        </label>
        <button class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Send</button>
    </form>
</div>
@endsection
