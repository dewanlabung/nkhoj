@extends('layouts.admin')
@section('title', 'Chat Settings')

@section('content')
@php $chat = $chat ?? []; @endphp

@if(session('success'))
<div class="mb-5 flex items-center gap-2 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-sm rounded-xl px-4 py-3">
    <svg class="w-4 h-4 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
    {{ session('success') }}
</div>
@endif

<form method="POST" action="/admin/chat-settings">
@csrf
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Messaging</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Direct messages between members.</p>
    </div>
    <div class="divide-y divide-gray-100 dark:divide-gray-700">
        @foreach([
            ['enabled', 'Chat Enabled', 'Turn direct messaging on or off site-wide.', $chat['enabled'] ?? true],
            ['seen_status_enabled', 'Seen Status', 'Show the sender when their message has been read.', $chat['seen_status_enabled'] ?? true],
            ['typing_status_enabled', 'Typing Status', 'Show a "typing…" indicator while the other person is composing a reply.', $chat['typing_status_enabled'] ?? true],
            ['delete_for_everyone_enabled', 'Delete For Everyone', 'Let a sender permanently remove a message for both participants.', $chat['delete_for_everyone_enabled'] ?? true],
        ] as [$name, $label, $desc, $on])
        <div class="flex items-center px-6 py-4" x-data="{ on: {{ $on ? 'true' : 'false' }} }">
            <div class="flex-1 min-w-0 pr-6">
                <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ $label }}</p>
                <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">{{ $desc }}</p>
            </div>
            <button type="button" @click="on = !on"
                :class="on ? 'bg-brand-500' : 'bg-gray-200 dark:bg-gray-600'"
                class="relative inline-flex h-5 w-9 flex-shrink-0 rounded-full transition-colors duration-200">
                <span :class="on ? 'translate-x-4' : 'translate-x-0.5'" class="inline-block mt-0.5 h-4 w-4 rounded-full bg-white shadow-sm transition-transform duration-200"></span>
            </button>
            <input type="hidden" name="{{ $name }}" :value="on ? '1' : '0'">
        </div>
        @endforeach
    </div>
    <div class="px-6 py-3 bg-gray-50 dark:bg-gray-900/40 border-t border-gray-100 dark:border-gray-700 flex justify-end">
        <button type="submit" class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">Save</button>
    </div>
</div>
</form>
@endsection
