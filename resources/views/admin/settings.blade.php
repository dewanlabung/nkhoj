@extends('layouts.admin')
@section('title', 'Settings')

@section('content')
@php
    $s = $s ?? [];
@endphp

{{-- ── Inline helpers ─────────────────────────────────── --}}
@php
// Reusable card header
if (! function_exists('settingsCardHeader')) {
function settingsCardHeader(string $title, string $sub = ''): string {
    return '<div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/30">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">' . e($title) . '</h2>'
        . ($sub ? '<p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">' . e($sub) . '</p>' : '')
        . '</div>';
}
}
@endphp

@if(session('success'))
<div class="mb-5 flex items-center gap-2 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-sm rounded-xl px-4 py-3">
    <svg class="w-4 h-4 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
    {{ session('success') }}
</div>
@endif
@if(session('error'))
<div class="mb-5 flex items-center gap-2 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-400 text-sm rounded-xl px-4 py-3">
    <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
    {{ session('error') }}
</div>
@endif

@php
$tabs = [
    'general'    => ['icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z', 'label' => 'General'],
    'branding'   => ['icon' => 'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z', 'label' => 'Branding'],
];
@endphp

<div class="flex flex-col md:flex-row gap-4 md:gap-6" x-data="{ tab: new URLSearchParams(window.location.search).get('tab') || 'general' }">

    {{-- ── TAB NAV: horizontal strip on mobile, vertical sidebar on md+ ── --}}
    <div class="md:w-52 md:flex-shrink-0">

        {{-- Mobile: horizontal scrollable strip --}}
        <div class="md:hidden bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-x-auto">
            <nav class="flex min-w-max">
                @foreach($tabs as $key => $t)
                <button @click="tab = '{{ $key }}'; history.replaceState(null,'','?tab={{ $key }}')"
                    :class="tab === '{{ $key }}'
                        ? 'text-brand-600 dark:text-brand-400 border-b-2 border-brand-500 font-semibold'
                        : 'text-gray-500 dark:text-gray-400 border-b-2 border-transparent'"
                    class="flex flex-col items-center gap-1 px-4 py-3 text-[11px] whitespace-nowrap transition-colors">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $t['icon'] }}"/>
                    </svg>
                    {{ $t['label'] }}
                </button>
                @endforeach
            </nav>
        </div>

        {{-- Desktop: sticky vertical sidebar --}}
        <div class="hidden md:block bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden sticky top-6">
            <p class="px-4 pt-4 pb-2 text-[10px] font-bold text-gray-400 uppercase tracking-widest">Configuration</p>
            <nav class="pb-2">
                @foreach($tabs as $key => $t)
                <button @click="tab = '{{ $key }}'; history.replaceState(null,'','?tab={{ $key }}')"
                    :class="tab === '{{ $key }}'
                        ? 'bg-brand-50 dark:bg-brand-900/20 text-brand-600 dark:text-brand-400 border-l-2 border-brand-500 font-semibold'
                        : 'text-gray-600 dark:text-gray-400 hover:bg-gray-50 dark:hover:bg-gray-700/40 border-l-2 border-transparent'"
                    class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm transition-all text-left">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $t['icon'] }}"/>
                    </svg>
                    {{ $t['label'] }}
                </button>
                @endforeach
            </nav>
        </div>
    </div>

    {{-- ── RIGHT CONTENT ─────────────────────────────────────── --}}
    <div class="flex-1 min-w-0">

        {{-- ════════════════════════════════════════ GENERAL ════ --}}
        <div x-show="tab === 'general'" x-cloak class="space-y-4">

            {{-- Site Identity --}}
            <form method="POST" action="/admin/settings/name">
            @csrf
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Site Identity</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Core information about your site.</p>
                </div>
                <div class="divide-y divide-gray-100 dark:divide-gray-700">
                    <div class="px-6 py-4">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200 mb-0.5">Site Name</p>
                        <p class="text-xs text-gray-400 mb-2">Appears in browser tabs, emails, and SEO tags.</p>
                        <input type="text" name="site_name" value="{{ $s['site_name'] ?? 'nkhoj' }}"
                            class="w-full max-w-sm text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-600 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="px-6 py-3 bg-gray-50 dark:bg-gray-900/40 border-t border-gray-100 dark:border-gray-700 flex justify-end">
                    <button type="submit" class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">Save</button>
                </div>
            </div>
            </form>

            {{-- Tagline & Description --}}
            <form method="POST" action="/admin/settings/tagline">
            @csrf
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Tagline & Description</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Used in meta tags and site header.</p>
                </div>
                <div class="divide-y divide-gray-100 dark:divide-gray-700">
                    <div class="px-6 py-4">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200 mb-0.5">Tagline (English)</p>
                        <input type="text" name="tagline_en" value="{{ $s['tagline_en'] ?? '' }}"
                            class="w-full max-w-sm text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-600 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div class="px-6 py-4">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200 mb-0.5">Tagline (Nepali)</p>
                        <input type="text" name="tagline_ne" value="{{ $s['tagline_ne'] ?? '' }}"
                            class="w-full max-w-sm text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-600 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div class="px-6 py-4">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200 mb-0.5">Site Description <span class="text-gray-400 font-normal">(SEO)</span></p>
                        <p class="text-xs text-gray-400 mb-2">Used in meta description tags. Max 160 characters.</p>
                        <textarea name="site_description" rows="2"
                            class="w-full max-w-sm text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-600 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none">{{ $s['site_description'] ?? '' }}</textarea>
                    </div>
                </div>
                <div class="px-6 py-3 bg-gray-50 dark:bg-gray-900/40 border-t border-gray-100 dark:border-gray-700 flex justify-end">
                    <button type="submit" class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">Save</button>
                </div>
            </div>
            </form>

            {{-- Contact & URL --}}
            <form method="POST" action="/admin/settings/contact">
            @csrf
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Contact</h2>
                </div>
                <div class="divide-y divide-gray-100 dark:divide-gray-700">
                    <div class="px-6 py-4">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200 mb-0.5">Contact Email</p>
                        <p class="text-xs text-gray-400 mb-2">Shown publicly and used for system notifications.</p>
                        <input type="email" name="contact_email" value="{{ $s['contact_email'] ?? '' }}" placeholder="hello@nkhoj.com"
                            class="w-full max-w-sm text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-600 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="px-6 py-3 bg-gray-50 dark:bg-gray-900/40 border-t border-gray-100 dark:border-gray-700 flex justify-end">
                    <button type="submit" class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">Save</button>
                </div>
            </div>
            </form>

            {{-- Social Links --}}
            <form method="POST" action="/admin/settings/social">
            @csrf
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Social Media</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Links shown in site footer and profile pages.</p>
                </div>
                <div class="divide-y divide-gray-100 dark:divide-gray-700">
                    @foreach(['social_facebook'=>'Facebook','social_twitter'=>'X (Twitter)','social_instagram'=>'Instagram','social_youtube'=>'YouTube','social_tiktok'=>'TikTok','social_linkedin'=>'LinkedIn'] as $k=>$lbl)
                    <div class="flex items-center gap-4 px-6 py-3.5">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200 w-28 flex-shrink-0">{{ $lbl }}</p>
                        <input type="url" name="{{ $k }}" value="{{ $s[$k] ?? '' }}" placeholder="https://…"
                            class="flex-1 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-600 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    @endforeach
                </div>
                <div class="px-6 py-3 bg-gray-50 dark:bg-gray-900/40 border-t border-gray-100 dark:border-gray-700 flex justify-end">
                    <button type="submit" class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">Save</button>
                </div>
            </div>
            </form>

            {{-- Analytics --}}
            <form method="POST" action="/admin/settings/analytics">
            @csrf
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Analytics & Ads</h2>
                </div>
                <div class="divide-y divide-gray-100 dark:divide-gray-700">
                    <div class="px-6 py-4">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200 mb-0.5">Google Analytics ID</p>
                        <p class="text-xs text-gray-400 mb-2">Format: <code class="bg-gray-100 dark:bg-gray-700 px-1 rounded text-xs">G-XXXXXXXXXX</code></p>
                        <input type="text" name="ga_id" value="{{ $s['ga_id'] ?? '' }}" placeholder="G-XXXXXXXXXX"
                            class="w-full max-w-xs text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-600 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500 font-mono">
                    </div>
                    <div class="px-6 py-4">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200 mb-0.5">Google AdSense ID</p>
                        <p class="text-xs text-gray-400 mb-2">Format: <code class="bg-gray-100 dark:bg-gray-700 px-1 rounded text-xs">ca-pub-XXXXXXXX</code></p>
                        <input type="text" name="adsense_id" value="{{ $s['adsense_id'] ?? '' }}" placeholder="ca-pub-XXXXXXXX"
                            class="w-full max-w-xs text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-600 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500 font-mono">
                    </div>
                </div>
                <div class="px-6 py-3 bg-gray-50 dark:bg-gray-900/40 border-t border-gray-100 dark:border-gray-700 flex justify-end">
                    <button type="submit" class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">Save</button>
                </div>
            </div>
            </form>

            {{-- Behaviour Toggles --}}
            <form method="POST" action="/admin/settings/behaviour">
            @csrf
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Site Behaviour</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Toggle site-wide features on or off.</p>
                </div>
                <div class="divide-y divide-gray-100 dark:divide-gray-700">
                    @foreach([
                        ['allow_guest_comments',  'Guest Comments',     'Allow non-registered users to post comments.',       $s['allow_guest_comments']  ?? false],
                        ['require_post_approval', 'Post Approval',      'New posts require admin approval before publishing.', $s['require_post_approval'] ?? false],
                        ['show_breaking_news',    'Breaking News',      'Show the breaking news ticker on the homepage.',      $s['show_breaking_news']    ?? false],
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

        {{-- ═══════════════════════════════════════ BRANDING ════ --}}
        <div x-show="tab === 'branding'" x-cloak class="space-y-4">

            {{-- Favicon --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Favicon</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Browser tab icon. At least 512×512 px, PNG or ICO.</p>
                </div>
                <div class="px-6 py-5" x-data="{ preview: '{{ $s['favicon_url'] ?? '' }}' }">
                    <form method="POST" action="/admin/settings/favicon" enctype="multipart/form-data">@csrf
                        <div class="flex items-center gap-4">
                            <div class="w-16 h-16 rounded-xl border-2 border-dashed border-gray-200 dark:border-gray-600 overflow-hidden flex items-center justify-center bg-gray-50 dark:bg-gray-700 flex-shrink-0">
                                <template x-if="preview"><img :src="preview" class="w-full h-full object-cover"></template>
                                <template x-if="!preview"><svg class="w-6 h-6 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg></template>
                            </div>
                            <div class="flex items-center gap-2">
                                <label class="cursor-pointer px-3 py-1.5 text-xs font-semibold border border-gray-200 dark:border-gray-600 text-gray-600 dark:text-gray-300 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                                    Choose file
                                    <input type="file" name="favicon" accept="image/*" class="hidden" @change="preview = URL.createObjectURL($event.target.files[0]); $el.closest('form').submit()">
                                </label>
                                @if(!empty($s['favicon_url']))<a href="/admin/settings/favicon/remove" onclick="return confirm('Remove favicon?')" class="text-xs text-red-500 hover:underline">Remove</a>@endif
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Logos --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Site Logo</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Upload separate logos for dark and light backgrounds. Recommended 516×117 px.</p>
                </div>
                <div class="divide-y divide-gray-100 dark:divide-gray-700">
                    @foreach([
                        ['logo_dark',  'logo_dark_url',  'Logo on dark background',  'bg-gray-800', 'NKHOJ', 'text-gray-400'],
                        ['logo_light', 'logo_light_url', 'Logo on light background', 'bg-white',    'NKHOJ', 'text-gray-700'],
                    ] as [$field, $key, $label, $bg, $placeholder, $textClass])
                    <div class="flex items-start gap-6 px-6 py-5" x-data="{ preview: '{{ $s[$key] ?? '' }}' }">
                        <div class="flex-1">
                            <p class="text-sm font-medium text-gray-800 dark:text-gray-200 mb-3">{{ $label }}</p>
                            <form method="POST" action="/admin/settings/{{ str_replace('_', '-', $field) }}" enctype="multipart/form-data">@csrf
                                <div class="h-16 max-w-xs rounded-xl border-2 border-dashed border-gray-200 dark:border-gray-600 overflow-hidden flex items-center justify-center {{ $bg }} px-4 mb-2">
                                    <template x-if="preview"><img :src="preview" class="max-h-10 max-w-full object-contain"></template>
                                    <template x-if="!preview"><span class="text-xs font-bold tracking-widest {{ $textClass }}">{{ $placeholder }}</span></template>
                                </div>
                                <div class="flex items-center gap-2">
                                    <label class="cursor-pointer px-3 py-1.5 text-xs font-semibold border border-gray-200 dark:border-gray-600 text-gray-600 dark:text-gray-300 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                                        Replace
                                        <input type="file" name="{{ $field }}" accept="image/*" class="hidden" @change="preview = URL.createObjectURL($event.target.files[0]); $el.closest('form').submit()">
                                    </label>
                                    @if(!empty($s[$key]))<a href="/admin/settings/{{ str_replace('_', '-', $field) }}/remove" onclick="return confirm('Remove?')" class="text-xs text-red-500 hover:underline">Remove</a>@endif
                                </div>
                            </form>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>

            {{-- Compact Logos --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Compact Logos</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Used on mobile and collapsed sidebars. Usually a square icon/symbol.</p>
                </div>
                <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-6">
                    @foreach([
                        ['logo_compact_dark',  'logo_compact_dark_url',  'Dark background', 'bg-gray-800'],
                        ['logo_compact_light', 'logo_compact_light_url', 'Light background', 'bg-white'],
                    ] as [$field, $key, $label, $bg])
                    <div x-data="{ preview: '{{ $s[$key] ?? '' }}' }">
                        <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 mb-2">{{ $label }}</p>
                        <form method="POST" action="/admin/settings/{{ str_replace('_', '-', $field) }}" enctype="multipart/form-data">@csrf
                            <div class="h-14 rounded-xl border-2 border-dashed border-gray-200 dark:border-gray-600 flex items-center justify-center {{ $bg }} mb-2">
                                <template x-if="preview"><img :src="preview" class="max-h-10 max-w-full object-contain px-2"></template>
                                <template x-if="!preview"><svg class="w-5 h-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14"/></svg></template>
                            </div>
                            <label class="cursor-pointer inline-flex items-center gap-1.5 text-xs font-semibold border border-gray-200 dark:border-gray-600 text-gray-600 dark:text-gray-300 rounded-lg px-3 py-1.5 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                                Choose
                                <input type="file" name="{{ $field }}" accept="image/*" class="hidden" @change="preview = URL.createObjectURL($event.target.files[0]); $el.closest('form').submit()">
                            </label>
                        </form>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>

    </div>{{-- end right content --}}
</div>{{-- end flex container --}}

@endsection
