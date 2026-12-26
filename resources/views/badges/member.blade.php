@extends('layouts.app')
@section('title', $member->name . ' — badges')
@section('content')
<div class="max-w-3xl mx-auto space-y-4">
    <div class="flex items-center justify-between">
        <h1 class="text-xl font-bold text-gray-900 dark:text-white"><a href="/profile/{{ $member->username }}">{{ $member->name }}</a> · {{ $rows->count() }} {{ \Illuminate\Support\Str::plural('badge', $rows->count()) }}</h1>
        <a href="/badges" class="text-sm font-semibold text-brand-600">All badges</a>
    </div>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        @forelse($rows as $row)
        <a href="/badges/{{ $row->badge_id }}" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 p-4 text-center">
            <x-badge-icon :badge="$row->badge" :level="$row->level" :size="56" />
            <p class="font-bold text-sm text-gray-900 dark:text-white mt-2">{{ $row->badge->name }} {{ $row->badge->levelName($row->level) }}</p>
            <p class="text-xs text-gray-400">{{ $row->created_at->format('j F Y') }}</p>
        </a>
        @empty
        <p class="col-span-full text-center text-gray-400 py-12">No badges yet.</p>
        @endforelse
    </div>
</div>
@endsection
