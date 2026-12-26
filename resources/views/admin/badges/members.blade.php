@extends('layouts.admin')
@section('title', 'Badge members')
@section('content')
@include('admin.badges._tabs')
@php
$box = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 space-y-3 mb-4 max-w-3xl';
$in = 'w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 py-2';
@endphp
<div class="{{ $box }}">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white">Find a member</h2>
    <form method="GET" class="flex gap-2"><input name="q" value="{{ request('q') }}" placeholder="Name or username" class="{{ $in }}"><button class="px-4 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Search</button></form>
    @foreach($matches as $m)<a href="?user={{ $m->id }}" class="block text-sm text-indigo-600">{{ $m->name }} ({{ $m->username }})</a>@endforeach
    @if($member)
    <h3 class="font-semibold text-gray-900 dark:text-white pt-2">{{ $member->name }}’s badges</h3>
    @forelse($held as $row)
    <div class="flex items-center gap-3 text-sm text-gray-700 dark:text-gray-200">
        <x-badge-icon :badge="$row->badge" :level="$row->level" :size="28" />
        <span class="flex-1">{{ $row->badge->name }} {{ $row->badge->levelName($row->level) }} <span class="text-xs text-gray-400">· {{ $row->source }}@if($row->expires_at) · ends {{ $row->expires_at->format('j M Y') }}@endif</span></span>
        <form method="POST" action="/admin/badges/bulk">@csrf
            <input type="hidden" name="badge_id" value="{{ $row->badge_id }}"><input type="hidden" name="action" value="remove"><input type="hidden" name="target" value="usernames"><input type="hidden" name="usernames" value="{{ $member->username }}">
            <button class="text-xs font-semibold text-red-600">Remove</button>
        </form>
    </div>
    @empty
    <p class="text-sm text-gray-400">No badges.</p>
    @endforelse
    @endif
</div>
<form method="POST" action="/admin/badges/bulk" class="{{ $box }}" x-data="{ target: 'usernames' }">
    @csrf
    <h2 class="font-bold text-sm text-gray-900 dark:text-white">Give or remove</h2>
    <div class="grid sm:grid-cols-2 gap-3">
        <select name="badge_id" required class="{{ $in }}"><option value="">Choose a badge</option>@foreach($badges as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
        <select name="action" class="{{ $in }}"><option value="give">Give the badge</option><option value="remove">Remove the badge</option></select>
    </div>
    <select name="target" x-model="target" class="{{ $in }}"><option value="usernames">A list of usernames</option><option value="role">Everyone with a role</option><option value="pro">All paid members</option></select>
    <textarea x-show="target === 'usernames'" name="usernames" rows="3" class="{{ $in }}" placeholder="sarah, john_doe, @alex (up to 1,000)">{{ $member?->username }}</textarea>
    <select x-show="target === 'role'" x-cloak name="role" class="{{ $in }}">@foreach($roles as $r)<option value="{{ $r }}">{{ ucfirst($r) }}</option>@endforeach</select>
    <div class="grid sm:grid-cols-2 gap-3">
        <label class="text-xs text-gray-500">Level (badges with levels)<input type="number" name="level" min="1" max="5" value="1" class="{{ $in }}"></label>
        <label class="text-xs text-gray-500">Ends on (empty = keep)<input type="date" name="ends_on" class="{{ $in }}"></label>
    </div>
    <input name="note" maxlength="300" placeholder="Note for your team (members don’t see it)" class="{{ $in }}">
    <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300"><input type="checkbox" name="notify" value="1" checked> Notify members</label>
    <p class="text-xs text-gray-400">A removed automatic badge comes back if the member still meets its rules.</p>
    <button class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Apply</button>
</form>
@endsection
