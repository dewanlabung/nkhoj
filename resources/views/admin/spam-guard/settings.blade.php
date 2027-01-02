@extends('layouts.admin')
@section('title', 'AI Spam Guard — Settings')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700'; @endphp

@section('content')
<h1 class="text-xl font-bold text-gray-900 dark:text-white mb-4">AI Spam Guard — Settings</h1>

@if(session('success'))<p class="bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-lg px-4 py-3 text-sm mb-4">{{ session('success') }}</p>@endif
@if(session('error'))<p class="bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-400 rounded-lg px-4 py-3 text-sm mb-4">{{ session('error') }}</p>@endif

<div class="{{ $card }} p-5 mb-5 flex items-center justify-between gap-4">
    <div>
        <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-1">AI Providers</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400">API keys and models for every provider are set in Settings &rsaquo; AI. Keys saved: {{ collect($providers)->filter(fn ($p) => $p['has_key'])->pluck('label')->join(', ') ?: 'none yet' }}.</p>
    </div>
    <a href="/admin/ai-settings" class="flex-shrink-0 px-3 py-1.5 bg-gray-900 dark:bg-white text-white dark:text-gray-900 text-xs font-semibold rounded-lg">Open AI settings</a>
</div>

<form method="POST" action="/admin/spam-guard/settings">
    @csrf @method('PUT')

    <div class="{{ $card }} p-5 mb-5">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-4">AI Checks</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Provider</label>
                <select name="active_provider" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
                    <option value="">None</option>
                    @foreach($providers as $key => $p)
                    <option value="{{ $key }}" {{ $settings['active_provider'] === $key ? 'selected' : '' }}>{{ $p['label'] }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-400 mt-1">Only providers with an API key saved will actually run.</p>
            </div>
            <div class="flex items-center gap-3 pt-5">
                <input type="hidden" name="check_images" value="0">
                <input type="checkbox" name="check_images" value="1" id="check_images" {{ $settings['check_images'] ? 'checked' : '' }} class="rounded">
                <label for="check_images" class="text-sm text-gray-700 dark:text-gray-200">Check Images <span class="block text-xs text-gray-400">Send up to two images of each item to the AI. Not supported by DeepSeek.</span></label>
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">AI checks per day</label>
                <input type="number" name="checks_per_day" value="{{ $settings['checks_per_day'] }}" min="0" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white">
                <p class="text-xs text-gray-400 mt-1">When reached, the rest waits until tomorrow. Known spam is still caught. 0 means no limit.</p>
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Examples per check</label>
                <input type="number" name="examples_per_check" value="{{ $settings['examples_per_check'] }}" min="0" max="20" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white">
                <p class="text-xs text-gray-400 mt-1">Your team's closest decisions shown to the AI with each item. Default: 6.</p>
            </div>
        </div>
    </div>

    <div class="{{ $card }} p-5 mb-5">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-1">What to Check</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400 mb-4">Admins and moderators are never checked.</p>
        <div class="space-y-3 mb-4">
            @foreach(['check_posts' => 'Posts & Blogs', 'check_comments' => 'Comments', 'check_profiles' => 'Profiles (bio & website)', 'check_questions' => 'Questions & Answers'] as $field => $label)
            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                <input type="hidden" name="{{ $field }}" value="0">
                <input type="checkbox" name="{{ $field }}" value="1" {{ $settings[$field] ? 'checked' : '' }} class="rounded">
                {{ $label }}
            </label>
            @endforeach
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">When to check</label>
                <select name="when_to_check" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
                    <option value="publish_then_check" {{ $settings['when_to_check'] === 'publish_then_check' ? 'selected' : '' }}>Publish, then check</option>
                    <option value="hold_until_checked" {{ $settings['when_to_check'] === 'hold_until_checked' ? 'selected' : '' }}>Hold until checked</option>
                </select>
                <p class="text-xs text-gray-400 mt-1">Hold until checked keeps posts and comments of newer accounts hidden until the AI clears them.</p>
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Hold accounts newer than (days)</label>
                <input type="number" name="hold_account_days" value="{{ $settings['hold_account_days'] }}" min="0" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white">
                <p class="text-xs text-gray-400 mt-1">0 holds every member.</p>
            </div>
        </div>
    </div>

    <div class="{{ $card }} p-5 mb-5">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-4">Decisions</h2>

        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200 mb-4">
            <input type="hidden" name="monitor_only" value="0">
            <input type="checkbox" name="monitor_only" value="1" {{ $settings['monitor_only'] ? 'checked' : '' }} class="rounded">
            Monitor Only <span class="text-xs text-gray-400">— Record the AI's verdicts without changing anything, so you can see how it judges your site before it acts.</span>
        </label>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Site policy</label>
                <select name="site_policy" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
                    <option value="strict" {{ $settings['site_policy'] === 'strict' ? 'selected' : '' }}>Strict: no self-promotion</option>
                    <option value="normal" {{ $settings['site_policy'] === 'normal' ? 'selected' : '' }}>Normal: no ads or link drops</option>
                    <option value="relaxed" {{ $settings['site_policy'] === 'relaxed' ? 'selected' : '' }}>Relaxed: members may share their own links</option>
                </select>
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Your rules (optional)</label>
                <input name="custom_rules" value="{{ $settings['custom_rules'] }}" placeholder="Crypto and betting are never allowed." class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Very sure it is spam from (%)</label>
                <input type="number" name="spam_threshold" value="{{ $settings['spam_threshold'] }}" min="1" max="100" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white">
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Then</label>
                <select name="spam_threshold_action" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
                    <option value="mark_spammer" {{ $settings['spam_threshold_action'] === 'mark_spammer' ? 'selected' : '' }}>Mark the author as Spammer</option>
                    <option value="hide_only" {{ $settings['spam_threshold_action'] === 'hide_only' ? 'selected' : '' }}>Hide the item only</option>
                </select>
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Suspected from (%)</label>
                <input type="number" name="suspected_threshold" value="{{ $settings['suspected_threshold'] }}" min="1" max="100" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white">
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Spammer mode</label>
                <select name="spammer_mode" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
                    <option value="read_only" {{ $settings['spammer_mode'] === 'read_only' ? 'selected' : '' }}>Read-only (via Spam Control)</option>
                    <option value="ban" {{ $settings['spammer_mode'] === 'ban' ? 'selected' : '' }}>Ban the account</option>
                </select>
            </div>
        </div>
    </div>

    <button class="px-5 py-2.5 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg">Save Changes</button>
</form>
@endsection
