@extends('layouts.admin')
@section('title', 'AI Settings')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp

@section('content')
<h1 class="text-xl font-bold text-gray-900 dark:text-white mb-1">AI Settings</h1>
<p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Every AI key for the site is kept here, once, and shared by every feature. Keys are stored encrypted and never shown again after you save them. You pay each provider directly for what it runs.</p>

@if(session('success'))<p class="bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-lg px-4 py-3 text-sm mb-4">{{ session('success') }}</p>@endif
@if(session('error'))<p class="bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-400 rounded-lg px-4 py-3 text-sm mb-4">{{ session('error') }}</p>@endif

<div class="{{ $card }} p-4 mb-5 text-xs text-gray-600 dark:text-gray-300 space-y-1">
    <p><strong>Google Gemini</strong> runs AI posts, recipes, questions, thumbnails, comment reply suggestions, and the visa and government notice tools. Turn those on or off under <a href="/admin/ai-content" class="text-brand-500 underline">AI content</a>.</p>
    <p><strong>AI Spam Guard</strong> uses the provider picked on its <a href="/admin/spam-guard/settings" class="text-brand-500 underline">settings page</a>, with the key saved here.</p>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    @foreach($providers as $key => $p)
    <div class="{{ $card }} p-4">
        <div class="flex items-center justify-between mb-2">
            <span class="font-semibold text-sm text-gray-900 dark:text-white">{{ $p['label'] }}</span>
            <span class="text-xs px-2 py-0.5 rounded-full {{ $p['has_key'] ? 'bg-green-50 dark:bg-green-900/20 text-green-600' : 'bg-gray-100 dark:bg-gray-700 text-gray-500' }}">
                {{ $p['has_key'] ? 'Key Saved' : 'No API key' }}@if($activeProvider === $key) · Spam Guard @endif
            </span>
        </div>

        <form method="POST" action="/admin/ai-settings/{{ $key }}" class="space-y-2">
            @csrf
            <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block">API Key</label>
            <input type="password" name="api_key" autocomplete="off" placeholder="{{ $p['has_key'] ? 'Leave empty to keep the saved key' : 'Paste your API key' }}" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white">
            @if($p['has_key'])
            <label class="text-xs text-gray-400 flex items-center gap-1.5"><input type="checkbox" name="remove_key" value="1"> Remove the saved key</label>
            @endif

            @if($key === 'gemini')
            <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block">Model for site content</label>
            <select name="gemini_model" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
                @foreach($geminiModels as $value => $label)
                <option value="{{ $value }}" {{ $geminiModel === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
                @unless(array_key_exists($geminiModel, $geminiModels))
                <option value="{{ $geminiModel }}" selected>{{ $geminiModel }}</option>
                @endunless
            </select>
            @endif

            <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block">Model for Spam Guard</label>
            <select name="model" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
                @foreach($p['available_models'] as $id => $label)
                <option value="{{ $id }}" {{ $p['model'] === $id ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>

            <div class="flex items-center justify-between pt-1">
                <button formaction="/admin/spam-guard/settings/{{ $key }}/refresh-models" class="text-xs font-semibold text-gray-500 hover:underline">↻ Refresh model list</button>
                <div class="flex gap-2">
                    <button formaction="/admin/spam-guard/settings/{{ $key }}/test" class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 text-xs font-semibold text-gray-700 dark:text-gray-200 rounded-lg">Test key</button>
                    <button class="px-3 py-1.5 bg-gray-900 dark:bg-white text-white dark:text-gray-900 text-xs font-semibold rounded-lg">Save Changes</button>
                </div>
            </div>
        </form>
    </div>
    @endforeach
</div>
@endsection
