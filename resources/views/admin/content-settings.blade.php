@extends('layouts.admin')
@section('title', 'Content Settings')

@section('content')
@php
$tab = request('tab', 'general');
$s   = $settings;
@endphp

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6">

    {{-- ── LEFT: tabbed settings ──────────────────────────────── --}}
    <div class="xl:col-span-2 space-y-6">

        {{-- Tabs --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
            <div class="flex border-b border-gray-100 dark:border-gray-700 overflow-x-auto">
                @foreach(['general' => 'General', 'posts' => 'Posts', 'post_formats' => 'Post Formats', 'file_upload' => 'File Upload'] as $key => $label)
                <a href="?tab={{ $key }}"
                    class="whitespace-nowrap px-5 py-3.5 text-sm font-medium border-b-2 transition-colors
                    {{ $tab === $key ? 'border-brand-500 text-brand-600' : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300' }}">
                    {{ $label }}
                </a>
                @endforeach
            </div>

            <form method="POST" action="/admin/content-settings?tab={{ $tab }}" class="p-6 space-y-5">
                @csrf

                {{-- ── GENERAL TAB ──────────────────────────────── --}}
                @if($tab === 'general')
                @foreach([
                    ['show_featured_section',  'Show Featured Section',       'Yes'],
                    ['comment_system',         'Comment System',               'Enabled'],
                    ['comment_approval',       'Comment Approval System',      'Enabled'],
                    ['emoji_reactions',        'Emoji Reactions',              'Enabled'],
                    ['show_latest_posts',      'Show Latest Posts on Homepage','Yes'],
                ] as [$key, $label, $onLabel])
                <div class="flex items-center justify-between py-2 border-b border-gray-50 dark:border-gray-700 last:border-0"
                     x-data="{ on: {{ ($s[$key] ?? true) ? 'true' : 'false' }} }">
                    <a class="text-sm text-brand-600 hover:underline cursor-pointer" @click="">{{ $label }}</a>
                    <div class="flex items-center gap-3">
                        <span class="text-sm font-medium text-green-600" x-show="on">{{ $onLabel }}</span>
                        <button type="button" @click="on = !on"
                            :class="on ? 'bg-green-500' : 'bg-gray-300 dark:bg-gray-600'"
                            class="relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full transition-colors duration-200">
                            <span :class="on ? 'translate-x-5' : 'translate-x-0.5'"
                                class="inline-block h-5 w-5 translate-y-0.5 transform rounded-full bg-white shadow transition duration-200"></span>
                        </button>
                        <input type="hidden" name="{{ $key }}" :value="on ? '1' : '0'">
                    </div>
                </div>
                @endforeach

                <div class="flex items-center justify-between py-2">
                    <label class="text-sm text-brand-600 cursor-pointer">Pagination (Number of posts per page)<span class="block text-xs text-gray-400">Blog, topic, tag and hashtag pages. The homepage sets its own count under Homepage.</span></label>
                    <input type="number" name="posts_per_page" value="{{ $s['posts_per_page'] ?? 16 }}" min="4" max="100"
                        class="w-24 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500 text-right">
                </div>

                {{-- ── POSTS TAB ─────────────────────────────────── --}}
                @elseif($tab === 'posts')

                @foreach([
                    ['show_post_author',          'Show Post Author',                         'Yes'],
                    ['show_post_date',            'Show Post Date',                           'Yes'],
                    ['show_post_view_count',      'Show Post View Count',                     'Yes'],
                    ['require_approval_new',      'Require Admin Approval for New Posts',     'Yes'],
                    ['require_approval_edited',   'Require Admin Approval for Edited Posts',  'Yes'],
                ] as [$key, $label, $onLabel])
                <div class="flex items-center justify-between py-2 border-b border-gray-50 dark:border-gray-700 last:border-0"
                     x-data="{ on: {{ ($s[$key] ?? str_starts_with($key, 'show_post_')) ? 'true' : 'false' }} }">
                    <span class="text-sm text-brand-600">{{ $label }}</span>
                    <div class="flex items-center gap-3">
                        <span class="text-sm font-medium text-green-600" x-show="on">{{ $onLabel }}</span>
                        <button type="button" @click="on = !on"
                            :class="on ? 'bg-green-500' : 'bg-gray-300 dark:bg-gray-600'"
                            class="relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full transition-colors duration-200">
                            <span :class="on ? 'translate-x-5' : 'translate-x-0.5'"
                                class="inline-block h-5 w-5 translate-y-0.5 transform rounded-full bg-white shadow transition duration-200"></span>
                        </button>
                        <input type="hidden" name="{{ $key }}" :value="on ? '1' : '0'">
                    </div>
                </div>
                @endforeach

                <div class="grid grid-cols-2 gap-4 pt-2">
                    <div class="flex items-center justify-between">
                        <label class="text-sm text-brand-600">Popular Posts Limit</label>
                        <input type="number" name="popular_posts_limit" value="{{ $s['popular_posts_limit'] ?? 5 }}" min="1" max="50"
                            class="w-20 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500 text-right">
                    </div>
                    <div class="flex items-center justify-between">
                        <label class="text-sm text-brand-600">Related Posts Limit</label>
                        <input type="number" name="related_posts_limit" value="{{ $s['related_posts_limit'] ?? 6 }}" min="1" max="50"
                            class="w-20 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-500 text-right">
                    </div>
                </div>

                {{-- ── POST FORMATS TAB ──────────────────────────── --}}
                @elseif($tab === 'post_formats')
                @foreach([
                    'article'           => 'Article',
                    'gallery'           => 'Gallery',
                    'sorted_list'       => 'Sorted List',
                    'table_of_contents' => 'Table of Contents',
                    'video'             => 'Video',
                    'audio'             => 'Audio',
                    'trivia_quiz'       => 'Trivia Quiz',
                    'personality_quiz'  => 'Personality Quiz',
                    'poll'              => 'Poll',
                    'recipe'            => 'Recipe',
                    'event'             => 'Event',
                ] as $fkey => $flabel)
                <div class="flex items-center justify-between py-2.5 border-b border-gray-50 dark:border-gray-700 last:border-0"
                     x-data="{ on: {{ ($s['formats_enabled'][$fkey] ?? true) ? 'true' : 'false' }} }">
                    <span class="text-sm text-gray-700 dark:text-gray-300">{{ $flabel }}</span>
                    <div class="flex items-center gap-3">
                        <span class="text-xs font-medium text-green-600" x-show="on">Enabled</span>
                        <button type="button" @click="on = !on"
                            :class="on ? 'bg-green-500' : 'bg-gray-300 dark:bg-gray-600'"
                            class="relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full transition-colors duration-200">
                            <span :class="on ? 'translate-x-5' : 'translate-x-0.5'"
                                class="inline-block h-5 w-5 translate-y-0.5 transform rounded-full bg-white shadow transition duration-200"></span>
                        </button>
                        <input type="hidden" name="formats_enabled[{{ $fkey }}]" :value="on ? '1' : '0'">
                    </div>
                </div>
                @endforeach

                {{-- ── FILE UPLOAD TAB ───────────────────────────── --}}
                @elseif($tab === 'file_upload')
                <div>
                    <label class="text-sm font-semibold text-gray-700 dark:text-gray-200 block mb-1.5">Image File Format <span class="text-red-500">*</span></label>
                    <select name="image_format"
                        class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                        @foreach(['webp' => 'WebP', 'original' => 'Keep Original', 'jpg' => 'JPG', 'png' => 'PNG'] as $v => $l)
                        <option value="{{ $v }}" {{ ($s['image_format'] ?? 'webp') === $v ? 'selected' : '' }}>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-sm font-semibold text-gray-700 dark:text-gray-200 block mb-1.5">Allowed File Extensions</label>
                    <p class="text-xs text-gray-400 mb-2">E.g. file, jpg, doc, pdf</p>
                    <div class="flex flex-wrap gap-2 p-3 border border-gray-200 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-700 min-h-12" x-data="{
                        exts: {{ json_encode(array_filter(explode(',', $s['allowed_extensions'] ?? 'jpg,jpeg,png,gif,pdf,doc,ppt,docx'))) }},
                        newExt: '',
                        add() { if (this.newExt.trim()) { this.exts.push(this.newExt.trim()); this.newExt = ''; } },
                        remove(i) { this.exts.splice(i, 1); }
                    }">
                        <template x-for="(ext, i) in exts" :key="i">
                            <span class="flex items-center gap-1 bg-brand-100 dark:bg-brand-900/40 text-brand-700 dark:text-brand-300 text-xs font-medium px-2 py-1 rounded-full">
                                <span x-text="ext"></span>
                                <button type="button" @click="remove(i)" class="text-brand-400 hover:text-brand-700 ml-0.5">×</button>
                                <input type="hidden" :name="'extensions[]'" :value="ext">
                            </span>
                        </template>
                        <input type="text" x-model="newExt" @keydown.enter.prevent="add()" @keydown.comma.prevent="add()"
                            placeholder="add + enter" class="text-xs border-0 bg-transparent focus:outline-none text-gray-500 w-20">
                    </div>
                </div>
                @foreach([
                    ['max_image_size', 'Maximum Image File Size',  20],
                    ['max_video_size', 'Maximum Video File Size',  50],
                    ['max_audio_size', 'Maximum Audio File Size',  20],
                    ['max_file_size',  'Maximum File Size',        30],
                ] as [$k, $label, $default])
                <div class="flex items-center justify-between">
                    <label class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ $label }} <span class="text-red-500">*</span></label>
                    <div class="flex items-center gap-2">
                        <span class="text-xs text-gray-400 font-medium">MB</span>
                        <input type="number" name="{{ $k }}" value="{{ $s[$k] ?? $default }}" min="1" max="2000"
                            class="w-24 text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500 text-right">
                    </div>
                </div>
                @endforeach
                @endif

                <div class="pt-3">
                    <button class="px-6 py-2.5 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>

    </div>

    {{-- ── RIGHT: pointer to the AI settings ──────────────────── --}}
    <div class="space-y-6">

        {{-- AI keys and models live in Settings > AI --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
            <h3 class="font-bold text-gray-900 dark:text-white mb-2">AI</h3>
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">AI keys and models are kept in one place and shared by every feature. Which AI features run is set under AI content.</p>
            <div class="flex flex-wrap gap-2">
                <a href="/admin/ai-settings" class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg">AI settings</a>
                <a href="/admin/ai-content" class="px-4 py-2 border border-gray-200 dark:border-gray-600 text-gray-700 dark:text-gray-200 text-sm font-semibold rounded-lg">AI content</a>
            </div>
        </div>
    </div>
</div>
@endsection
