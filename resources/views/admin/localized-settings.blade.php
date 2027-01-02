@extends('layouts.admin')
@section('title', 'Localized Settings')

@push('head')
<style>
.tab-btn { padding: 10px 20px; font-size: 14px; font-weight: 500; border-bottom: 2px solid transparent; color: #6b7280; cursor: pointer; transition: all .15s; white-space: nowrap; }
.tab-btn.active { color: #6366f1; border-bottom-color: #6366f1; }
.tab-btn:hover:not(.active) { color: #374151; }
html.dark .tab-btn { color: #6b7280; }
html.dark .tab-btn.active { color: #818cf8; border-bottom-color: #818cf8; }
html.dark .tab-btn:hover:not(.active) { color: #d1d5db; }
</style>
@endpush

@section('content')
<div class="mb-5">
    <h1 class="text-xl font-bold text-gray-900 dark:text-white">Localized Settings</h1>
    <p class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">
        <a href="/admin" class="hover:text-brand-500">Home</a>
        <span class="mx-1.5 text-gray-300 dark:text-gray-600">›</span>
        Localized Settings
    </p>
</div>

@if(session('success'))
<div class="mb-4 px-4 py-3 bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 text-sm rounded-xl border border-green-100 dark:border-green-800/40">{{ session('success') }}</div>
@endif

<div x-data="{ tab: '{{ request('tab', 'general') }}', lang: '{{ $lang }}' }">

    {{-- Tab bar + Language selector --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm mb-6">
        <div class="flex items-center justify-between px-6 border-b border-gray-100 dark:border-gray-700 overflow-x-auto">
            <div class="flex -mb-px gap-0">
                @foreach(['general' => 'General', 'cookies' => 'Cookies Warning'] as $key => $label)
                <button @click="tab='{{ $key }}'" :class="tab==='{{ $key }}' ? 'active' : ''" class="tab-btn">{{ $label }}</button>
                @endforeach
            </div>
            <div class="flex-shrink-0 ml-4">
                <select x-model="lang" @change="window.location='/admin/localized-settings?lang='+lang+'&tab='+tab"
                    class="text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-1.5 focus:outline-none">
                    <option value="en">English</option>
                    <option value="ne">Nepali</option>
                    <option value="ar">Arabic</option>
                </select>
            </div>
        </div>
    </div>

    {{-- ── GENERAL TAB ── --}}
    <div x-show="tab==='general'">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm">
            <form method="POST" action="/admin/localized-settings/general" class="p-6 space-y-5">
                @csrf
                <input type="hidden" name="lang" :value="lang">
                <p class="text-xs text-gray-500 dark:text-gray-400">Titles, description, keywords, footer text and copyright are set under Settings and SEO. Contact details and social links are set under Settings.</p>

                @foreach([
                    ['app_name',        'Application Name',             'required', $localized['app_name'] ?? 'nkhoj', 'text'],
                ] as [$name, $label, $req, $val, $type])
                <div class="grid grid-cols-1 sm:grid-cols-3 items-center gap-4">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300 sm:text-right">
                        {{ $label }} @if($req)<span class="text-red-400">*</span>@endif
                    </label>
                    <div class="sm:col-span-2">
                        <input type="{{ $type }}" name="{{ $name }}" value="{{ $val }}" {{ $req }}
                            class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                @endforeach

                <div class="flex justify-end pt-2 border-t border-gray-100 dark:border-gray-700">
                    <button class="px-5 py-2.5 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ── COOKIES WARNING TAB ── --}}
    <div x-show="tab==='cookies'" x-cloak>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm">
            <form method="POST" action="/admin/localized-settings/cookies" class="p-6 space-y-5">
                @csrf
                <input type="hidden" name="lang" :value="lang">
                @php $cookieDefaults = \App\Support\CookieConsent::defaults($lang); @endphp
                <p class="text-xs text-gray-500 dark:text-gray-400">While the banner is on, Google Analytics and ads load only for visitors who press "{{ $cookieDefaults['accept'] }}". Switching it on for English turns it on for every language. Empty fields use the wording shown as a hint.</p>

                <div class="flex items-center gap-4">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300 w-40">Status</span>
                    <label class="relative inline-flex items-center cursor-pointer gap-2">
                        <input type="hidden" name="cookies_enabled" value="0">
                        <input type="checkbox" name="cookies_enabled" value="1" class="sr-only peer"
                            {{ ($localized['cookies_enabled'] ?? false) ? 'checked' : '' }}>
                        <div class="w-11 h-6 bg-gray-200 dark:bg-gray-600 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:bg-green-500 after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all"></div>
                        <span class="text-sm text-gray-500 dark:text-gray-400">Enable</span>
                    </label>
                </div>

                @foreach([
                    ['cookies_title',       'Title',       $cookieDefaults['title']],
                    ['cookies_policy_label','Privacy Policy Label', $cookieDefaults['policy']],
                    ['cookies_policy_url',  'Privacy Policy URL',   '/privacy-policy'],
                ] as [$name, $label, $placeholder])
                <div class="grid grid-cols-1 sm:grid-cols-4 items-center gap-4">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label }}</label>
                    <div class="sm:col-span-3">
                        <input type="text" name="{{ $name }}"
                            value="{{ $localized[$name] ?? '' }}"
                            placeholder="{{ $placeholder }}"
                            class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                @endforeach

                <div class="grid grid-cols-1 sm:grid-cols-4 items-start gap-4">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300 pt-2">Description</label>
                    <div class="sm:col-span-3">
                        <textarea name="cookies_description" rows="4" placeholder="{{ $cookieDefaults['description'] }}"
                            class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">{{ $localized['cookies_description'] ?? '' }}</textarea>
                    </div>
                </div>

                <div class="flex justify-end pt-2 border-t border-gray-100 dark:border-gray-700">
                    <button class="px-5 py-2.5 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
