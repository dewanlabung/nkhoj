@extends('layouts.admin')
@section('title', 'Topic Activity')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp

@section('content')
<h1 class="text-xl font-bold text-gray-900 dark:text-white mb-1">Topics — Activity</h1>
<p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Every topic change: which post, from and to which topic, and who or what did it.</p>

<div class="flex flex-wrap gap-4 text-sm font-semibold mb-4">
    @foreach(['' => 'All', 'authors' => 'Authors', 'staff' => 'Staff', 'rules' => 'Rules', 'bulk' => 'Bulk Moves'] as $key => $label)
    <a href="/admin/topics/activity{{ $key ? '?filter=' . $key : '' }}" class="{{ (string) $filter === $key ? 'text-brand-600' : 'text-gray-500' }}">{{ $label }}</a>
    @endforeach
</div>

<div class="{{ $card }} overflow-x-auto">
    <table class="w-full text-sm text-gray-700 dark:text-gray-200">
        <thead class="text-left text-xs uppercase text-gray-500">
            <tr>
                <th class="p-3">Post</th>
                <th class="p-3">Previous Topic</th>
                <th class="p-3">New Topic</th>
                <th class="p-3">Source</th>
                <th class="p-3">Date</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
        @forelse($logs as $log)
        <tr>
            <td class="p-3"><a href="/posts/{{ $log->post?->slug }}" target="_blank" class="font-semibold hover:text-brand-600">#{{ $log->post_id }}</a></td>
            <td class="p-3 text-gray-500">{{ $log->previousTopic?->name_en ?? 'No Topic' }}</td>
            <td class="p-3"><span class="px-2 py-0.5 rounded-full bg-brand-50 dark:bg-brand-900/20 text-brand-600 text-xs">{{ $log->newTopic?->name_en ?? 'No Topic' }}</span></td>
            <td class="p-3">
                <span class="px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-xs">{{ $log->sourceLabel() }}</span>
                @if($log->causer)<span class="ml-1 text-xs text-gray-400">@{{ $log->causer->username ?? $log->causer->name }}</span>@endif
            </td>
            <td class="p-3 text-gray-400">{{ $log->created_at?->diffForHumans() }}</td>
        </tr>
        @empty
        <tr><td colspan="5" class="p-6 text-center text-gray-400">No activity yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $logs->links() }}</div>
@endsection
