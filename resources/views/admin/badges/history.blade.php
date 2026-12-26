@extends('layouts.admin')
@section('title', 'Badge history')
@section('content')
@include('admin.badges._tabs')
<div class="flex gap-4 mb-3 text-sm">
    <a href="/admin/badges/history" class="{{ $sales ? 'text-gray-500' : 'font-bold text-indigo-600' }}">Everything</a>
    <a href="/admin/badges/history?sales=1" class="{{ $sales ? 'font-bold text-indigo-600' : 'text-gray-500' }}">Sales</a>
    <a href="/admin/badges/sales.csv" class="ml-auto text-indigo-600 font-semibold">Export sales (CSV)</a>
</div>
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-x-auto">
    <table class="w-full text-sm text-gray-700 dark:text-gray-200">
        <thead class="text-left text-xs text-gray-500 uppercase"><tr><th class="p-3">When</th><th class="p-3">Member</th><th class="p-3">Badge</th><th class="p-3">What</th><th class="p-3">How</th><th class="p-3">Coins / note</th></tr></thead>
        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
        @forelse($logs as $log)
        <tr><td class="p-3 whitespace-nowrap text-xs">{{ $log->created_at->format('j M Y H:i') }}</td><td class="p-3">{{ $log->user?->name }}</td><td class="p-3">{{ $log->badge?->name }}</td><td class="p-3">{{ str_replace('_', ' ', $log->action) }}</td><td class="p-3">{{ $log->source }}</td><td class="p-3 text-xs">{{ $log->coins ?: $log->note }}</td></tr>
        @empty
        <tr><td colspan="6" class="p-8 text-center text-gray-400">Nothing yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $logs->links() }}</div>
@endsection
