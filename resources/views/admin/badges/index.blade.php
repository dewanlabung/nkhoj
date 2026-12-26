@extends('layouts.admin')
@section('title', 'Badges')
@section('content')
@include('admin.badges._tabs')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
    @foreach($stats as $label => $value)
    <div class="{{ $card }} p-4"><p class="text-xs text-gray-500">{{ $label }}</p><p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $value }}</p></div>
    @endforeach
</div>
<div class="flex flex-wrap gap-2 mb-4">
    <a href="/admin/badges/create" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">+ Add badge</a>
    <form method="POST" action="/admin/badges/starter">@csrf<button class="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">Add starter badges</button></form>
    @if(auth()->user()->role === 'admin')
    <form method="POST" action="/admin/badges/check">@csrf<button class="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">Check automatic badges now</button></form>
    @endif
</div>
<div class="{{ $card }} overflow-x-auto mb-5">
    <table class="w-full text-sm">
        <thead class="text-left text-xs text-gray-500 uppercase"><tr><th class="p-3">Badge</th><th class="p-3">How members get it</th><th class="p-3">Holders</th><th class="p-3">Status</th><th class="p-3"></th></tr></thead>
        <tbody class="divide-y divide-gray-100 dark:divide-gray-700 text-gray-700 dark:text-gray-200">
        @forelse($badges as $badge)
            <tr>
                <td class="p-3"><div class="flex items-center gap-3"><x-badge-icon :badge="$badge" :size="34" /><div><p class="font-semibold">{{ $badge->name }}</p><p class="text-xs text-gray-400">{{ $badge->category }}@if($badge->levels) · {{ count($badge->levels) }} levels @endif</p></div></div></td>
                <td class="p-3 text-xs">{{ collect([$badge->rules ? 'Automatic' : null, $badge->requestable ? 'Request' : null, $badge->isSellable() ? 'Buy' : null])->filter()->join(', ') ?: 'By hand' }}</td>
                <td class="p-3">{{ $badge->holders_count }}</td>
                <td class="p-3"><form method="POST" action="/admin/badges/{{ $badge->id }}/toggle">@csrf<button class="px-2 py-1 rounded text-xs font-bold {{ $badge->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $badge->is_active ? 'On' : 'Off' }}</button></form></td>
                <td class="p-3 text-right whitespace-nowrap">
                    <a href="/admin/badges/{{ $badge->id }}/edit" class="text-indigo-600 text-xs font-semibold mr-3">Edit</a>
                    <form method="POST" action="/admin/badges/{{ $badge->id }}" class="inline" onsubmit="return confirm('Delete this badge? Every member who holds it loses it.')">@csrf @method('DELETE')<button class="text-red-600 text-xs font-semibold">Delete</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="p-8 text-center text-gray-400">No badges yet. Add the starter badges or make your own.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@if($latest->isNotEmpty())
<div class="{{ $card }} p-4">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-2">Latest awards</h2>
    @foreach($latest as $log)
    <p class="text-sm text-gray-600 dark:text-gray-300 py-1"><strong>{{ $log->user?->name }}</strong> got {{ $log->badge?->name }} <span class="text-xs text-gray-400">· {{ $log->created_at->diffForHumans() }}</span></p>
    @endforeach
</div>
@endif
@endsection
