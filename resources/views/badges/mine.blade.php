@extends('layouts.app')
@section('title', 'My badges')
@section('content')
<div class="max-w-xl mx-auto space-y-4">
    <div class="flex items-center justify-between">
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">My badges</h1>
        <a href="/badges" class="text-sm font-semibold text-brand-600">All badges</a>
    </div>
    @include('badges._flash')
    @if($rows->isEmpty())
    <p class="text-center text-gray-400 py-12">You have no badges yet.</p>
    @else
    <p class="text-sm text-gray-500">Use the arrows to set the order beside your name. Tick “Hide” to keep one private.</p>
    <form method="POST" action="/my-badges" class="space-y-2">
        @csrf
        @foreach($rows as $row)
        <div class="flex items-center gap-3 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 p-3">
            <input type="hidden" name="order[]" value="{{ $row->id }}">
            <x-badge-icon :badge="$row->badge" :level="$row->level" :size="36" />
            <span class="flex-1 min-w-0 truncate text-sm font-semibold text-gray-900 dark:text-white">{{ $row->badge->name }} {{ $row->badge->levelName($row->level) }}</span>
            @if($row->badge->always_show)
            <span class="text-xs text-gray-400">Always shows</span>
            @else
            <label class="text-xs text-gray-500 flex items-center gap-1"><input type="checkbox" name="hidden[]" value="{{ $row->id }}" @checked($row->is_hidden)> Hide</label>
            <button type="button" aria-label="Move up" class="w-8 h-8 rounded bg-gray-100 dark:bg-gray-700" onclick="const r = this.parentElement, p = r.previousElementSibling; if (p && p.tagName === 'DIV') p.before(r)">↑</button>
            <button type="button" aria-label="Move down" class="w-8 h-8 rounded bg-gray-100 dark:bg-gray-700" onclick="const r = this.parentElement, n = r.nextElementSibling; if (n && n.tagName === 'DIV') n.after(r)">↓</button>
            @endif
        </div>
        @endforeach
        <button class="w-full py-2.5 rounded-lg bg-brand-500 text-white font-semibold text-sm">Save</button>
    </form>
    @endif
</div>
@endsection
