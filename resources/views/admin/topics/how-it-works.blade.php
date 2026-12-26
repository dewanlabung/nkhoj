@extends('layouts.admin')
@section('title', 'How Topics Works')
@php $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5'; @endphp

@section('content')
<div class="rounded-xl bg-gradient-to-r from-brand-600 to-indigo-600 text-white p-6 mb-5">
    <h1 class="text-xl font-bold mb-1">Every post in its place</h1>
    <p class="text-sm text-white/80">Members pick a topic when they post, follow the ones they like and find everything on a page of its own.</p>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-5">
    <div class="{{ $card }}"><p class="text-xs text-gray-500">Topics</p><p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $stats['topics'] }}</p></div>
    <div class="{{ $card }}"><p class="text-xs text-gray-500">Rules</p><p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $stats['rules'] }}</p></div>
    <div class="{{ $card }}"><p class="text-xs text-gray-500">No Topic</p><p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $stats['noTopic'] }}</p></div>
    <div class="{{ $card }}"><p class="text-xs text-gray-500">Timeline Requirement</p><p class="text-lg font-bold text-gray-900 dark:text-white capitalize">{{ $s['timeline_requirement'] }}</p></div>
</div>

<div class="{{ $card }} mb-5">
    <h2 class="font-bold text-gray-900 dark:text-white mb-3">How It Works</h2>
    <ol class="space-y-2 text-sm text-gray-600 dark:text-gray-300 list-decimal pl-5">
        <li><strong>You create the topics.</strong> Each topic has a name, a color, an icon and an optional cover, and can hold one level of sub-topics.</li>
        <li><strong>Members pick one when they post.</strong> The picker sits in the post composer, where a topic is required, optional or off per your Settings.</li>
        <li><strong>The topic shows on the post.</strong> A small label beside the time opens the topic page, which lists every post in it and its sub-topics.</li>
        <li><strong>Members follow and mute.</strong> Followed topics lead the bar above the news feed and fill the My Topics feed. Muted topics leave the news feed.</li>
        <li><strong>Rules and staff keep it tidy.</strong> Rules file posts that arrive without a topic. Staff can move any post from its menu or in bulk from No Topic.</li>
    </ol>
</div>

<div class="grid grid-cols-2 md:grid-cols-3 gap-3 mb-5">
    @foreach([
        ['/admin/topics', 'Topics', 'Add, edit, merge, turn on or off and delete topics, with the posts and followers of each.'],
        ['/admin/topics/no-topic', 'No Topic', 'Posts without a topic. Select some and move them to a topic.'],
        ['/admin/topics/rules', 'Rules', 'Words and hashtags that file posts, and how far the check of old posts has got.'],
        ['/admin/topics/activity', 'Activity', 'Every topic change: which post, from and to which topic, and who or what did it.'],
        ['/admin/topics/settings', 'Settings', 'Where a topic is needed, what members can do in the news feed, rules and menus.'],
        ['/topics', 'Topics Page', 'What members see: every topic, search and a Follow button.'],
    ] as [$url, $label, $desc])
    <a href="{{ $url }}" class="{{ $card }} hover:border-brand-400 transition-colors block">
        <p class="font-bold text-gray-900 dark:text-white text-sm mb-1">{{ $label }}</p>
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $desc }}</p>
    </a>
    @endforeach
</div>

<div class="{{ $card }}">
    <h2 class="font-bold text-gray-900 dark:text-white mb-2">Good to Know</h2>
    <ul class="space-y-2 text-sm text-gray-600 dark:text-gray-300">
        <li><strong>Scope.</strong> This first pass covers blog posts (लेखहरू) only — Nkhoj has no Group posts, and Pages/Events don't carry a topic yet.</li>
        <li><strong>Mobile apps.</strong> Older clients without the topic picker save posts without one. Your rules can still file them, or Strict Mode can refuse them.</li>
        <li><strong>Privacy.</strong> A topic page shows a member only the posts they could already see.</li>
        <li><strong>Deleting a topic.</strong> Its posts move to No Topic; its sub-topics become top-level topics. Posts themselves always stay.</li>
    </ul>
</div>
@endsection
