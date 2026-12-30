@extends('layouts.admin')
@section('title', 'Notifications Settings')

@section('content')
@php
    $channels = $channels ?? [];
    $defaults = $channels['defaults'] ?? [];
@endphp

@if(session('success'))
<div class="mb-5 flex items-center gap-2 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-sm rounded-xl px-4 py-3">
    <svg class="w-4 h-4 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
    {{ session('success') }}
</div>
@endif

<div class="space-y-4" x-data="{ tab: new URLSearchParams(window.location.search).get('tab') || 'channels' }">

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
        <nav class="flex">
            @foreach(['channels' => 'Channels', 'defaults' => 'Defaults'] as $key => $label)
            <button @click="tab = '{{ $key }}'; history.replaceState(null,'','?tab={{ $key }}')"
                :class="tab === '{{ $key }}'
                    ? 'text-brand-600 dark:text-brand-400 border-b-2 border-brand-500 font-semibold'
                    : 'text-gray-500 dark:text-gray-400 border-b-2 border-transparent'"
                class="px-5 py-3 text-sm whitespace-nowrap transition-colors">
                {{ $label }}
            </button>
            @endforeach
        </nav>
    </div>

    {{-- ══════════════════════════════════════════ CHANNELS ════ --}}
    <div x-show="tab === 'channels'" x-cloak>
        <form method="POST" action="/admin/notifications-settings/channels">
        @csrf
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Notification Channels</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Master switches. Off here overrides every user's own preference for that channel.</p>
            </div>
            <div class="divide-y divide-gray-100 dark:divide-gray-700">
                @foreach([
                    ['email_enabled', 'Email Notifications', 'Allow the site to send notification emails at all.', $channels['email_enabled'] ?? true],
                    ['push_enabled',  'Push Notifications',  'Allow the site to send push notifications at all.',  $channels['push_enabled']  ?? true],
                ] as [$name, $label, $desc, $on])
                <div class="flex items-center px-6 py-4" x-data="{ on: {{ $on ? 'true' : 'false' }} }">
                    <div class="flex-1 min-w-0 pr-6">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ $label }}</p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">{{ $desc }}</p>
                    </div>
                    <button type="button" @click="on = !on"
                        :class="on ? 'bg-brand-500' : 'bg-gray-200 dark:bg-gray-600'"
                        class="relative inline-flex h-5 w-9 flex-shrink-0 rounded-full transition-colors duration-200">
                        <span :class="on ? 'translate-x-4' : 'translate-x-0.5'"
                            class="inline-block mt-0.5 h-4 w-4 rounded-full bg-white shadow-sm transition-transform duration-200"></span>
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
    </div>

    {{-- ══════════════════════════════════════════ DEFAULTS ════ --}}
    <div x-show="tab === 'defaults'" x-cloak>
        <form method="POST" action="/admin/notifications-settings/defaults">
        @csrf
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Default Preferences For New Users</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Starting point when a user hasn't chosen their own preference for a type yet. Each user can still change these for themselves.</p>
            </div>

            <div class="hidden sm:grid grid-cols-[1fr_auto_auto_auto] gap-4 px-6 pt-3 text-xs font-semibold text-gray-400 uppercase tracking-wide">
                <span>Event</span>
                <span class="w-14 text-center">In-App</span>
                <span class="w-14 text-center">Email</span>
                <span class="w-14 text-center">Push</span>
            </div>

            <div class="divide-y divide-gray-100 dark:divide-gray-700">
                @foreach($types as $type => $label)
                @php $d = $defaults[$type] ?? ['in_app' => true, 'email' => false, 'push' => false]; @endphp
                <div class="grid grid-cols-1 sm:grid-cols-[1fr_auto_auto_auto] gap-2 sm:gap-4 px-6 py-3 items-center">
                    <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ $label }}</p>
                    @foreach(['in_app', 'email', 'push'] as $channel)
                    <div class="flex sm:justify-center items-center gap-2">
                        <span class="text-xs text-gray-400 sm:hidden capitalize">{{ str_replace('_', '-', $channel) }}:</span>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="{{ $channel }}_{{ $type }}" value="1" {{ ($d[$channel] ?? false) ? 'checked' : '' }} class="sr-only peer">
                            <div class="w-9 h-5 bg-gray-200 dark:bg-gray-600 peer-focus:ring-2 peer-focus:ring-brand-400 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-brand-600"></div>
                        </label>
                    </div>
                    @endforeach
                </div>
                @endforeach
            </div>

            <div class="px-6 py-3 bg-gray-50 dark:bg-gray-900/40 border-t border-gray-100 dark:border-gray-700 flex justify-end">
                <button type="submit" class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">Save</button>
            </div>
        </div>
        </form>
    </div>
</div>
@endsection
