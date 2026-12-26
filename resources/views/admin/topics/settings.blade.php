@extends('layouts.admin')
@section('title', 'Topic Settings')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5'; @endphp

@section('content')
<h1 class="text-xl font-bold text-gray-900 dark:text-white mb-1">Topics — Settings</h1>
<p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Where a topic is needed, what members can do in the news feed, rules and menus.</p>

@if(session('success'))<p class="bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 rounded-lg px-4 py-3 text-sm mb-4">{{ session('success') }}</p>@endif

<form method="POST" action="/admin/topics/settings" class="space-y-5">
    @csrf @method('PUT')

    <div class="{{ $card }} space-y-4">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">General</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400">Choose where a topic is needed. Required stops a post without one, Optional shows the picker but lets members skip it, and Off hides it.</p>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Timeline Posts</label>
                <select name="timeline_requirement" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
                    @foreach(['required' => 'Required', 'optional' => 'Optional', 'off' => 'Off'] as $k => $l)
                    <option value="{{ $k }}" @selected($s['timeline_requirement'] === $k)>{{ $l }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-400 mt-1">Posts members publish from the dashboard composer.</p>
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Page / Group / Event Posts</label>
                <select disabled class="w-full rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm px-3 py-2 text-gray-400">
                    <option>Not available yet</option>
                </select>
                <p class="text-xs text-gray-400 mt-1">Nkhoj doesn't have Group posts, and Pages/Events don't carry a topic yet.</p>
            </div>
        </div>
        <div>
            <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Authors Can Change the Topic</label>
            <select name="author_can_change" class="w-full max-w-xs rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm px-3 py-2 text-gray-900 dark:text-white">
                @foreach(['not_allowed' => 'Not Allowed', 'while_editable' => 'While Editable', 'always' => 'Always'] as $k => $l)
                <option value="{{ $k }}" @selected($s['author_can_change'] === $k)>{{ $l }}</option>
                @endforeach
            </select>
            <p class="text-xs text-gray-400 mt-1">Admins and editors can always change the topic of any post from its menu.</p>
        </div>
        <label class="flex items-start gap-2 cursor-pointer">
            <input type="hidden" name="strict_mode" value="0">
            <input type="checkbox" name="strict_mode" value="1" @checked($s['strict_mode']) class="w-4 h-4 mt-0.5 rounded accent-brand-500">
            <span>
                <span class="block text-sm font-medium text-gray-700 dark:text-gray-300">Strict Mode</span>
                <span class="block text-xs text-gray-400">Also refuse posts that arrive without the topic picker, such as from an older mobile app or theme. When off, those posts save without a topic and are listed in No Topic.</span>
            </span>
        </label>
    </div>

    <div class="{{ $card }} space-y-3">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">Post Types Without a Topic</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400">Tick the kinds of posts that never need a topic, even where a topic is required.</p>
        <div class="grid grid-cols-3 gap-2">
            @foreach(\App\Domains\Admin\Http\Controllers\TopicAdminController::POST_TYPES as $key => $label)
            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                <input type="checkbox" name="skip_post_types[]" value="{{ $key }}" @checked(in_array($key, $s['skip_post_types'])) class="rounded accent-brand-500">
                {{ $label }}
            </label>
            @endforeach
        </div>
    </div>

    <div class="{{ $card }} space-y-3">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">News Feed</h2>
        @foreach([
            'show_topic_on_posts' => ['Topic on Posts', 'Show the topic beside the time of each post. It opens the topic page.'],
            'show_topic_bar'      => ['Topic Bar', 'Show a row of topics above the news feed: the ones the member follows, then the featured ones.'],
            'only_my_topics'      => ['Only My Topics', 'Let members limit their news feed to the topics they follow.'],
            'mute_topics'         => ['Mute Topics', 'Let members hide a topic from their news feed.'],
        ] as $key => [$label, $help])
        <label class="flex items-center justify-between py-1">
            <span>
                <span class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label }}</span>
                <span class="block text-xs text-gray-400">{{ $help }}</span>
            </span>
            <input type="hidden" name="{{ $key }}" value="0">
            <input type="checkbox" name="{{ $key }}" value="1" @checked($s[$key]) class="w-5 h-5 rounded accent-brand-500">
        </label>
        @endforeach
    </div>

    <div class="{{ $card }} space-y-3">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">Rules</h2>
        <label class="flex items-center justify-between py-1">
            <span>
                <span class="block text-sm font-medium text-gray-700 dark:text-gray-300">File New Posts</span>
                <span class="block text-xs text-gray-400">A new post saved without a topic is filed by your word and hashtag rules.</span>
            </span>
            <input type="hidden" name="file_new_posts" value="0">
            <input type="checkbox" name="file_new_posts" value="1" @checked($s['file_new_posts']) class="w-5 h-5 rounded accent-brand-500">
        </label>
        <label class="flex items-center justify-between py-1">
            <span>
                <span class="block text-sm font-medium text-gray-700 dark:text-gray-300">File Old Posts</span>
                <span class="block text-xs text-gray-400">The scheduler goes through the posts you already have, newest first, and files the ones that match a rule.</span>
            </span>
            <input type="hidden" name="file_old_posts" value="0">
            <input type="checkbox" name="file_old_posts" value="1" @checked($s['file_old_posts']) class="w-5 h-5 rounded accent-brand-500">
        </label>
        <div class="max-w-xs">
            <label class="text-xs font-semibold text-gray-500 dark:text-gray-400 block mb-1">Posts per Step</label>
            <input type="number" name="posts_per_step" value="{{ $s['posts_per_step'] }}" min="10" max="5000" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent text-sm px-3 py-2 text-gray-900 dark:text-white">
            <p class="text-xs text-gray-400 mt-1">How many old posts are read at a time. Lower it on a slow server.</p>
        </div>
    </div>

    <div class="{{ $card }} space-y-2">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">Menus</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400">Add a Topics link to the left panel, Explore menu or mobile bottom bar from <a href="/admin/navigation" class="text-brand-600 hover:underline">Navigation</a>. Drag it where you want it.</p>
    </div>

    <div class="text-right">
        <button class="px-6 py-2.5 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg">Save Changes</button>
    </div>
</form>
@endsection
