@extends('layouts.admin')
@section('title', 'Cronjob Settings')

@section('content')
@php
    $statusColors = [
        'disabled' => ['bg' => 'bg-gray-50 dark:bg-gray-900/20', 'border' => 'border-gray-200 dark:border-gray-700', 'text' => 'text-gray-600 dark:text-gray-400', 'label' => 'Disabled'],
        'pending'  => ['bg' => 'bg-amber-50 dark:bg-amber-900/20', 'border' => 'border-amber-200 dark:border-amber-800', 'text' => 'text-amber-700 dark:text-amber-400', 'label' => 'Never Ran'],
        'stopped'  => ['bg' => 'bg-red-50 dark:bg-red-900/20', 'border' => 'border-red-200 dark:border-red-800', 'text' => 'text-red-700 dark:text-red-400', 'label' => 'Stopped'],
        'late'     => ['bg' => 'bg-amber-50 dark:bg-amber-900/20', 'border' => 'border-amber-200 dark:border-amber-800', 'text' => 'text-amber-700 dark:text-amber-400', 'label' => 'Late'],
        'running'  => ['bg' => 'bg-green-50 dark:bg-green-900/20', 'border' => 'border-green-200 dark:border-green-800', 'text' => 'text-green-700 dark:text-green-400', 'label' => 'Running'],
    ];
    $sc = $statusColors[$status] ?? $statusColors['pending'];
    $sshCmd = 'crontab -e';
    $pingCmd = "*/5 * * * * curl -sL -H \"X-Cron-Key: {$hash}\" \"{$cronUrl}\" > /dev/null 2>&1";
    $testCmd = "curl -sL -H \"X-Cron-Key: {$hash}\" \"{$cronUrl}?test=1\"";
    $cpanelCmd = "curl -sL -H \"X-Cron-Key: {$hash}\" \"{$cronUrl}\" > /dev/null 2>&1";
    $testUrl = $cronUrl . '?test=1&key=' . $hash;
@endphp

@if(session('success'))
<div class="mb-5 flex items-center gap-2 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-sm rounded-xl px-4 py-3">
    <svg class="w-4 h-4 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
    {{ session('success') }}
</div>
@endif

<div class="space-y-4" x-data="{ tab: new URLSearchParams(window.location.search).get('tab') || 'settings' }">

    {{-- Status banner --}}
    <div class="flex items-center justify-between gap-3 px-5 py-3 rounded-xl border {{ $sc['bg'] }} {{ $sc['border'] }}">
        <div>
            <p class="text-sm font-semibold {{ $sc['text'] }}">Cronjob: {{ $sc['label'] }}</p>
            <p class="text-xs {{ $sc['text'] }} opacity-90 mt-0.5">{{ $statusMessage }}</p>
        </div>
        @if($status !== 'running')
        <button @click="tab = 'setup'; history.replaceState(null,'','?tab=setup')" class="flex-shrink-0 text-xs font-semibold {{ $sc['text'] }} underline whitespace-nowrap">Setup Guide</button>
        @endif
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
        <nav class="flex">
            @foreach(['settings' => 'Settings', 'tasks' => 'Automatic Tasks', 'setup' => 'Setup Guide'] as $key => $label)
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

    {{-- ══════════════════════════════════════════ SETTINGS ════ --}}
    <div x-show="tab === 'settings'" x-cloak class="space-y-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Status</h2>
            </div>
            <div class="grid grid-cols-3 divide-x divide-gray-100 dark:divide-gray-700 text-center">
                <div class="px-4 py-4">
                    <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wide">Last Run</p>
                    <p class="text-sm font-medium text-gray-800 dark:text-gray-200 mt-1">{{ $lastRun ? \Illuminate\Support\Carbon::parse($lastRun)->diffForHumans() : 'N/A' }}</p>
                </div>
                <div class="px-4 py-4">
                    <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wide">Daily Tasks Last Started</p>
                    <p class="text-sm font-medium text-gray-800 dark:text-gray-200 mt-1">{{ $dailyLastRun ?? 'N/A' }}</p>
                </div>
                <div class="px-4 py-4">
                    <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wide">Last Test</p>
                    <p class="text-sm font-medium text-gray-800 dark:text-gray-200 mt-1">{{ $lastTest ? \Illuminate\Support\Carbon::parse($lastTest)->diffForHumans() : 'N/A' }}</p>
                </div>
            </div>
        </div>

        <form method="POST" action="/admin/tools/cronjob" x-data="{ on: {{ $enabled ? 'true' : 'false' }} }">
            @csrf
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="flex items-center px-6 py-4">
                    <div class="flex-1 min-w-0 pr-6">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">Cronjob</p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">Enable or disable the cronjob. Your server still needs to call the link — see Setup Guide.</p>
                    </div>
                    <button type="button" @click="on = !on"
                        :class="on ? 'bg-brand-500' : 'bg-gray-200 dark:bg-gray-600'"
                        class="relative inline-flex h-5 w-9 flex-shrink-0 rounded-full transition-colors duration-200">
                        <span :class="on ? 'translate-x-4' : 'translate-x-0.5'" class="inline-block mt-0.5 h-4 w-4 rounded-full bg-white shadow-sm transition-transform duration-200"></span>
                    </button>
                    <input type="hidden" name="enabled" :value="on ? '1' : '0'">
                </div>
                <div class="px-6 py-4 bg-gray-50 dark:bg-gray-900/40 border-t border-gray-100 dark:border-gray-700">
                    <h3 class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">Daily Tasks</h3>
                    <p class="text-xs text-gray-400 mb-3">These run the first time the cronjob runs each day (UTC), however often it runs</p>
                    <ul class="space-y-1.5 text-sm text-gray-700 dark:text-gray-300">
                        <li>&bull; Deletes expired disappearing messages</li>
                        <li>&bull; Lifts timed bans whose expiry has passed</li>
                        <li>&bull; Deletes expired one-time verification codes</li>
                        <li>&bull; Removes old schedule and email log entries</li>
                        <li>&bull; Purges accounts that requested deletion 30+ days ago</li>
                    </ul>
                </div>
                <div class="px-6 py-3 bg-gray-50 dark:bg-gray-900/40 border-t border-gray-100 dark:border-gray-700 flex justify-end">
                    <button type="submit" class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">Save</button>
                </div>
            </div>
        </form>
    </div>

    {{-- ══════════════════════════════════════ AUTOMATIC TASKS ════ --}}
    <div x-show="tab === 'tasks'" x-cloak class="space-y-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Automatic Tasks</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">The cronjob checks these every time it runs. Each one works only while its feature needs it.</p>
            </div>
            <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                @foreach($tasks as $task)
                <li class="flex items-center gap-4 px-6 py-3.5">
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ $task['title'] }}</p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">{{ $task['text'] }}</p>
                    </div>
                    <div class="flex-shrink-0 text-right">
                        @if($task['active'])
                            <span class="inline-block px-2 py-0.5 rounded-full bg-green-50 dark:bg-green-900/20 text-green-600 dark:text-green-400 text-[11px] font-semibold">Active</span>
                        @else
                            <div class="flex items-center gap-2 justify-end">
                                <span class="text-xs text-gray-400">{{ $task['reason']['text'] }}</span>
                                @if(!empty($task['reason']['url']))
                                <a href="{{ $task['reason']['url'] }}" class="text-xs font-semibold text-brand-600 dark:text-brand-400 underline whitespace-nowrap">{{ $task['reason']['link'] }}</a>
                                @endif
                            </div>
                            <span class="inline-block mt-1 px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400 text-[11px] font-semibold">Not in use</span>
                        @endif
                    </div>
                </li>
                @endforeach
            </ul>
        </div>
    </div>

    {{-- ══════════════════════════════════════════ SETUP GUIDE ════ --}}
    <div x-show="tab === 'setup'" x-cloak class="space-y-4" x-data="{
        copy(text, el) { navigator.clipboard.writeText(text); el.copied = true; setTimeout(() => el.copied = false, 2000); },
        testing: false, testResult: null, testOk: null,
        testNow() {
            this.testing = true; this.testResult = null;
            fetch('/admin/tools/cronjob/test', { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } })
                .then(r => r.json().then(data => ({ ok: r.ok, data })))
                .then(({ ok, data }) => { this.testOk = ok && data.success; this.testResult = data.message; })
                .catch(() => { this.testOk = false; this.testResult = 'The request failed.'; })
                .finally(() => this.testing = false);
        }
    }">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-5">
            <div>
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Server Setup</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Turning on the cronjob isn't enough — your server must also call the link below every 5 minutes. Use only one of these methods; if your host doesn't allow every 5 minutes, use 10 or 15.</p>
            </div>

            <div>
                <h3 class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">Terminal (SSH)</h3>
                <ol class="list-decimal list-inside text-sm text-gray-700 dark:text-gray-300 space-y-2">
                    <li>Open your server terminal or log in via SSH</li>
                    <li>Run <code class="px-1.5 py-0.5 bg-gray-100 dark:bg-gray-900 rounded text-xs">{{ $sshCmd }}</code></li>
                    <li>
                        Add the following line then save:
                        <div class="mt-1 flex items-start gap-2" x-data="{ copied: false }">
                            <code class="flex-1 block px-3 py-2 bg-gray-900 text-gray-100 rounded-lg text-xs overflow-x-auto whitespace-pre">{{ $pingCmd }}</code>
                            <button type="button" @click="copy('{{ $pingCmd }}', $data)" class="flex-shrink-0 px-2 py-2 text-xs font-semibold text-brand-600 dark:text-brand-400" x-text="copied ? 'Copied' : 'Copy'"></button>
                        </div>
                    </li>
                    <li>
                        To test it, run this — it prints OK and doesn't run any tasks:
                        <div class="mt-1 flex items-start gap-2" x-data="{ copied: false }">
                            <code class="flex-1 block px-3 py-2 bg-gray-900 text-gray-100 rounded-lg text-xs overflow-x-auto whitespace-pre">{{ $testCmd }}</code>
                            <button type="button" @click="copy('{{ $testCmd }}', $data)" class="flex-shrink-0 px-2 py-2 text-xs font-semibold text-brand-600 dark:text-brand-400" x-text="copied ? 'Copied' : 'Copy'"></button>
                        </div>
                    </li>
                </ol>
            </div>

            <div>
                <h3 class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">cPanel</h3>
                <ol class="list-decimal list-inside text-sm text-gray-700 dark:text-gray-300 space-y-2">
                    <li>Open Cron Jobs in cPanel</li>
                    <li>Enter <code class="px-1.5 py-0.5 bg-gray-100 dark:bg-gray-900 rounded text-xs">*/5</code> in Minute, and <code class="px-1.5 py-0.5 bg-gray-100 dark:bg-gray-900 rounded text-xs">*</code> in Hour, Day, Month and Weekday</li>
                    <li>
                        Paste this into Command, then click Add New Cron Job:
                        <div class="mt-1 flex items-start gap-2" x-data="{ copied: false }">
                            <code class="flex-1 block px-3 py-2 bg-gray-900 text-gray-100 rounded-lg text-xs overflow-x-auto whitespace-pre">{{ $cpanelCmd }}</code>
                            <button type="button" @click="copy('{{ $cpanelCmd }}', $data)" class="flex-shrink-0 px-2 py-2 text-xs font-semibold text-brand-600 dark:text-brand-400" x-text="copied ? 'Copied' : 'Copy'"></button>
                        </div>
                    </li>
                    <li>To test it, open this link — you should see OK, and no tasks run: <a href="{{ $testUrl }}" target="_blank" class="text-brand-600 dark:text-brand-400 underline">Open Test Link</a></li>
                </ol>
            </div>

            <div class="pt-2 border-t border-gray-100 dark:border-gray-700">
                <h3 class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">Test Connection</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">Check that the cronjob link and key work from this server. No tasks run.</p>
                <button type="button" @click="testNow()" :disabled="testing" class="px-4 py-2 bg-gray-900 dark:bg-gray-700 hover:bg-gray-800 disabled:opacity-50 text-white text-sm font-semibold rounded-lg transition-colors" x-text="testing ? 'Testing...' : 'Test Now'"></button>
                <p class="mt-2 text-xs" x-show="testResult" x-cloak :class="testOk ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400'" x-text="testResult"></p>
            </div>

            <div class="pt-2 border-t border-gray-100 dark:border-gray-700">
                <h3 class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">Cronjob Key</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">The key in these commands stops others from running your cronjob. Reset it if someone else may know it.</p>
                <form method="POST" action="/admin/tools/cronjob/reset-key" onsubmit="return confirm('Reset the cronjob key? You will need to update it on your server, in cPanel or in Docker.');">
                    @csrf
                    <button type="submit" class="px-4 py-2 border border-red-200 dark:border-red-800 text-red-600 dark:text-red-400 text-sm font-semibold rounded-lg hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors">Reset Key</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
