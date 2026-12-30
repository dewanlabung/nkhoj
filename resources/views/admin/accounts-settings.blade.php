@extends('layouts.admin')
@section('title', 'Accounts Settings')

@section('content')
@php
    $accounts = $accounts ?? [];
    $platforms = $accounts['social_platforms'] ?? ['twitter', 'instagram', 'facebook', 'youtube', 'tiktok'];
@endphp

@if(session('success'))
<div class="mb-5 flex items-center gap-2 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-sm rounded-xl px-4 py-3">
    <svg class="w-4 h-4 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
    {{ session('success') }}
</div>
@endif

<form method="POST" action="/admin/accounts-settings" class="space-y-4">
@csrf

{{-- ══════════════════════════════════════ PROFILE FIELDS ════ --}}
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Profile Fields</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Which profile fields members can fill in and show on their profile.</p>
    </div>
    <div class="divide-y divide-gray-100 dark:divide-gray-700">
        @foreach([
            ['show_website', 'Website', $accounts['show_website'] ?? true],
            ['show_bio', 'About Me (Bio)', $accounts['show_bio'] ?? true],
            ['show_relationship_status', 'Relationship Status', $accounts['show_relationship_status'] ?? true],
            ['show_work_info', 'Work Info', $accounts['show_work_info'] ?? true],
            ['show_education_info', 'Education Info', $accounts['show_education_info'] ?? true],
        ] as [$name, $label, $on])
        <div class="flex items-center px-6 py-4" x-data="{ on: {{ $on ? 'true' : 'false' }} }">
            <p class="flex-1 text-sm font-medium text-gray-800 dark:text-gray-200">{{ $label }}</p>
            <button type="button" @click="on = !on"
                :class="on ? 'bg-brand-500' : 'bg-gray-200 dark:bg-gray-600'"
                class="relative inline-flex h-5 w-9 flex-shrink-0 rounded-full transition-colors duration-200">
                <span :class="on ? 'translate-x-4' : 'translate-x-0.5'" class="inline-block mt-0.5 h-4 w-4 rounded-full bg-white shadow-sm transition-transform duration-200"></span>
            </button>
            <input type="hidden" name="{{ $name }}" :value="on ? '1' : '0'">
        </div>
        @endforeach
    </div>
</div>

{{-- ══════════════════════════════════════ PRIVACY ════ --}}
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Privacy</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Let members lock their profile so only approved followers can see it.</p>
    </div>
    <div class="flex items-center px-6 py-4" x-data="{ on: {{ ($accounts['allow_lock_profile'] ?? true) ? 'true' : 'false' }} }">
        <div class="flex-1 min-w-0 pr-6">
            <p class="text-sm font-medium text-gray-800 dark:text-gray-200">Allow Lock Profile</p>
            <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">Members can request to follow a locked profile; the owner approves or declines each request.</p>
        </div>
        <button type="button" @click="on = !on"
            :class="on ? 'bg-brand-500' : 'bg-gray-200 dark:bg-gray-600'"
            class="relative inline-flex h-5 w-9 flex-shrink-0 rounded-full transition-colors duration-200">
            <span :class="on ? 'translate-x-4' : 'translate-x-0.5'" class="inline-block mt-0.5 h-4 w-4 rounded-full bg-white shadow-sm transition-transform duration-200"></span>
        </button>
        <input type="hidden" name="allow_lock_profile" :value="on ? '1' : '0'">
    </div>
</div>

{{-- ══════════════════════════════════════ SOCIAL LINKS ════ --}}
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Social Links</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Which platforms members can add links for on their profile.</p>
    </div>
    <div class="px-6 py-4 flex flex-wrap gap-4">
        @foreach(['twitter' => 'X (Twitter)', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'youtube' => 'YouTube', 'tiktok' => 'TikTok'] as $key => $label)
        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
            <input type="checkbox" name="social_platforms[]" value="{{ $key }}" {{ in_array($key, $platforms) ? 'checked' : '' }}
                class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
            {{ $label }}
        </label>
        @endforeach
    </div>
</div>

<div class="flex justify-end">
    <button type="submit" class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">Save</button>
</div>
</form>
@endsection
